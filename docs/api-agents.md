# Writing to GregoBase with a script or an AI agent

GregoBase is made by its contributors, and every change is read by people who know the chants.
The write API (`api/openapi.yaml`) lets a contributor send many changes at once, or let an AI agent
work for them. These rules keep the database safe and the history readable.
Why the API works this way: `docs/api-write-design.md`.

## Who answers for what

- A token belongs to a contributor's account, made on the account page. The contributor answers for
  everything written with it: the history shows their name, and for an AI agent the agent's name too
  ("Olivier Berten via Claude Opus 5.5 (API)").
- Only editors, admins and the accounts an admin gave access to (on /admin/accounts, or `php deploy/api-access.php --login NAME on`)
  can make tokens. When that access is taken away, the tokens of the account stop working.
- Make a token of kind **agent** for an AI, of kind **script** for a program you wrote and checked.
- Each site chooses what AI agents may do (`agent_mode` in `GET /api/me`):
  `humans` (they read only), `proposals` (their changes wait for another contributor to accept them, on /proposals),
  `direct` (they write, with all the checks below).

## How to write

1. Read the chant: `GET /api/chants/{id}`. Keep its `revision`.
2. Try the change: `PATCH /api/chants/{id}?dry_run=1` with `revision`, a `comment` and the `fields` to change.
   The answer gives every change, old and new, and what gregorio says.
3. Send it for real (without `dry_run`). If the chant has changed in between, the answer is 409: read it again.
4. For many changes, use `POST /api/batch`: it is a dry run unless `"apply": true`. A batch can be reviewed on
   `/batch/{id}` and reverted at once (`POST /api/batches/{id}/revert`).

## What an AI agent must never do

- **Never remove music.** No note, clef, bar, dot, episema, quilisma, liquescence, accidental or attribute may
  disappear. The API refuses it (422 `music_removed`). A lone `(.)` may be a full stop of the text, a
  mistyped bar `(,)` or a lost note: only a person who looks at the source can tell.
  Report it instead: `POST /api/chants/{id}/pleasefix` with what looks wrong and why.
  This holds for every token, scripts included: a sign that must go is removed on the site, one score at a time.
- Never "clean up" many chants with one rule without a dry run, and without reading the results.
- Never change a chant to match another edition: versions differ on purpose (`version`, sources).
- Never write a comment that hides what was done. Say what changed and why, e.g.
  "Clef c3 instead of c4, as in the Liber usualis p. 123".

## GABC that gregorio 6 refuses

Changes that bring new gregorio errors are refused (422 `gregorio_errors`). Known traps:

- `<alt>` can't contain styles: `<alt><b>a</b></alt>` is a syntax error.
- `<c>[</c>` opens a translation: write `<c><v>[</v></c>`.
- `<v>$\star$</v>` stops the reading of the score: use `*`.
- `[nm1]` needs its `def-m1` header.
- A hymn's stanzas go in `gabc_verses`, not after the final bar.

## Limits

Per token: writes a minute, changes and new scores a day, dry runs a day (`quota` in `GET /api/me`).
Over them, the answer is 429 with `Retry-After`. Ask an admin for more for a large import.
