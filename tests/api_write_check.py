#!/usr/bin/env python3
"""
End-to-end checks of the write API, against a running site with a database (CI, or locally):

    python3 tests/api_write_check.py http://127.0.0.1:8080/api/index.php AGENT_TOKEN SCRIPT_TOKEN

The tokens belong to one account, with every scope; the site must have GB_API_AGENT_MODE = 'direct'
and a gregorio (or tests/fake-gregorio) on its PATH. Chants 132 and 1000 of the public dump are changed.
"""
import json
import sys
import urllib.error
import urllib.request

BASE, AGENT, SCRIPT = sys.argv[1:4]
failures = 0


def call(method, path, token=None, body=None):
    data = None if body is None else json.dumps(body).encode()
    req = urllib.request.Request(BASE + path, data=data, method=method)
    if token:
        req.add_header('Authorization', 'Bearer ' + token)
    req.add_header('Content-Type', 'application/json')
    try:
        with urllib.request.urlopen(req) as r:
            return r.status, json.loads(r.read() or b'null')
    except urllib.error.HTTPError as e:
        raw = e.read()
        try:
            return e.code, json.loads(raw)
        except ValueError:
            return e.code, raw.decode(errors='replace')


def check(name, cond, detail=''):
    global failures
    print(('ok   ' if cond else 'FAIL ') + name + ('' if cond else ': ' + str(detail)[:800]))
    if not cond:
        failures += 1


def chant(i):
    return call('GET', '/chants/%d' % i)[1]


def edit(i, fields, token=AGENT, dry=False, revision=None, comment='Change made by the test suite'):
    c = chant(i)
    return call('PATCH', '/chants/%d%s' % (i, '?dry_run=1' if dry else ''), token,
                {'revision': revision or c['revision'], 'comment': comment, 'fields': fields})


s, me = call('GET', '/me', AGENT)
check('GET /me with an agent token', s == 200 and me['token']['kind'] == 'agent', me)
s, r = call('GET', '/me')
check('GET /me without a token is refused', s == 401, r)
s, r = call('GET', '/me', 'gb_' + '0' * 40)
check('an unknown token is refused', s == 401, r)

c = chant(132)
gabc = c['gabc']['elements'][-1]['content']

# Dry run: nothing changes
s, r = edit(132, {'remarks': 'Test of the write API'}, dry=True)
check('dry run says what would change', s == 200 and r['dry_run'] and 'remarks' in r['changes'], r)
check('dry run changes nothing', chant(132)['revision'] == c['revision'])

# Conflicts, fields, comment
s, r = edit(132, {'remarks': 'x'}, revision='0123456789abcdef')
check('an old revision is refused (409)', s == 409 and r['details']['revision'] == c['revision'], r)
s, r = edit(132, {'nonsense': 1})
check('an unknown field is refused', s == 400 and r['error'] == 'unknown_field', r)
s, r = edit(132, {'mode': '13'})
check('an unknown mode is refused', s == 400, r)
s, r = edit(132, {'remarks': 'x'}, comment='short')
check('a short comment is refused', s == 400 and r['error'] == 'comment', r)
s, r = edit(132, {'duplicate_of': 1})
check('duplicate_of is for editors on the site', s == 403, r)

# Music: an agent can't remove a sign, a script can; gregorio errors are refused
s, r = edit(132, {'gabc': {'storage': c['gabc']['storage'], 'elements': c['gabc']['elements'][:-1] + [{'type': 'gabc', 'content': gabc.replace('.', '', 1)}]}})
check('an agent removing a dot is refused', s == 422 and r['error'] == 'music_removed', r)
s, r = edit(132, {'gabc': {'storage': c['gabc']['storage'], 'elements': c['gabc']['elements'][:-1] + [{'type': 'gabc', 'content': gabc + ' SYNTAXERROR(f)'}]}})
check('new gregorio errors are refused', s == 422 and r['error'] == 'gregorio_errors', r)

# A real change, with the agent in the history
s, r = edit(132, {'remarks': 'Test of the write API', 'tags': [t['tag'] for t in c['tags']] + ['API test tag']})
check('an agent changes remarks and tags', s == 200 and r['changed'] and r['changeset'], r)
after = chant(132)
check('the change is there', after['remarks'] == 'Test of the write API' and 'API test tag' in [t['tag'] for t in after['tags']], after)
s, r = edit(132, {'remarks': 'Test of the write API'})
check('the same value again changes nothing', s == 200 and not r['changed'], r)

