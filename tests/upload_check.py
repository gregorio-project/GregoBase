#!/usr/bin/env python3
"""
End-to-end check of the batch upload page (app/upload.php), against a running site:

    python3 tests/upload_check.py http://127.0.0.1:8080 LOGIN PASSWORD

LOGIN must be an editor or an admin; gregorio (or tests/bin/gregorio) must be on the site's PATH.
"""
import html as htmlmod
import http.cookiejar
import io
import re
import sys
import urllib.parse
import urllib.request
import uuid
import zipfile

BASE, LOGIN, PASSWORD = sys.argv[1:4]
jar = http.cookiejar.CookieJar()
web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
failures = 0
RUN = uuid.uuid4().hex[:6]  # incipits of this run, so that it can run again on the same database


def check(name, cond, detail=''):
    global failures
    print(('ok   ' if cond else 'FAIL ') + name + ('' if cond else ': ' + str(detail)[:1500]))
    if not cond:
        failures += 1


def nonce(html, action):
    return re.search(r'name="gb_nonce" value="([^"]+)" /><input type="hidden" name="action" value="%s"' % action, html).group(1)


def multipart(fields, files):
    b = uuid.uuid4().hex
    out = io.BytesIO()
    for k, v in fields:
        out.write(('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (b, k, v)).encode())
    for name, data in files:
        out.write(('--%s\r\nContent-Disposition: form-data; name="files[]"; filename="%s"\r\nContent-Type: application/octet-stream\r\n\r\n' % (b, name)).encode())
        out.write(data + b'\r\n')
    out.write(('--%s--\r\n' % b).encode())
    return out.getvalue(), 'multipart/form-data; boundary=' + b


h = web.open(BASE + '/login').read().decode()
n = re.search(r'name="gb_nonce" value="([^"]+)"', h).group(1)
web.open(BASE + '/login', urllib.parse.urlencode({'gb_nonce': n, 'log': LOGIN, 'pwd': PASSWORD, 'redirect_to': '/scores'}).encode())

h = web.open(BASE + '/upload').read().decode()
check('the upload form', 'Check the files' in h, h[-500:])

z = io.BytesIO()
with zipfile.ZipFile(z, 'w') as f:
    f.writestr('hymns/b.gabc', 'name: Upload test B ' + RUN + ';\noffice-part: Hymnus;\nmode: 8;\n%%\n(c4) B(g)e(h) (::)')
    # source and page from the book header, instead of the common source
    f.writestr('hymns/d.gabc', 'name: Upload test D ' + RUN + ';\nmode: 2;\nbook: Antiphonale Monasticum, 1934, p. 7 & Nowhere, 1900, p. 1;\n%%\n(c4) D(f) (::)')
    f.writestr('hymns/c.gabc', 'name: Upload test C ' + RUN + ';\n%%\n(c4) C(g) SYNTAXERROR(h) (::)')
files = [('a.gabc', ('name: Upload test A ' + RUN + ';\noffice-part: Antiphona;\nmode: 1;\n%%\n(c4) A(f)ve(g) (::)').encode()),
         ('dup.gabc', ('name: Upload test A ' + RUN + ';\noffice-part: Antiphona;\nmode: 1;\n%%\n(c4) A(f)ve(gh) (::)').encode()),
         ('hymns.zip', z.getvalue())]
body, ctype = multipart([('gb_nonce', nonce(h, 'check')), ('action', 'check'), ('source', '3'), ('tags', 'Upload test, Hymni'),
                         ('comment', 'Batch upload by the test suite'), ('prepared_with', 'Test AI 1.0')], files)
req = urllib.request.Request(BASE + '/upload', data=body, headers={'Content-Type': ctype})
h = web.open(req).read().decode()
check('5 files read, 3 can be added (a duplicate inside the upload)', '5 file(s) read, 3 can be added' in h and 'Possible duplicate of a.gabc' in h, re.sub(r'\s+', ' ', re.sub('<[^>]+>', ' ', h))[-1500:])
check('the gregorio error is shown', 'gregorio reports errors' in h, h[-1500:])
check('the book header gives the source', 'Antiphonale Monasticum, 1934, p. 7' in h and 'book &quot;Nowhere, 1900, p. 1&quot; is no GregoBase source' in h, h[-2500:])

# Apply: the form as the browser would send it (checked boxes only)
form = dict(re.findall(r'<input type="hidden" name="([^"]+)" value="([^"]*)"', h))
data = [(k, htmlmod.unescape(v)) for k, v in form.items()]
# The two that can be added, and the duplicate, chosen anyway
data += [(m, '1') for m in re.findall(r'<input type="checkbox" name="(add\[\d+\])" value="1"(?: checked="checked")? />', h)]
data += [(m, '12') for m in re.findall(r'<input name="(file\[\d+\]\[page\])"', h)]
h = web.open(BASE + '/upload', urllib.parse.urlencode(data).encode()).read().decode()
m = re.search(r'(\d+) score\(s\) added, as <a href="[^"]*batch/(\d+)"', h)
check('4 scores added as one batch', m and m.group(1) == '4', re.sub('<[^>]+>', ' ', h)[-800:])
if m:
    b = web.open(BASE + '/batch/' + m.group(2)).read().decode()
    check('the batch lists them', b.count('/history/') == 4, b[-800:])
    check('the batch names the AI that prepared them', ', prepared with Test AI 1.0' in b and '(API)' not in b, b[-800:])
    u = web.open(BASE + '/updates').read().decode()
    check('so do the latest changes', ', prepared with Test AI 1.0' in u, u[-800:])
    api = urllib.request.urlopen(BASE + '/api/index.php/chants?source=3&since=%d' % (__import__('time').time() - 3600)).read().decode()
    check('they are in the source', api.count(RUN) == 3, api[-300:])
    api = urllib.request.urlopen(BASE + '/api/index.php/chants?source=7&since=%d' % (__import__('time').time() - 3600)).read().decode()
    check('the one with a book header is in its source', api.count(RUN) == 1 and 'Upload test D' in api, api[-300:])
print('%d failure(s)' % failures)
sys.exit(1 if failures else 0)
