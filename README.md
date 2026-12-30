# Gregobase

### Prerequisites
* PHP 8.3 or later with the `pdo_mysql` and `mbstring` extensions, and `exec()` allowed
* MariaDB or MySQL
* A `sendmail` command (e.g. `msmtp-mta` relaying to an SMTP service) for the registration and password e-mails
* Score rendering (`include/render.php`):
  * [gregorio](https://gregorio-project.github.io/) and GregorioTeX, both of the same version
  * [LuaLaTeX](https://www.tug.org/texlive/) with the packages `geometry`, `fullpage`, `multicol`, `paracol`,
    `Tabbing`, `longtable`, `zref`, `babel` (Latin) and `fontspec`, and the Libertinus Serif font
  * The Noto Serif CJK fonts, for the Chinese, Japanese and Korean chants (`fonts-noto-cjk`)
  * [PDFCrop](https://ctan.org/pkg/pdfcrop)
  * [MuPDF](https://mupdf.com/) (`mutool`), for the PNG and SVG files
  * [Ghostscript](https://www.ghostscript.com/), for the EPS files and for PDFCrop

On Ubuntu 26.04 these come with:

    sudo apt install php8.5-mysql php8.5-mbstring \
        texlive-luatex texlive-latex-extra texlive-music texlive-lang-european \
        texlive-fonts-extra texlive-extra-utils fonts-lmodern fonts-noto-cjk mupdf-tools ghostscript

### Install
On Ubuntu, `deploy/install.sh` does all of this (and the nightly backups): see [deploy/README.md](deploy/README.md).
By hand:

* Copy all GregoBase files into the directory served by the web server
* Make sure directories `scores`, `scores/pdf`, `scores/png`, `scores/svg` and `scores/eps` are writeable by the server
* Make sure the user running PHP can write the LuaTeX font cache
  (`kpsewhich -var-value TEXMFVAR`, run as that user, gives its location).
  Otherwise LuaLaTeX can't load any font and the scores are rendered as empty staves.
* Copy `include/config.sample.php` to `include/config.php` and set your database connection data in it
* Import `gregobase_structure.sql` into your db, then create the other tables with `php deploy/migrate.php`
* Create an administrator with `php deploy/adduser.php --login admin --email you@example.org --role admin`
  (it prints the password)
* Roles (contributor, editor, administrator) are defined in `pages/roles.md` and `GB_ROLES`/`GB_RIGHTS` (include/auth.php); administrators give them on `/admin/accounts`

If you want to have a local copy of https://gregobase.net

* Import its public dump, written every night, instead of `gregobase_structure.sql`:
  `curl -fsSL https://gregobase.net/downloads/gregobase.sql.gz | gunzip | mariadb <database>`
  (no accounts nor history of the changes in it), then run `php deploy/migrate.php`

### Open data
* `deploy/export.php`, run every night, writes to `downloads/` the public dump (SQL and JSON) and ZIP archives of the
  GABC files by source and by usage, listed on `/downloads` (see [deploy/README.md](deploy/README.md)).
* `api/` is a read-only JSON API (chants, sources, tags, usages, changes since a date), described in
  [api/openapi.yaml](api/openapi.yaml).
* The GABC files (`/chant/<id>/gabc`, the API and the archives) are made by `include/gabc.php`: their headers come from the
  chant's metadata (usage and mode annotations as on the rendered score, `mode-differentia`, `book`, `nabc-lines`...).
  `$GB_GABC_OPTIONS` there is the place for the options of the download.
* The style of the first word (Solesmes style, one letter, capitals, small capitals) is a field of the chant, applied by
  `include/first_word.php`: in TeX for the rendering, in the text for the GABC files.
  `deploy/first-word-style.php` fills it once, from the scores that have the style typed in their GABC.

### Updating
`include/config.php` isn't versioned, so an installation made with `git clone` is updated with `git pull`,
followed by `php deploy/migrate.php` (new tables). `deploy/update.sh` does both.
Installations made before `include/config.php` existed: move the four `define` of the database connection
(and `GB_TEX_*`, if any) from `include/db.php` to `include/config.php` before updating.

### Accounts
Accounts are in the table `gregobase_users` (`include/auth.php`). Until December 2026 GregoBase used WordPress
for them: `deploy/migrate.php --wp-db <WordPress database>` copies once the accounts that contributed, with their ID
and their password hash (checked in the WordPress format, then rehashed at the first login). The text pages are Markdown files in `pages/`.

New accounts are confirmed by e-mail; the forms are protected by a hidden field, a minimum delay, a small proof of
work computed by the browser (`antibot.js`) and rate limits.

### Database access
`include/database.php` gives the functions used for every query: `db_all()`, `db_row()`, `db_value()`, `db_exec()`...
They use PDO with prepared statements, so values are always passed as parameters, never put into the SQL:

    $c = db_row('SELECT * FROM '.db('chants').' WHERE id = ?', [$id]);

The tables are in utf8mb4 (`deploy/schema/002-utf8mb4.php` converts the older ones). Changes of the schema are files
`deploy/schema/NNN-name.sql` (or `.php`), applied once by `deploy/migrate.php`.

### Addresses and pages
`index.php` is the single entry point: `.htaccess` (mod_rewrite, `AllowOverride All` in the vhost written by
`deploy/install.sh`) sends it every address that isn't a file, and it runs the page's script in `app/`
(closed to the web). The addresses are listed in `include/router.php`:

    /                      news            /chant/132             a chant
    /scores                lists           /chant/132/edit        its edit form (/chant/new: a new chant)
    /search                advanced search
    /incipit/A, /usage/an, /tag/5, /source/3                      /chant/132/gabc, .../pdf, svg, eps, png
    /updates, /feed, /downloads, /pleasefix                       /chant/132/history/<time>/<user>
    /data-quality, /data-quality/<check> (/gregorio-errors: moved to /data-quality/gregorio)
    /about, /participate, /gabc, /privacy, /login, /register, /lost-password, /account

`/updates` and `/feed` leave out the technical updates, made on many scores at once by a script
(`gregobase_changesets.technical`), unless `technical=1` is given; the history of each score, where
they start with "(technical)", and `/api/changes` have them.

Links are written with `u()`: `u('chant/'.$id)` gives the path from the root of the site (also when it is installed in
a subdirectory). The former addresses (`chant.php?id=132`, `page.php?p=about`, `wp-login.php`...) are redirected (301).
The API stays in `api/`. Development server: `php -S localhost:8000 index.php`.

Every page has the same layout: `include/header.php` prepares the menu and the notices and writes
`templates/layout/header.php`; `include/footer.php` writes `templates/layout/footer.php`.
The main pages (`app/chant.php`, `app/chant_edit.php`, `app/scores.php`) only read the database and prepare variables;
their HTML is in `templates/`, plain PHP files where every value is escaped with `h()`:

    template('chant', array('c' => $c, ...));   // writes templates/chant.php

The site needs nothing from other servers: the Libre Baskerville font is in `fonts/` (SIL Open Font License),
and `gregobase.js` (dialogs, rows of the edit form, text areas that grow) uses no library.
`style.css` lays the pages out in one column on small screens (phones), and in the former fixed layout from 1024 px.

### Upgrading an existing database
The version of gregorio that made the images of each score is stored in `gregobase_renderings.gregorio_version`,
with the state and the messages of its last rendering (`deploy/schema/003-renderings.php` moves it there from
the former column `gregobase_chants.gregorio_version`; no row: rendered before the version was recorded).

The chant page shows this version under the score and, to logged-in users, offers to render it again when it differs
from the current version: the one used by the latest rendering, stored in `scores/gregorio_version`
(see `include/gregorio.php`).

### Read-only mode
Create a file named `READONLY` next to `index.php` to switch GregoBase to read-only, and delete it to switch back.
See `include/readonly.php`.

### Queue of the scores to render
Saving a score puts it in a queue (`gregobase_renderings`, `include/render_queue.php`). The worker
`deploy/render-worker.php`, a systemd service run as the site's user (`gregobase-render@<site>`, set up by
`install.sh` and `update.sh`), renders the queued scores one at a time in the background, without keeping a database
connection open while TeX runs. The chant page shows the state: waiting, rendering (the page reloads by itself),
gregorio errors (the score may not be rendered as intended), or failure. Logged-in users see the messages of gregorio and
LuaLaTeX. A rendering that fails keeps the previous images.

Without the worker (development, `php -S`), `/chant/<id>/image` (`app/chant_img.php`) renders the score itself during the request, as before;
`php deploy/render-worker.php --once` renders what is queued. No score is ever re-rendered automatically
(a newer gregorio may render some older scores less well).

### Security of score rendering
Scores may contain TeX (TeX elements, hymn verses, `<v>` in GABC), so any contributor can run TeX code,
including Lua code through `\directlua`, on the server. The rendering (`include/render.php`) therefore:
* renders each score in its own directory under the system temporary directory (or `GB_TEX_TMPDIR`), removed afterwards;
* runs the TeX tools without shell escape, with kpathsea in paranoid mode for writing (`openout_any=p`)
  and in restricted mode for reading (`openin_any=r`: the paranoid mode stops luaotfload from loading its data files);
* loads `include/tex_sandbox.lua` before any score content, which forbids running commands, loading native code
  and reading or writing files of the site (`include/config.php`...);
* stops every command after `GB_RENDER_TIMEOUT` seconds (120 by default), e.g. a TeX loop.

This is a defence in depth, not a perfect sandbox. In particular TeX's `\input` can still read files of the site by their
absolute path: on a server with [bubblewrap](https://github.com/containers/bubblewrap)
(`sudo apt install bubblewrap`), also hide the site from the rendering by adding to `include/config.php`
(`dirname(__DIR__, 2)` is the directory above the web root, which has the sessions and `.msmtprc`, see `deploy/README.md`; adapt the path of the LuaTeX font cache, given by `kpsewhich -var-value TEXMFVAR` run as the PHP user):

    define('GB_TEX_WRAPPER', 'bwrap --ro-bind / / --dev /dev --proc /proc'
        .' --tmpfs '.escapeshellarg(dirname(__DIR__, 2))
        .' --ro-bind '.escapeshellarg(__DIR__.'/tex_sandbox.lua').' '.escapeshellarg(__DIR__.'/tex_sandbox.lua')
        .' --bind "$PWD" "$PWD" --bind /var/www/.texlive2025 /var/www/.texlive2025'
        .' --unshare-all --die-with-parent --new-session');

### Troubleshooting score rendering
The chant page shows the messages of the last rendering to logged-in users. The server's logs have more: the failing
command with its exit code and output, or the errors of the LuaLaTeX log; in the journal of the worker, or in PHP's
error log (with PHP-FPM, usually the site's Apache error log) for a rendering made by `app/chant_img.php`.

    sudo journalctl -u gregobase-render@gregobase -n 100
    sudo grep -A15 "GregoBase rendering" /var/log/apache2/gregobase-error.log | tail -40

On Ubuntu 26.04, AppArmor confines Ghostscript (used by PDFCrop and for the EPS files) and doesn't let it write
outside the usual directories: if the PHP user's `TMPDIR` or the site is elsewhere (here `/srv/www/gregobase`), allow them
in the local part of its profile, then reload it:

    echo 'owner /srv/www/gregobase/{tmp,public/scores}/** rw,' | sudo tee /etc/apparmor.d/local/gs
    sudo apparmor_parser -r /etc/apparmor.d/gs

`sudo journalctl -k | grep DENIED` shows what AppArmor refuses.

### Tests
The tests (PHPUnit, in `tests/`) and the static analysis (PHPStan, `phpstan.neon`) need [Composer](https://getcomposer.org/),
for development only: run them on your own computer or let GitHub Actions run them on each pull request, never
`composer install` on a server (`vendor/` would be served by the web server).

    composer install
    vendor/bin/phpunit
    vendor/bin/phpstan analyse

### License
The code of GregoBase is under the [MIT license](LICENSE). The scores are in the public domain (CC0),
except those marked as copyrighted.

### Duplicates and soft-deleted scores
A score is never deleted from the database: it is marked, in `gregobase_chants.duplicateof`, by the editors and
administrators on `/chant/<id>/editorial` (right `editorial`), with a reason kept in its history, and can be unmarked
the same way.

| `duplicateof` | Meaning | Lists of scores | Page of the score |
|---|---|---|---|
| `NULL` | a score | listed | shown |
| `N` > 0 | duplicate of score `N` | left out | redirects (301) to score `N` |
| `-1` | soft-deleted (e.g. an empty or test score) | left out | redirects (301) to `/scores` |

* The lists are those of `/scores`, of the incipits, usages, tags, languages and GABC features, and of the API;
  the page of a source still lists all its chants, duplicates included (their links redirect).
* The form only takes an empty field, `-1`, or the number (or address) of an existing score; never the score
  itself, nor a score whose duplicates lead back to it (a loop) or to a soft-deleted score. A duplicate of a
  duplicate is stored as a duplicate of the end of the chain, so that a page redirects at once.
* When a score becomes a duplicate of `N`, the scores that led to it become duplicates of `N` too. Each of
  them gets its own entry in its history (with the reason given for the first one), and the form lists them
  (`include/duplicates.php`). When a score is soft-deleted, the scores that led to it keep pointing to it: their
  pages lead to `/scores` too, and to it again if it is restored.
* Older data may still hold chains: the page of a score follows them to their end (a loop is shown as it is;
  a chain that ends on a soft-deleted score leads to `/scores`).
* Other values (`0`, other negative numbers) aren't valid; some queries read `0` as `NULL`.
* Open data: `/api/chants/<id>` (and its `/gabc`) of a duplicate redirects (301) to the chant at the end of
  the chain, as on the site; that of a soft-deleted chant answers 410 Gone. The lists leave out both kinds
  unless `duplicates=1`, and `/api/changes` keeps their history. In the API and the JSON file, `duplicate_of`
  is `N` for a duplicate, `-1` for a soft-deleted chant, `null` for a score. The GABC archives of the nightly
  export leave them all out; the SQL dump and the JSON file keep every row, so that a copy of the site
  redirects in the same way.

### Data quality
`/data-quality` lists the rules the scores should follow, with the number of scores that don't follow each one;
`/data-quality/<check>` lists them. The rules are defined in `include/quality.php` (`gb_quality_checks()`), by name:
adding, changing or removing one needs no migration. A rule has a check, either:

* a function of the row of the chant, run when a score is saved (`gb_chant_save()`, whatever saves it): a score that
  fails is saved all the same, and the form says which rules it doesn't follow (as does the page of the score, for
  logged-in users). Its results are kept in `gregobase_quality`, one row per check failed;
* or the failing scores read from where their state is kept: the problems reported (`gregobase_pleasefix`, listed
  in full on `/pleasefix`) and the gregorio errors (`gregobase_renderings`, written by every rendering; their page,
  formerly `/gregorio-errors`, is `/data-quality/gregorio`, with the messages of gregorio).

Editors can mark the failure of a rule checked by a function as acceptable (a link by the score on the page of the
rule, and by the rule on the page of the score): the score is then no longer listed nor counted, but shown apart,
until it is changed, which lists it again for all its rules (`gregobase_quality.waived`). The rules whose state is
kept elsewhere can't be marked so.

Editors can refresh one check, or all of them, on the whole base (a button of the page). The data quality worker
(`deploy/quality-worker.php`, service `gregobase-quality@<site>`, with the lowest priority) does it in the background,
100 scores at a time; it can be stopped and started again, it goes on where it was. For the gregorio check, it runs
gregorio on the scores not checked yet with the installed version, as `deploy/check-gabc.php`. In the foreground, or
without the service (development): `php deploy/quality.php [--check NAME]`, or `php deploy/quality-worker.php --once`.
When the rule of a check changes, increase its `version`: the page says that its results are from a former rule
until the next refresh. Each new check is a function and an entry of `gb_quality_checks()`, with its unit tests in
`tests/QualityTest.php`. `'disabled' => true` sets a rule aside without removing its code: it is left out everywhere.

The tables are made by `deploy/schema/011-quality.sql`: `gregobase_quality` (the checks each score fails, one row
per check and score, with what was found and whether it was marked as acceptable), `gregobase_quality_checks` (last refresh of each check on the whole
base, and the version of its rule then) and `gregobase_quality_runs` (the refreshes asked, and their progress).
They hold results only, computed again by a refresh: they aren't in the public dump nor the open data exports, and
a reset of a test instance asks for a refresh of all the checks.

### Advanced search
`/search` (`include/search.php`) searches the fields of `gregobase_chants`, the sources and the tags
(`gb_search_fields()`), with criteria combined with AND, OR and parentheses, AND going before OR. A part of the text is enough, without regard to case, accents, I/J, U/V and
æ/ae; the GABC is searched as it is written. The duplicates and soft-deleted scores are left out, unless there is a
criterion on them. The scores under copyright are found by their content too, which isn't shown.

The lyrics and the melody are taken from the GABC and kept in `gregobase_chant_search`
(`deploy/schema/012-search.sql`). The melody is a sequence of intervals in semitones, one character each, computed with
the clef and the flats: `(c4) h j j i j` and `(f3) f h h g h` give the same one. A flat, sharp or natural holds up to the
next word or bar, or another sign on the same note.

The row of a score is written when it is saved. The data quality worker writes those that are missing (after the
migration, a reset or the import of a dump) or made with former rules: when the rules change, increase
`GB_SEARCH_VERSION`. After a change of the GABC made in SQL, delete the rows of these scores: the worker makes them
again. Without the service (development): `php deploy/quality-worker.php --once`.

### Sources
The editors and administrators (right `sources` in `GB_RIGHTS`) add, edit and delete the sources at
`/source/new` and `/source/<id>/edit`, linked from `/scores` and from each source page
(`include/sources_edit.php`). A source with chants can't be deleted. Administrators give the editor role on
`/admin/accounts`.

The page labels of a source are listed in the order of its page images (`sources/<id>/<n>.png`, n from 0),
one per line, `(blank)` for a page without label; the chants refer to a page by its label.

#### Page images from a PDF
`/source/<id>/import` (linked from the source) makes the page images and their labels from a PDF
(`include/source_pdf.php`). The PDF can also be sent with the form of the source, new or not ("Page images from
a PDF"): the source is saved first, then the PDF is uploaded to its import, whose page follows the splitting.

* the PDF is uploaded in chunks small enough for the limits of PHP (`upload_max_filesize`, `post_max_size`),
  into `GB_UPLOAD_DIR` (by default `gregobase-uploads` in `GB_TEX_TMPDIR`, out of the web root), at most
  `GB_PDF_MAX_MB` MB (1024 by default);
* the PDF worker (`deploy/pdf-worker.php`, a service apart from the rendering of the scores and with a lower
  priority) splits it with mutool, in the same sandbox as TeX (`GB_TEX_WRAPPER`), into PNG images 480 pixels wide,
  in grayscale or in color, as the existing ones;
* once every page is rendered, the images replace all the images of the source and its labels, or its images only
  (its labels are kept: e.g. a source whose labels are there but not its images), or are inserted before a given
  image (the following ones are renumbered). The new set of images is made in a directory of its own, which then
  takes the place of `sources/<id>/`, moved to `sources/deleted/<id>-<time>/`: an import that fails leaves the
  source as it was. A replacement is refused, before any page is rendered, if a chant of the source would lose its
  page (as in the form of the source); the import page lists the labels used by the chants.

The labels of the new pages come from a few rules given with the upload: for each change of numbering, the page
of the PDF where it starts and the label of that page (`1`, `1*`, `<1>`, `[1]`, `001`...); the number goes up by
one with each page until the next rule, a label without number is repeated, and the pages before the first rule
have no label. Roman numbers aren't generated: they are added by hand in the form of the source, as any
correction (lines added or removed in the list of labels).

The images stay 480 pixels wide: small enough that the scans of books still under copyright can't be used for
printing, and the size that shows a source and its transcription side by side.

Without the service (development), run the worker by hand: `php deploy/pdf-worker.php --once`.
`tests/source_pdf_check.py` checks the whole import against a running site (run in CI).
