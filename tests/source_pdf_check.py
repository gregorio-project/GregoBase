#!/usr/bin/env python3
"""
End-to-end check of the page images of the sources made from a PDF (include/source_pdf.php), from the
import page and from the form of the source, against a running site whose PDF worker is run here:

    python3 tests/source_pdf_check.py http://127.0.0.1:8080 SITE_ROOT EDITOR EDITOR_PASSWORD USER USER_PASSWORD

EDITOR has the right 'sources', USER is a contributor; SITE_ROOT is the directory of the site (for
sources/<id>/ and deploy/pdf-worker.php, run with --once). Source 59 must have chants on its labels 1 to 192.
The sources made by the check are deleted at the end (their images go to sources/deleted/).
"""
import hashlib
import http.cookiejar
import json
import os
import re
import struct
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zlib

BASE, ROOT, EDITOR, EDITOR_PW, USER, USER_PW = sys.argv[1:7]
failures = 0


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def session(login, password):
    jar = http.cookiejar.CookieJar()
    s = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect)
    h = s.open(BASE + '/login').read().decode()
    n = re.search(r'name="gb_nonce" value="([^"]+)"', h).group(1)
    try:
        s.open(BASE + '/login', urllib.parse.urlencode({'gb_nonce': n, 'log': login, 'pwd': password, 'redirect_to': '/account'}).encode())
    except urllib.error.HTTPError as e:
        if e.code not in (301, 302, 303):
            raise
    return s


