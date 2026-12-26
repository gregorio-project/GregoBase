# Write API: design

The write API adds authenticated `POST` and `PATCH` requests to the read API (`/api/…`). Personal tokens
authenticate the requests. The API also offers dry runs, checks every score with gregorio, and refuses any write
that would overwrite a more recent change. The history records which agent (AI or script) wrote each change.
Nothing is ever deleted: each write goes through a changeset like a change made on the site, and a whole batch
can be reverted at once.

This page explains the choices and their reasons. The endpoints are described in `api/openapi.yaml`, and the
rules for agents in `docs/api-agents.md`.

## Decisions

- **AI agents write at one of three levels**, chosen per site with `GB_API_AGENT_MODE`. The levels are described
  in "Levels for AI agents" below. The default is `humans`: agents can only read.
- **Who has tokens**: administrators, editors, and the contributors an administrator gave access to the write
  API. That access is given on `/admin/accounts`, or with `deploy/api-access.php`. It is meant for "power users"
  who run scripts on the scores but don't want the editor role. The roles are defined on `/roles`
  (`pages/roles.md`).
- **The API never removes music**, whatever the token: an AI that thinks a sign is wrong reports it
  ("Please fix") instead of deleting it. A sign that has to go is removed on the site, one score at a time.
  This applies to `script` tokens too: nothing stops an AI from saying it is a script, so the kind of a token is
  only a declaration.
- **AI agents may create scores**, with detection of likely duplicates and a lower daily limit than for changes.

## Lessons from the automatic corrections

The 172 automatic corrections applied on 13 December 2026 showed three flaws that an API must not repeat at a
larger scale:

- **Musical signs were deleted.** The rule removed a lone `(.)` or `(')`, or a sign written before its note.
  An automatic rule can't tell whether that is a typo, a full stop of the text or a lost note.
- **Contributors found out afterwards**, by looking at the scores, and said so publicly ("Fixed AI correction").
  Yet the changes were signed: they were made with an account created for them, named "Olivier Berten with
  Claude AI". A signature is not enough: the changes of one run must also be grouped, so that people can review
  them in one place, and kept apart from the person's own changes.
- **A second script was needed to repair them**, because there was no way to revert a batch.

Hence five principles:

1. A write by an AI is always signed with the human account that answers for it and the name of the agent,
   without a separate account. Both are shown in the history, and the writes of one run form a batch, with its
   own page.
2. Every write can be tried as a dry run, and a batch is a dry run by default.
3. A write that doesn't start from the current version of the score is refused, so no human correction is ever
   overwritten silently.
4. The API never removes music, whatever the token.
5. A batch is reverted in one request, without touching the scores that someone else changed since.

## Authentication with tokens

Each token belongs to a human account, which answers for it: there are no separate "robot" accounts. A user
makes tokens on the account page, sees each one only once, and can revoke it at any time.

- **Format**: `gb_` followed by 40 random hexadecimal characters, sent in the header
  `Authorization: Bearer …`. Only its SHA-256 hash is stored, as for the password reset links.
- **Table `gregobase_api_tokens`**: id, user_id, label, kind (`script` or `agent`), agent name, scopes, creation,
  last use, expiry, revocation.
- **Kind `agent`**: required for an AI. The agent's name, for example "Claude Opus 5.5", is set when the token is
  made, and the agent can't change it. The kind `script` is for programs written and checked by a person.
- **Expiry**: 90 days by default, one year at most.
- **Switching off**:
  - `GB_API_WRITE` in the site's configuration closes all writes through the API at once, and READONLY mode
    closes them too;
  - when an account loses its access to the API (role or access taken back on `/admin/accounts`, or the account
    is suspended), its tokens are revoked or refused.
- **No cookies and no CSRF tokens** on these requests: the token is enough, and no cross-site browser request
  can write (no CORS for writes).

## Scopes

A token never does more than its account could do on the site. When it is made, its owner chooses what it may
do besides reading.

