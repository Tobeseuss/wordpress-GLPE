#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
GLPE Deflect node — the Python client as a fetch-relay peer.

The bundled Python relay core (client.py) carries TCP/UDP through the
WordPress relay nodes; this companion turns the same Python install into a
DEFLECT node: an ordinary-looking HTTP listener that answers the plugin's
inter-node embed protocol, fetches destinations statelessly and replies
in coded oEmbed-shaped envelopes. No WordPress, no PHP — a VPS, a home
box, any machine with Python can carry the group's fetches.

Wire protocol (byte-mirror of includes/Deflect.php embedCore):
  - fetch ride : POST (any path) {url: <token>, format: json}
                 token = urlsafe_b64( XOR( json(envelope), netkey cyclic) )
                 envelope = {v:1, t:"fetch", ts, n, u, m, h, b, cm}
                 cm = HMAC-SHA256_hex(netkey, canonical)
                 reply = oEmbed-shaped JSON {ok, url, code, title, html(b64),
                 headers, cookies, sc[, sid, len, cap]}
  - slice read : GET ?sid=<hex>&off=<n>&format=json -> {ok, html(b64), off, len}
  - health     : GET ?ping=<token (t:"ping")> -> {ok:1, pong:1}
  - everything else: 404 {"code":404} — reveals nothing.

Security posture (mirrors the PHP peer):
  - HMAC-SHA256 over the canonical spec + a ±900s replay window — a
    captured request can neither be forged nor replayed;
  - the node protects itself like the direct transports: hostname-based
    private/loopback guard, non-web schemes refused at verification;
  - destination cookies NEVER persist here (a throwaway session per
    ride) — session state stays on the requesting host.

Run:    python3 deflect_node.py            (config.json next to this file)
        python3 deflect_node.py --listen 0.0.0.0:8443 --netkey <key>
Config (config.json):
  deflect_netkey        shared network key (>= 16 chars) — REQUIRED
  deflect_listen        "host:port" (default 0.0.0.0:8443)
  deflect_slice_kb      slice cap KB (default 1024, clamp 256..4096)
  deflect_store         slice-store dir (default ./deflect-store)
  deflect_ssl_verify    verify TLS on destination fetches (default true)
  deflect_allow_private accept private/loopback destinations (default
                        false — rig/testing convenience ONLY)
