#!/usr/bin/env python3
"""
End-to-end check of the roles (pages/roles.md): /admin/accounts and /chant/<id>/editorial, against a running site:

    python3 tests/roles_check.py http://127.0.0.1:8080 ADMIN ADMIN_PASSWORD USER USER_PASSWORD

ADMIN is an administrator, USER a contributor; chants 132 and 133 must exist and not be duplicates.
USER ends as an active contributor again, and the two chants as they were.
"""
import http.cookiejar
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE, ADMIN, ADMIN_PW, USER, USER_PW = sys.argv[1:6]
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


def get(s, path, data=None):
    """(status, text, location)"""
    try:
        r = s.open(BASE + path, urllib.parse.urlencode(data).encode() if data is not None else None)
        return r.status, r.read().decode(), None
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode(), e.headers.get('Location')


def check(name, cond, detail=''):
    global failures
    print(('ok   ' if cond else 'FAIL ') + name + ('' if cond else ': ' + re.sub(r'\s+', ' ', re.sub('<[^>]+>', ' ', str(detail)))[-800:]))
    if not cond:
        failures += 1


def nonce(html):
    return re.search(r'<form action="[^"]*" method="post"><input type="hidden" name="gb_nonce" value="([^"]+)"', html).group(1)


admin = session(ADMIN, ADMIN_PW)
user = session(USER, USER_PW)

# A contributor has no editorial or account rights
s, h, _ = get(user, '/chant/133/editorial')
check('a contributor can\'t mark duplicates', s == 200 and 'Only editors and administrators' in h, h)
s, h, _ = get(user, '/admin/accounts')
check('a contributor can\'t open /admin/accounts', s == 403, s)
s, h, _ = get(user, '/chant/133')
check('no Editorial link for a contributor', '/editorial' not in h, h)

# The admin finds the account and makes it an editor
s, h, _ = get(admin, '/admin/accounts?q=' + urllib.parse.quote(USER))
m = re.search(r'href="[^"]*admin/accounts\?user=(\d+)">' + re.escape(USER) + '<', h)
check('the admin finds the account', s == 200 and m, h)
uid = m.group(1)
s, h, _ = get(admin, '/admin/accounts?user=' + uid)
check('the account page shows its contributions', 'proofreading(s)' in h, h)
s, h, _ = get(admin, '/admin/accounts?user=' + uid, {'gb_nonce': nonce(h), 'role': 'editor', 'active': '1', 'reason': ''})
check('the admin makes it an editor, without a reason', 'Saved.' in h and 'Contributor → Editor' in h, h)
s, h, _ = get(admin, '/admin/accounts?user=' + uid)
s, h, _ = get(admin, '/admin/accounts?user=' + uid, {'gb_nonce': nonce(h), 'role': 'admin', 'active': '1', 'reason': 'Test of the roles'})
s, h, _ = get(admin, '/admin/accounts?user=' + uid)
s, h, _ = get(admin, '/admin/accounts?user=' + uid, {'gb_nonce': nonce(h), 'role': 'editor', 'active': '1', 'reason': 'Test of the roles'})
check('a change with a reason', 'Saved.' in h and 'Administrator → Editor' in h, h)
s, h, _ = get(admin, '/admin/accounts')
check('it is listed, and in the last changes with the reason', USER + '</a>' in h and 'Test of the roles' in h, h)
s, h, _ = get(admin, '/admin/accounts?role=editor')
check('the list of the accounts, by role', 'class="accounts-list"' in h and USER + '</a>' in h and ADMIN + '</a>' not in h, h)
s, h, _ = get(admin, '/admin/accounts?role=contributor&status=active&sort=registered&page=9999')
check('the list of the accounts, with filters and a page out of range', s == 200 and USER + '</a>' not in h, h)
s, h, _ = get(admin, '/admin/accounts?q=' + urllib.parse.quote(ADMIN))
mine = re.search(r'admin/accounts\?user=(\d+)">' + re.escape(ADMIN) + '<', h).group(1)
s, h, _ = get(admin, '/admin/accounts?user=' + mine)
check('an admin can\'t change their own account', 'This is your account' in h and 'name="role"' not in h, h)