| Scope | What it allows | Agent tokens |
| --- | --- | --- |
| `chants:edit` | Change the fields of an existing score (GABC, incipit, mode, usage, tags, remarks…) | Yes, without removing music |
| `chants:create` | Add a score | Yes, with a lower limit |
| `chants:sources` | Set the sources of a score (book, page, sequence) | Yes |
| `pleasefix` | Report a problem on a score | Yes |

Editorial decisions are not in the API: they stay on the site, for editors (`/chant/<id>/editorial`). These are
"duplicate of" and "under copyright". No scope deletes a score, a changeset or a source, or creates a source.
Unknown tags are created, as on the site.

## Endpoints

Fields have the same names as in the read API and the export, so an agent can read a score, change it and send
it back as it is.

| Request | Purpose |
| --- | --- |
| `GET /api/me` | Check a token: account, agent, scopes, quotas left, mode of the site |
| `PATCH /api/chants/{id}` | Change a score: only the fields sent change; `revision` and `comment` required |
| `POST /api/chants` | Add a score, in JSON or as a `.gabc` file (`gabc_file`) |
| `POST /api/chants/{id}/pleasefix` | Report a problem, in free text |
| `POST /api/batch` | Up to 100 operations of the three kinds above; a dry run unless `"apply": true` |
| `GET /api/batches/{id}` | A batch: its operations and changesets |
| `POST /api/batches/{id}/revert` | Revert a batch (its author, or an administrator) |
| `GET /api/proposals/{id}` | State of a proposal (`proposals` mode) |

Every write accepts `?dry_run=1`. It then returns exactly what would be written: the differences field by field,
gregorio's verdict before and after, and warnings. A real write returns the changeset and the new revision.

The headers of a `.gabc` file fill the fields of a new score: `name`, `office-part`, `mode`, `mode-differentia`,
`transcriber`, `commentary` and `book`. The `book` header is read as GregoBase writes it in its exports, for
example `book: The Liber Usualis, 1961, p. 12;`, with several books joined by ` & `. Each book is matched to a
source by its title and year. A book that matches no source is reported in `notes` and left out.

Example of a change:

```json
PATCH /api/chants/9525
{
  "revision": "3f2a9c0d1e4b5a67",
  "comment": "Clef c3 instead of c4, as in the Liber usualis p. 123",
  "fields": { "gabc": "(c3) Ky(f)ri(gh)e(h) …" }
}
```

## Safeguards

Every write goes through the same checks, in this order. The first one that fails stops it, and the answer
says why.

1. **Starting version.** `revision` must be the current revision of the score. It is given by
   `GET /api/chants/{id}`, and in the `ETag` header. The revision is a hash of the fields, tags and sources, and
   the score is locked while it is written. If someone changed the score in the meantime, the write is refused
   with 409 and the current revision: the agent must read the score again before writing.
2. **Fields.** The same rules as the edit form apply (usage, mode, language, initial). An unknown field, or an
   editorial one, is refused instead of being ignored silently. The size of the GABC is limited to 200 KB.
3. **gregorio.** The new GABC is compiled by gregorio alone, without TeX, before anything is written. The write
   is refused if gregorio reports an error that wasn't there before. A score already in error can still be
   changed, as long as its number of errors doesn't rise.
4. **Music removed (every token, scripts included).** What is between the brackets is counted before and after:
   notes, clefs, bars, dots, episemas, quilismas, liquescences, accidentals, attributes, NABC… If any count goes
   down, the write is refused with the list of what would disappear, and the agent is asked to report the
   problem instead. Moving a sign or changing a pitch is still allowed. It is shown in the answer, and in the
   comment of the changeset as " [music changed]".
5. **Duplicates when adding.** A new score with the same incipit, usage and mode as an existing one is refused
   with 409 and the candidates, unless `"allow_duplicate": true` is sent.
6. **Comment required**, at least 10 characters: contributors read it in the history.

A batch handles each operation separately and gives one result per operation. With `"atomic": true`, it writes
nothing if a single operation fails. A score can appear only once in a batch.

## Levels for AI agents

`GB_API_AGENT_MODE`, in the site's configuration, has three values. Tokens of kind `script` write in all three.

| Value | AI agents |
| --- | --- |
| `humans` (default) | Read only: no agent tokens, writes refused (403) |
| `proposals` | Go through every safeguard, then their writes wait until another person accepts them |
| `direct` | Write directly, with every safeguard |