# Script token: no music removed either; a sign moved is fine
s, r = edit(132, {'gabc': {'storage': c['gabc']['storage'], 'elements': c['gabc']['elements'][:-1] + [{'type': 'gabc', 'content': gabc.replace('.', '', 1)}]}},
            token=SCRIPT, dry=True)
check('a script removing a dot is refused too', s == 422 and r['error'] == 'music_removed', r)
s, r = edit(132, {'remarks': 'Script change'}, token=SCRIPT, dry=True)
check('a script changes other fields', s == 200 and r['changed'], r)

# Creation and duplicates
new = {'comment': 'New score added by the test suite', 'gabc_file': 'name: Test of the API;\noffice-part: Antiphona;\nmode: 1;\n%%\n(c4) Te(f)st(g) (::)'}
s, r = call('POST', '/chants', AGENT, new)
check('a new score from a .gabc file', s == 201 and r['chant_id'], r)
created = r.get('chant_id')
if created:
    n = chant(created)
    check('its fields come from the headers', n['incipit'] == 'Test of the API' and n['usage'] == 'an' and n['mode'] == '1', n)
book = dict(new, gabc_file='name: Test of the book header;\nmode: 4;\nbook: Antiphonale Monasticum, 1934, p. 7 & Nowhere, 1900, p. 1;\n%%\n(c4) B(f) (::)')
s, r = call('POST', '/chants?dry_run=1', AGENT, book)
check('the book header gives the source and page', s == 200 and [(str(x['source']), x['page']) for x in r.get('changes', {}).get('sources', {}).get('new', [])] == [('7', '7')]
      and any('Nowhere' in n for n in r.get('notes', [])), r)
s, r = call('POST', '/chants', AGENT, new)
check('the same score again is a possible duplicate', s == 409 and r['error'] == 'possible_duplicate', r)

# Problem report
s, r = call('POST', '/chants/132/pleasefix', AGENT, {'text': 'The dot after the third note looks misplaced'})
check('an agent reports a problem', s == 201, r)

# Batch: dry run by default, then applied, then reverted
c1000 = chant(1000)
ops = [{'op': 'edit', 'id': 1000, 'revision': c1000['revision'], 'comment': 'Batch change by the test suite', 'fields': {'remarks': 'Batch test'}},
       {'op': 'edit', 'id': 132, 'revision': chant(132)['revision'], 'comment': 'Batch change by the test suite', 'fields': {'commentary': 'Batch test'}}]
s, r = call('POST', '/batch', AGENT, {'operations': ops})
check('a batch is a dry run by default', s == 200 and r['dry_run'] and not r['failed'], r)
check('the dry batch changed nothing', chant(1000)['revision'] == c1000['revision'])
s, r = call('POST', '/batch', AGENT, {'operations': ops + [ops[0]]})
check('a chant twice in a batch is refused', s == 400, r)
bad = ops + [{'op': 'edit', 'id': 9525, 'revision': 'old', 'comment': 'Batch change by the test suite', 'fields': {'remarks': 'x'}}]
s, r = call('POST', '/batch', AGENT, {'operations': bad, 'apply': True, 'atomic': True})
check('an atomic batch with a failure writes nothing', s == 200 and not r['applied'] and r['failed'] == 1, r)
s, r = call('POST', '/batch', AGENT, {'operations': ops, 'apply': True, 'comment': 'Test batch'})
check('a batch applied', s == 200 and r['applied'] and not r['failed'] and len(r['batch']['changesets']) == 2, r)
batch = r.get('batch', {}).get('id')
check('batch changes are there', chant(1000)['remarks'] == 'Batch test' and chant(132)['commentary'] == 'Batch test')
s, r = call('POST', '/batches/%s/revert' % batch, AGENT, {})
check('the batch is reverted', s == 200 and len(r['reverted']) == 2 and not r['skipped'], r)
check('the values are back', chant(1000)['remarks'] == c1000['remarks'] and chant(132)['commentary'] == c['commentary'],
      (chant(1000)['remarks'], c1000['remarks']))
s, r = call('POST', '/batches/%s/revert' % batch, AGENT, {})
check('a batch is reverted once', s == 409, r)

print('%d failure(s)' % failures)
sys.exit(1 if failures else 0)