def multipart(fields, files=()):
    """fields: list of (name, value); files: list of (name, filename, bytes)"""
    b = uuid.uuid4().hex
    out = b''
    for k, v in fields:
        out += ('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (b, k, v)).encode()
    for k, fn, data in files:
        out += ('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\n'
                'Content-Type: application/octet-stream\r\n\r\n' % (b, k, fn)).encode() + data + b'\r\n'
    out += ('--%s--\r\n' % b).encode()
    return out, 'multipart/form-data; boundary=' + b


def req(s, path, fields=None, files=()):
    """(status, text, location); fields: list of pairs, sent as multipart/form-data"""
    r = urllib.request.Request(BASE + path)
    if fields is not None:
        body, ctype = multipart(fields, files)
        r = urllib.request.Request(BASE + path, data=body, headers={'Content-Type': ctype})
    try:
        x = s.open(r)
        return x.status, x.read().decode(), None
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode(), e.headers.get('Location')


def js(s, path, fields, files=()):
    code, text, _ = req(s, path, fields, files)
    try:
        return code, json.loads(text)
    except ValueError:
        return code, {'error': text[-300:]}


def check(name, cond, detail=''):
    global failures
    print(('ok   ' if cond else 'FAIL ') + name + ('' if cond else ': ' + re.sub(r'\s+', ' ', str(detail))[-600:]))
    if not cond:
        failures += 1


def form_nonce(html, action):
    m = re.search(r'<form action="[^"]*%s" method="post"[^>]*>\s*<input type="hidden" name="gb_nonce" value="([^"]+)"' % re.escape(action), html)
    return m.group(1) if m else None


def pdf(n, color=False):
    """A PDF of n pages, page k with a band whose width depends on k (so that each image differs)"""
    objs = ['<< /Type /Catalog /Pages 2 0 R >>', None]
    kids = []
    for k in range(n):
        stream = ('%s rg 20 %d %d 40 re f' % ('0.8 0.1 0.1' if color else '0 0 0', 400 - 10 * k, 40 + 20 * k)).encode()
        objs.append('<< /Length %d >>\nstream\n%s\nendstream' % (len(stream), stream.decode()))
        objs.append('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 450] /Contents %d 0 R >>' % len(objs))
        kids.append('%d 0 R' % len(objs))
    objs[1] = '<< /Type /Pages /Kids [%s] /Count %d >>' % (' '.join(kids), n)
    out = b'%PDF-1.4\n'
    offsets = []
    for i, o in enumerate(objs):
        offsets.append(len(out))
        out += ('%d 0 obj\n%s\nendobj\n' % (i + 1, o)).encode()
    x = len(out)
    out += ('xref\n0 %d\n0000000000 65535 f \n' % (len(objs) + 1)).encode()
    out += b''.join(('%010d 00000 n \n' % o).encode() for o in offsets)
    out += ('trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n' % (len(objs) + 1, x)).encode()
    return out


def png_info(path):
    """(width, height, color type) of a PNG"""
    with open(path, 'rb') as f:
        h = f.read(26)
    w, hh = struct.unpack('>II', h[16:24])
    return w, hh, h[25]


def images(sid):
    d = os.path.join(ROOT, 'sources', str(sid))
    n = 0
    while os.path.isfile(os.path.join(d, '%d.png' % n)):
        n += 1
    return n


def digest(sid, i):
    with open(os.path.join(ROOT, 'sources', str(sid), '%d.png' % i), 'rb') as f:
        return hashlib.md5(f.read()).hexdigest()


def worker():
    subprocess.run(['php', os.path.join(ROOT, 'deploy/pdf-worker.php'), '--once', '--quiet'], cwd=ROOT, check=True)


def api_pages(sid):
    with urllib.request.urlopen(BASE + '/api/sources/%d' % sid) as r:
        return json.loads(r.read().decode())['pages']


def upload(s, sid, nonce, data, mode, rules, before=None, color=False, chunk=None):
    """start, chunks, finish: (code, json of the last step)"""
    f = [('gb_nonce', nonce), ('action', 'start'), ('mode', mode), ('size', str(len(data)))]
    for a, b in rules:
        f += [('from[]', str(a)), ('label[]', b)]
    if before is not None:
        f.append(('before', str(before)))
    if color:
        f.append(('color', '1'))
    code, j = js(s, '/source/%d/import' % sid, f)
    if code != 200:
        return code, j
    size = chunk or j['chunk']
    for off in range(0, len(data), size):
        code, r = js(s, '/source/%d/import' % sid, [('gb_nonce', nonce), ('action', 'chunk'), ('import', str(j['id'])), ('offset', str(off))],
                     [('chunk', 'chunk', data[off:off + size])])
        if code != 200:
            return code, r
    return js(s, '/source/%d/import' % sid, [('gb_nonce', nonce), ('action', 'finish'), ('import', str(j['id']))])


def last_state(s, sid):
    code, text, _ = req(s, '/source/%d/import?status=1' % sid)
    return json.loads(text)


def source_form(s, sid, fields):
    """POST of the form of the source with ajax=1 (as gregobase.js does when a PDF comes with it)"""
    path = '/source/%s' % ('new' if not sid else '%d/edit' % sid)
    code, h, _ = req(s, path)
    n = form_nonce(h, path)
    return js(s, path, [('gb_nonce', n), ('ajax', '1')] + fields)


ed = session(EDITOR, EDITOR_PW)
user = session(USER, USER_PW)
made = []

# ---- 1. A new source sent with a PDF from its form: saved (JSON), then the PDF goes to its import
code, j = source_form(user, 0, [('title', 'PDF check refused'), ('year', '2000')])
check('a contributor can\'t send the form of a source', code == 403 and 'id' not in j, j)
code, j = source_form(ed, 0, [('title', ''), ('year', '2000')])
check('form with errors: JSON errors, nothing saved', code == 400 and j.get('errors') and 'id' not in j, j)
code, j = source_form(ed, 0, [('title', 'PDF check A'), ('year', '2000'), ('mode', 'replace')])
check('new source saved from the form (JSON with its import)', code == 200 and j.get('id') and j['import'].endswith('/source/%d/import' % j['id']), j)
a = j['id']
made.append(a)
code, j = upload(ed, a, j['nonce'], pdf(7), 'replace', [(3, '1'), (6, '1*')], chunk=1500)
check('PDF of 7 pages uploaded in chunks and queued', code == 200 and j.get('queued'), j)
check('state while waiting', last_state(ed, a)['status'] == 'queued')
worker()
st = last_state(ed, a)
check('import done', st['status'] == 'done', st)
check('7 images 480 pixels wide, grayscale', images(a) == 7 and png_info(os.path.join(ROOT, 'sources', str(a), '0.png'))[0] == 480
      and png_info(os.path.join(ROOT, 'sources', str(a), '0.png'))[2] in (0, 4), png_info(os.path.join(ROOT, 'sources', str(a), '0.png')))
check('labels from the numbering', api_pages(a) == ['', '', '1', '2', '3', '1*', '2*'], api_pages(a))
before = [digest(a, i) for i in range(7)]

# ---- 2. Insertion: 3 color pages before the image 3, the former ones renumbered, nothing overwritten
code, h, _ = req(ed, '/source/%d/import' % a)
nonce_a = form_nonce(h, '/source/%d/import' % a)
code, j = upload(ed, a, nonce_a, pdf(3, True), 'insert', [(1, 'x1')], before=3, color=True)
worker()
check('insertion done', last_state(ed, a)['status'] == 'done', last_state(ed, a))
check('10 images, the former ones moved unchanged', images(a) == 10 and [digest(a, i) for i in (0, 1, 5, 6, 7, 8, 9)] == before,
      images(a))
check('inserted images in color', png_info(os.path.join(ROOT, 'sources', str(a), '2.png'))[2] in (2, 6))
check('labels inserted', api_pages(a) == ['', '', 'x1', 'x2', 'x3', '1', '2', '3', '1*', '2*'], api_pages(a))
trash = [d for d in os.listdir(os.path.join(ROOT, 'sources', 'deleted')) if d.startswith('%d-' % a)]
check('former set of images kept in sources/deleted/', trash and len(os.listdir(os.path.join(ROOT, 'sources', 'deleted', trash[-1]))) == 7, trash)

# ---- 3. A source with more images than labels: the images without label are renumbered, not overwritten
extra = os.path.join(ROOT, 'sources', str(a), '10.png')
with open(os.path.join(ROOT, 'sources', str(a), '9.png'), 'rb') as f, open(extra, 'wb') as g:
    g.write(f.read() + b'extra')
had = [digest(a, i) for i in range(11)]
code, j = upload(ed, a, nonce_a, pdf(2), 'insert', [(1, 'y1')], before=2)
worker()
check('insertion with an image without label', last_state(ed, a)['status'] == 'done' and images(a) == 13
      and [digest(a, i) for i in [0] + list(range(3, 13))] == had, (last_state(ed, a), images(a)))
check('labels inserted', api_pages(a)[:4] == ['', 'y1', 'y2', ''] and len(api_pages(a)) == 12, api_pages(a))

# ---- 4. A source with labels but no images: its images only, from the form, labels of the form kept
code, j = source_form(ed, 0, [('title', 'PDF check B'), ('year', '2001'), ('pages', 'i\nii\n1\n2')])
b = j['id']
made.append(b)
code, j = upload(ed, b, j['nonce'], pdf(4), 'images', [(1, 'zzz')])
worker()
check('images only: 4 images, the labels of the form kept', last_state(ed, b)['status'] == 'done' and images(b) == 4
      and api_pages(b) == ['i', 'ii', '1', '2'], (last_state(ed, b), api_pages(b)))

# ---- 5. Replacement that would take their page from chants: refused at the end, the source unchanged
code, h, _ = req(ed, '/source/59/import')
n59 = form_nonce(h, '/source/59/import')
pages59 = api_pages(59)
had59 = images(59)
code, j = upload(ed, 59, n59, pdf(5), 'replace', [(1, '1')])
worker()
st = last_state(ed, 59)
check('replacement refused: chants would lose their page', st['status'] == 'error' and 'would lose their page' in (st['error'] or ''), st)
check('source 59 unchanged', api_pages(59) == pages59 and images(59) == had59)

# ---- 6. Chunks: out of order or sent twice refused, not a PDF refused
data = pdf(2)
code, j = js(ed, '/source/%d/import' % b, [('gb_nonce', form_nonce(req(ed, '/source/%d/import' % b)[1], '/source/%d/import' % b)),
                                           ('action', 'start'), ('mode', 'images'), ('size', str(len(data)))])
imp = j['id']
nb = form_nonce(req(ed, '/source/%d/import' % b)[1], '/source/%d/import' % b)
chunk = lambda off, d: js(ed, '/source/%d/import' % b, [('gb_nonce', nb), ('action', 'chunk'), ('import', str(imp)), ('offset', str(off))],
                          [('chunk', 'chunk', d)])
code, r = chunk(0, data[:100])
check('first chunk accepted', code == 200 and r.get('received') == 100, r)
code, r = chunk(0, data[:100])
check('the same chunk again refused (offset already taken)', code == 400 and 'out of order' in r.get('error', ''), r)
code, j = js(ed, '/source/%d/import' % b, [('gb_nonce', nb), ('action', 'start'), ('mode', 'images'), ('size', '10')])
code, r = js(ed, '/source/%d/import' % b, [('gb_nonce', nb), ('action', 'chunk'), ('import', str(j.get('id', 0))), ('offset', '0')],
             [('chunk', 'chunk', b'not a pdf!')])
check('not a PDF refused', code == 400 and 'isn\'t a PDF' in r.get('error', ''), r)

# ---- 7. The pages of the form and of the import, without PHP warning
for p in ('/source/new', '/source/%d/edit' % a, '/source/%d/import' % a, '/source/%d?images=1' % a):
    code, h, _ = req(ed, p)
    check('page %s' % p, code == 200 and 'Warning' not in h and 'pdf-fields' in h if 'images=1' not in p else code == 200, h[-300:])

# ---- Clean-up: the sources made here are deleted
for sid in made:
    path = '/source/%d/edit' % sid
    code, h, _ = req(ed, path)
    code, h, loc = req(ed, path, [('gb_nonce', form_nonce(h, path)), ('delete', '1')])
    check('source %d deleted' % sid, code == 303, h[-300:])

print('%d failure(s)' % failures)
sys.exit(1 if failures else 0)