In `proposals` mode:

- **Page `/proposals`**: each proposal shows the score, the differences field by field, gregorio's verdict, the
  agent and its account. Any logged-in contributor may accept or reject it, except the owner of the token.
- **Accepting** writes the proposal as a changeset in the name of the token's account, with the agent, and
  "(accepted by …)" in the comment. If the score has changed since, the proposal becomes "stale" and is not
  applied.
- **Answer of the API**: 202 with the id of the proposal. `GET /api/proposals/{id}` gives its state (pending,
  accepted, rejected, stale).

## History and revert

A write through the API makes exactly the same rows as a change on the site: `gregobase_changesets`, and the
former values in `gregobase_changes`. Three new columns of `gregobase_changesets` record the token (`token_id`),
the agent (`agent`, empty for a person) and the batch (`batch_id`).

- **History and latest changes** read for example "Olivier Berten via Claude Opus 5.5 (API)", with a link to the
  batch.
- **Content prepared by an AI, written by a person**: when someone uploads files that an AI transcribed or
  corrected, they name the AI ("Prepared with an AI" on `/upload`, `--agent` for the import command). The name goes
  in the same `agent` column, and the history reads "bbloomf, prepared with Claude Opus 4", without "(API)": the
  AI wrote nothing in the database itself. Like the kind of a token, it is a declaration of the person.
- **Batch page** (`/batch/<id>`): every score a batch touched, so that a person can review it all at once.
- **Reverting a batch**: each score gets back its values from before the batch, through a new changeset
  "Revert of API batch N", and the history keeps everything. A score that someone else changed since is not touched,
  and it is listed so that it can be fixed by hand. Scores added by a batch are kept: a revert never deletes
  anything.
- **Request log**: every write request, including dry runs and refusals, is recorded with its token, time and
  result, and kept 90 days. It shows afterwards what an agent tried.

A technical note: a changeset is keyed by the time in seconds, the score and the account. Two writes by the same
account on the same score in the same second would collide, so the API takes the next free second instead of
overwriting.

## Limits

Limits apply per token and can be changed in the site's configuration (`GB_API_LIMITS`). Going over them gives
429 with the time to try again. Dry runs cost a run of gregorio, so they count too, separately.

| Limit | `script` token | `agent` token |
| --- | --- | --- |
| Writes a minute | 60 | 20 |
| Changes a day | 10,000 | 300 |
| New scores a day | 500 | 50 |
| Dry runs a day | 50,000 | 2,000 |
| Operations a batch | 100 | 100 |

Scores are rendered through the existing render queue: a batch of 100 scores doesn't block the site, it only
makes the queue longer.

## Batch upload without the API

For people who don't write code, there are two ways to add many scores, with the same checks (gregorio,
duplicates, `book` header):

- the `/upload` page, for editors and administrators: `.gabc` files or a `.zip`, a common source, tags,
  comment and the AI that prepared them if any, a check first, then one batch;
- the command `deploy/import-gabc.php` (or `gregobase-maint import <site>` for maintainers), which needs no
  token. Its `--agent` option names the AI that prepared the files.

## Code

- `include/chant_write.php`: the single way to write a score (`gb_chant_save`), used by the edit form, the import
  and the API, so every change gets the same history. A dry run is a write in a transaction that is rolled back.
- `include/gabc_import.php`: reads `.gabc` files (headers, `book`), checks with gregorio, finds duplicates.
  It is shared by the import command, `/upload` and the API.
- `include/gabc_music.php`: counts the music of a score (principle 4).
- `include/api_write.php`: tokens, scopes, safeguards, proposals, batches, revert. `api/write.php` holds the
  endpoints.
- Schemas `deploy/schema/006-api-write.sql` (tokens, batches, log, proposals, changeset columns) and
  `007-api-access.sql` (access for contributors) and `011-prepared-with.sql` (AI named for an upload).
- Tests: `tests/api_write_check.py`, `tests/upload_check.py` and `tests/roles_check.py` run in CI against a
  site with a stand-in for gregorio (`tests/bin/gregorio`).