# The editor marks 133 as a duplicate of 132, then undoes it
s, h, _ = get(user, '/chant/133')
check('the Editorial link for an editor', '/chant/133/editorial' in h, h)
s, h, _ = get(user, '/chant/133/editorial')
s, h, _ = get(user, '/chant/133/editorial', {'gb_nonce': nonce(h), 'duplicateof': '133', 'comment': 'Same chant, test of the roles'})
check('not a duplicate of itself', 'of itself' in h, h)
s, h, _ = get(user, '/chant/133/editorial')
s, h, _ = get(user, '/chant/133/editorial', {'gb_nonce': nonce(h), 'duplicateof': BASE + '/chant/132', 'comment': 'Same chant, test of the roles'})
check('133 marked as a duplicate of 132', 'Saved' in h and 'history of the score' in h, h)
s, h, loc = get(user, '/chant/133')
check('its page leads to 132', s == 301 and loc.endswith('/chant/132'), (s, loc))
s, h, _ = get(user, '/chant/132/editorial')
check('132 lists its duplicate', '/chant/133/editorial' in h, h)
s, h, _ = get(user, '/chant/132/editorial', {'gb_nonce': nonce(h), 'duplicateof': '133', 'comment': 'Loop, test of the roles'})
check('no loop of duplicates', 'is itself (through other ones) a duplicate of this one' in h, h)
s, h, _ = get(user, '/chant/133/editorial')
s, h, _ = get(user, '/chant/133/editorial', {'gb_nonce': nonce(h), 'duplicateof': '', 'comment': 'Undone, test of the roles'})
m = re.search(r'href="([^"]*/chant/133/history/\d+/\d+)"', h)
check('undone', 'Saved' in h and m, h)
s, h, _ = get(user, m.group(1)[len(urllib.parse.urlparse(BASE).path):] if m else '/')
check('the history shows the change and its reason', 'duplicateof' in h and 'Undone, test of the roles' in h, h)
s, h, _ = get(user, '/chant/133')
check('133 is shown again', s == 200, s)

# The admin suspends the account: it is logged out; then lets it in again, as a contributor
s, h, _ = get(admin, '/admin/accounts?user=' + uid)
s, h, _ = get(admin, '/admin/accounts?user=' + uid, {'gb_nonce': nonce(h), 'role': 'editor', 'reason': 'Test of the suspension'})
check('the admin suspends it', 'can no longer log in' in h, h)
s, h, loc = get(user, '/account')
check('the suspended account is logged out', s in (302, 303) and 'login' in (loc or ''), (s, loc))
s, h, _ = get(admin, '/admin/accounts?user=' + uid)
s, h, _ = get(admin, '/admin/accounts?user=' + uid, {'gb_nonce': nonce(h), 'role': 'contributor', 'active': '1', 'reason': 'End of the test of the roles'})
check('back to an active contributor', 'Saved.' in h and 'let in again' in h and 'Editor → Contributor' in h, h)

# Write API access for a contributor ("power user"), then taken back
user = session(USER, USER_PW)  # logged out by the suspension
s, h, _ = get(admin, '/admin/accounts?user=' + uid)
s, h, _ = get(admin, '/admin/accounts?user=' + uid, {'gb_nonce': nonce(h), 'role': 'contributor', 'active': '1', 'api_access': '1', 'reason': 'Runs scripts, test of the roles'})
check('the admin gives API access', 'Saved.' in h and 'API access given' in h, h)
s, h, _ = get(user, '/account')
check('the account can make tokens', 'id="api"' in h, h)
s, h, _ = get(admin, '/admin/accounts?user=' + uid)
s, h, _ = get(admin, '/admin/accounts?user=' + uid, {'gb_nonce': nonce(h), 'role': 'contributor', 'active': '1', 'reason': 'End of the test of the roles'})
check('the admin takes it back', 'API access taken back' in h, h)
s, h, _ = get(user, '/account')
check('no more tokens', 'id="api"' not in h, h)

print('%d failure(s)' % failures)
sys.exit(1 if failures else 0)