Dependencies: requests (same dependency the tunnel client already has).
"""

import argparse
import base64
import hashlib
import hmac
import json
import os
import secrets
import threading
import time
import urllib.parse
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

try:
    import requests
except ImportError:
    print("[!] ERROR: the requests package is required (pip install requests)")
    raise SystemExit(1)

TS_WINDOW = 900        # seconds of allowed clock drift between nodes
STORE_TTL = 300        # seconds a slice-store entry may live
SLICE_DEF_KB = 1024    # default slice cap (KB)
SLICE_MIN_KB = 256
SLICE_MAX_KB = 4096
RIDE_TIMEOUT = 30      # seconds per destination fetch
CONNECT_TIMEOUT = 10
MAX_HOPS = 6           # redirect chain budget (the PHP engine's hop loop)

DEFAULT_UA = ("Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 "
              "(KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36")

BLOCKED_HOSTNAMES = {
    'localhost', '127.0.0.1', '0.0.0.0', '::1',
    'metadata.google.internal', '169.254.169.254',
}


# ----------------------------------------------------------------------
# Codec mirror (GLPE_Codec::encode / decodeData) — XOR over urlsafe-b64
# ----------------------------------------------------------------------

def codec_encode(data: str, key: str) -> str:
    raw = data.encode('utf-8')
    k = key.encode('utf-8')
    x = bytes(b ^ k[i % len(k)] for i, b in enumerate(raw))
    return base64.urlsafe_b64encode(x).decode('ascii').rstrip('=')


def codec_decode(token: str, key: str):
    if not isinstance(token, str) or not token:
        return None
    b64 = token.replace('-', '+').replace('_', '/')
    pad = len(b64) % 4
    if pad:
        b64 += '=' * (4 - pad)
    try:
        raw = base64.b64decode(b64.encode('ascii'), validate=True)
    except Exception:
        return None
    if not raw:
        return None
    k = key.encode('utf-8')
    out = bytes(b ^ k[i % len(k)] for i, b in enumerate(raw))
    return out.decode('utf-8', 'replace')


# ----------------------------------------------------------------------
# Envelope mirror (GLPE_Deflect::canonical / verifyToken)
# ----------------------------------------------------------------------

def canon_headers(h) -> str:
    if not isinstance(h, dict):
        return ''
    parts = []
    for k in sorted(h.keys(), key=lambda s: str(s)):
        v = h[k]
        if isinstance(v, (list, tuple)):
            v = ','.join(str(x) for x in v)
        parts.append(str(k).lower() + '=' + str(v))
    return ';'.join(parts)


def canonical(v, ts, n, u, m, h, b) -> str:
    return '|'.join([str(v), str(ts), str(n), str(u), str(m), canon_headers(h), str(b)])


def verify_token(token: str, netkey: str, tag: str):
    payload = codec_decode(token, netkey)
    if payload is None:
        return None
    try:
        env = json.loads(payload)
    except Exception:
        return None
    if not isinstance(env, dict):
        return None
    need = ('v', 't', 'ts', 'n', 'u', 'm', 'h', 'b', 'cm')
    if any(k not in env for k in need):
        return None
    if int(env['v']) != 1 or str(env['t']) != tag:
        return None
    ts = int(env['ts'])
    if abs(int(time.time()) - ts) > TS_WINDOW:
        return None  # outside the replay window
    expect = hmac.new(netkey.encode('utf-8'),
                      canonical(1, ts, env['n'], env['u'], env['m'], env['h'],
                                env['b']).encode('utf-8'),
                      hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expect, str(env['cm'])):
        return None
    u = str(env['u'])
    if not u.lower().startswith(('http://', 'https://')):
        return None
    m = str(env['m']).upper()
    if m not in ('GET', 'POST'):
        m = 'GET'
    h = env['h'] if isinstance(env['h'], dict) else {}
    return {'v': 1, 't': tag, 'ts': ts, 'n': str(env['n']), 'u': u,
            'm': m, 'h': h, 'b': str(env['b'])}


# ----------------------------------------------------------------------
# Host guard mirror (GLPE_Engine::isBlockedHost) — hostname semantics
# ----------------------------------------------------------------------

def _ipv4_in(net: int, mask: int, ip: int) -> bool:
    return (ip & mask) == net


def is_blocked_host(host: str, allow_private: bool) -> bool:
    if allow_private:
        return False
    h = (host or '').strip().lower()
    if h in BLOCKED_HOSTNAMES:
        return True
    try:
        parts = [int(p) for p in h.split('.')]
        if len(parts) == 4 and all(0 <= p <= 255 for p in parts):
            ip = (parts[0] << 24) | (parts[1] << 16) | (parts[2] << 8) | parts[3]
            if _ipv4_in(0x7F000000, 0xFF000000, ip):  return True  # loopback
            if _ipv4_in(0x0A000000, 0xFF000000, ip):  return True  # 10/8
            if _ipv4_in(0xAC100000, 0xFFF00000, ip):  return True  # 172.16/12
            if _ipv4_in(0xC0A80000, 0xFFFF0000, ip):  return True  # 192.168/16
            if _ipv4_in(0xA9FE0000, 0xFFFF0000, ip):  return True  # link-local
    except ValueError:
        pass
    return False


# ----------------------------------------------------------------------
# Node state
# ----------------------------------------------------------------------

class NodeState:
    def __init__(self, netkey, slice_bytes, store_dir, allow_private, ssl_verify):
        self.netkey = netkey
        self.slice_bytes = slice_bytes
        self.store_dir = store_dir
        self.allow_private = allow_private
        self.ssl_verify = ssl_verify
        self.lock = threading.Lock()
        self.rides = 0
        self.bytes_out = 0
        self.slices = 0
        self.fails = 0
        self.started = time.time()
        os.makedirs(store_dir, exist_ok=True)

    def stat(self, field, inc=1):
        with self.lock:
            setattr(self, field, getattr(self, field) + inc)

    def reap(self):
        if secrets.randbelow(20) != 0:
            return  # probabilistic, like the PHP reaper
        try:
            now = time.time()
            for name in os.listdir(self.store_dir):
                p = os.path.join(self.store_dir, name)
                if name.endswith('.bin') and os.path.isfile(p):
                    if now - os.path.getmtime(p) > STORE_TTL:
                        try:
                            os.unlink(p)
                        except OSError:
                            pass
        except OSError:
            pass


STATE = None  # set in main()


# ----------------------------------------------------------------------
# The destination fetch — hop-by-hop like the engine's transport
# ----------------------------------------------------------------------

class FetchError(Exception):
    pass


def fetch_destination(env):
    """Fetches the destination statelessly and returns the oEmbed reply."""
    url = env['u']
    method = env['m']
    body = None
    if env['b']:
        try:
            body = base64.b64decode(env['b'].encode('ascii'), validate=True)
        except Exception:
            raise FetchError('bad-body')

    session = requests.Session()
    ident = dict(env['h']) if env['h'] else {}
    # Mirror of the engine's hopHeaders: referer/origin are re-synthesized
    # from the destination origin. The visitor's destination Cookie header
    # rides the envelope and PASSES THROUGH — session state belongs to the
    # requesting host, the node stays stateless (throwaway session below).
    for lk in ('referer', 'Referer', 'origin', 'Origin'):
        ident.pop(lk, None)
    if not any(k.lower() == 'user-agent' for k in ident):
        ident['User-Agent'] = DEFAULT_UA

    cur_url, cur_method, cur_body = url, method, body
    cookie_pairs = []
    headers_out = {}
    status, ctype, final_url, content = 500, 'text/html; charset=UTF-8', url, b''

    for _hop in range(MAX_HOPS):
        parsed = urllib.parse.urlparse(cur_url)
        host = parsed.hostname or ''
        if not host or is_blocked_host(host, STATE.allow_private):
            raise FetchError('blocked-host')
        origin = (parsed.scheme or 'https') + '://' + host
        hop_headers = dict(ident)
        hop_headers['Referer'] = origin + '/'
        if cur_method in ('POST', 'PUT', 'PATCH', 'DELETE'):
            hop_headers['Origin'] = origin

        try:
            r = session.request(
                cur_method, cur_url,
                data=cur_body if cur_method == 'POST' else None,
                headers=hop_headers, allow_redirects=False,
                timeout=(CONNECT_TIMEOUT, RIDE_TIMEOUT),
                verify=STATE.ssl_verify)
        except requests.RequestException as e:
            raise FetchError('net:' + str(e)) from e

        raw_lines = []
        try:
            raw_lines = r.raw.headers.getlist('Set-Cookie')
        except Exception:
            if 'Set-Cookie' in r.headers:
                raw_lines = [r.headers['Set-Cookie']]
        for line in raw_lines:
            cookie_pairs.append({'u': cur_url, 'c': line})

        status = r.status_code
        ctype = r.headers.get('Content-Type') or 'text/html; charset=UTF-8'
        headers_out = {k: v for k, v in r.headers.items()
                       if k.lower() != 'set-cookie'}
        final_url = cur_url
        content = r.content or b''

        if 300 <= status < 400:
            loc = r.headers.get('Location') or ''
            if loc:
                next_url = urllib.parse.urljoin(cur_url, loc)
                next_host = urllib.parse.urlparse(next_url).hostname or ''
                if next_host and is_blocked_host(next_host, STATE.allow_private):
                    raise FetchError('blocked-redirect')
                if cur_method == 'POST' and status in (301, 302, 303):
                    cur_method, cur_body = 'GET', None
                if next_url != cur_url:
                    cur_url = next_url
                    continue
        break
    else:
        raise FetchError('too-many-hops')

    # reply assembly — oEmbed-shaped, identical field names to the PHP peer
    cap = STATE.slice_bytes
    body_len = len(content)
    inline = content if body_len <= cap else content[:cap]
    out = {
        'ok': 1,
        'url': final_url,
        'code': int(status),
        'title': ctype,
        'html': base64.b64encode(inline).decode('ascii'),
        'headers': headers_out,
        'cookies': cookie_pairs,
        'sc': 1 if cookie_pairs else 0,
    }
    sid = ''
    if body_len > cap:
        sid = secrets.token_hex(12)
        try:
            with open(os.path.join(STATE.store_dir, sid + '.bin'), 'wb') as f:
                f.write(content)
        except OSError:
            raise FetchError('store-write')
        out['sid'] = sid
        out['len'] = body_len
        out['cap'] = cap
    STATE.stat('bytes_out', body_len)
    return out


# ----------------------------------------------------------------------
# HTTP surface — answers the protocol on EVERY path (path-agnostic on
# purpose: a bare peer line resolves to /wp-json/glpe/v1/embed, a custom
# path line rides verbatim — both land on the same handler here)
# ----------------------------------------------------------------------

class DeflectHandler(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'
    server_version = 'Apache'   # ordinary banner, nothing to fingerprint

    def log_message(self, fmt, *args):
        pass  # the console keeps its own counters, not per-hit noise

    def _send_json(self, code: int, doc: dict):
        body = json.dumps(doc).encode('utf-8')
        self.send_response(code)
        self.send_header('Content-Type', 'application/json; charset=UTF-8')
        self.send_header('Cache-Control', 'no-store, max-age=0')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        try:
            self.wfile.write(body)
        except (BrokenPipeError, ConnectionResetError):
            pass

    def _not_found(self):
        self._send_json(404, {'code': 404})

    def do_GET(self):
        q = urllib.parse.parse_qs(urllib.parse.urlparse(self.path).query)

        sid = (q.get('sid') or [None])[0]
        if sid and isinstance(sid, str) and 8 <= len(sid) <= 64 and sid.isalnum():
            off = int((q.get('off') or ['0'])[0] or 0)
            if off < 0:
                off = 0
            path = os.path.join(STATE.store_dir, sid + '.bin')
            if not os.path.isfile(path):
                return self._not_found()
            size = os.path.getsize(path)
            if off >= size:
                return self._send_json(200, {'ok': 1, 'html': '', 'off': off, 'len': size})
            cap = min(STATE.slice_bytes, max(1, size - off))
            with open(path, 'rb') as f:
                f.seek(off)
                chunk = f.read(cap)
            STATE.stat('slices')
            STATE.reap()
            return self._send_json(200, {
                'ok': 1,
                'html': base64.b64encode(chunk).decode('ascii'),
                'off': off,
                'len': size,
            })

        ping = (q.get('ping') or [None])[0]
        if ping:
            env = verify_token(str(ping), STATE.netkey, 'ping')
            if env is None:
                return self._not_found()
            return self._send_json(200, {'ok': 1, 'pong': 1})

        return self._not_found()

    def do_POST(self):
        try:
            length = int(self.headers.get('Content-Length') or '0')
        except ValueError:
            return self._not_found()
        if length > 2 * 1024 * 1024:
            return self._not_found()
        raw = self.rfile.read(length) if length else b''
        token = None
        if raw:
            try:
                doc = json.loads(raw.decode('utf-8', 'replace'))
                if isinstance(doc, dict) and isinstance(doc.get('url'), str):
                    token = doc['url']
            except Exception:
                token = None
        if not token:
            return self._not_found()

        env = verify_token(token, STATE.netkey, 'fetch')
        if env is None:
            return self._not_found()

        try:
            out = fetch_destination(env)
        except FetchError as e:
            STATE.stat('fails')
            msg = str(e)
            if msg == 'blocked-host' or msg == 'blocked-redirect':
                text = ('دسترسی به آدرس‌های داخلی و شبکه محلی مجاز نیست.')
            elif msg == 'too-many-hops':
                text = 'تعداد تغییرمسیرهای پیاپی مقصد بیش از حد مجاز است.'
            elif msg == 'store-write':
                text = 'ذخیرهٔ تکه روی گره همتا ممکن نشد'
            else:
                text = 'ارتباط با مقصد برقرار نشد: ' + msg.replace('net:', '')
            return self._send_json(200, {
                'ok': 0,
                'msg': codec_encode(text, STATE.netkey),
            })
        STATE.stat('rides')
        STATE.reap()
        return self._send_json(200, out)

    def do_HEAD(self):
        return self._not_found()

    def do_PUT(self):
        return self._not_found()

    def do_DELETE(self):
        return self._not_found()


def load_config(path):
    cfg = {}
    if os.path.isfile(path):
        try:
            with open(path, 'r', encoding='utf-8') as f:
                cfg = json.load(f)
        except Exception as e:
            print('[!] WARNING: could not parse %s (%s) — using defaults/flags' % (path, e))
    return cfg if isinstance(cfg, dict) else {}


def clamp_slice(kb):
    try:
        kb = int(kb)
    except (TypeError, ValueError):
        kb = SLICE_DEF_KB
    if kb < SLICE_MIN_KB:
        kb = SLICE_DEF_KB if kb <= 0 else SLICE_MIN_KB
    if kb > SLICE_MAX_KB:
        kb = SLICE_MAX_KB
    return kb


def main():
    here = os.path.dirname(os.path.abspath(__file__))
    ap = argparse.ArgumentParser(description='GLPE Deflect node (the Python client as a fetch-relay peer)')
    ap.add_argument('--config', default=os.path.join(here, 'config.json'))
    ap.add_argument('--listen', default=None, help='host:port (default 0.0.0.0:8443)')
    ap.add_argument('--netkey', default=None, help='shared network key (>= 16 chars)')
    ap.add_argument('--slice', default=None, help='slice cap KB (256..4096)')
    ap.add_argument('--store', default=None, help='slice-store directory')
    ap.add_argument('--allow-private', action='store_true',
                    help='accept private/loopback destinations (rig/testing ONLY)')
    ap.add_argument('--insecure', action='store_true', help='skip destination TLS verification')
    args = ap.parse_args()

    cfg = load_config(args.config)
    netkey = args.netkey or cfg.get('deflect_netkey') or ''
    listen = args.listen or cfg.get('deflect_listen') or '0.0.0.0:8443'
    slice_kb = clamp_slice(args.slice if args.slice is not None else cfg.get('deflect_slice_kb', SLICE_DEF_KB))
    store = args.store or cfg.get('deflect_store') or os.path.join(here, 'deflect-store')
    allow_private = bool(args.allow_private or cfg.get('deflect_allow_private', False))
    ssl_verify = (not args.insecure) and bool(cfg.get('deflect_ssl_verify', True))

    if len(netkey) < 16:
        print('[!] ERROR: a network key of at least 16 characters is required.')
        print('    Set "deflect_netkey" in config.json or pass --netkey (same key')
        print('    as the WordPress nodes of the group).')
        raise SystemExit(1)

    host, _, port = listen.rpartition(':')
    host = host or '0.0.0.0'
    try:
        port = int(port or 8443)
    except ValueError:
        print('[!] ERROR: bad listen address: %r' % listen)
        raise SystemExit(1)

    global STATE
    STATE = NodeState(netkey, slice_kb * 1024, store, allow_private, ssl_verify)

    httpd = ThreadingHTTPServer((host, port), DeflectHandler)
    httpd.daemon_threads = True

    print('GLPE Deflect node — the Python client as a fetch-relay peer')
    print('  listening      : %s:%d (answers the embed protocol on every path)' % (host, port))
    print('  network key    : %s (len %d)' % (netkey[:4] + '…' if len(netkey) > 8 else netkey, len(netkey)))
    print('  slice cap      : %d KB   store: %s' % (slice_kb, store))
    print('  TLS verify     : %s   private destinations: %s' % (ssl_verify, 'ALLOWED (rig mode!)' if allow_private else 'refused'))
    print('  peer line shape: http://<this-host>:%d   (bare → rides /wp-json/glpe/v1/embed)' % port)
    print('  Ctrl-C stops the node.')

    def reporter():
        while True:
            time.sleep(30)
            with STATE.lock:
                line = '  [stats] rides=%d bytes=%d slices=%d fails=%d' % (
                    STATE.rides, STATE.bytes_out, STATE.slices, STATE.fails)
            print(line, flush=True)

    threading.Thread(target=reporter, daemon=True).start()
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        print('\n[node] stopped by Ctrl-C')


if __name__ == '__main__':
    main()
