# Installing, updating and backing up GregoBase

These scripts install GregoBase on a plain Ubuntu server (26.04, also tested on 24.04) the same way as
gregobase.net on ks4: one system user per site in `/srv/www/<site>`, `public/` as a git checkout,
its own PHP-FPM pool, Apache vhost, database, and score rendering in a bubblewrap sandbox.
They serve three cases: the public test instance, a reinstallation after a disaster, and a development copy.

| Script | Run as | What it does |
|---|---|---|
| `install.sh` | root | Packages, gregorio, user, git checkout, database, PHP-FPM, Apache, AppArmor, `include/config.php`, first accounts |
| `update.sh <site>` | root | `git fetch` + reset to the branch of the site (every 10 minutes on a test instance), then `migrate.php` |
| `backup.sh <site>` | root | Dumps the databases, then backs up the site and its settings with restic to every configured repository |
| `reset.sh <site>` (installed as `gregobase-reset`) | root | Test instance only: back to the public dump of gregobase.net, accounts kept (`--enable`: every night) |
| `restore.sh <site> <repo.env>` | root | Restores a backup into an installation made with `install.sh --data none` |
| `export.php` | site user | Nightly export of the open data to `public/downloads/` (`gregobase-export@<site>.timer`) |
| `render-worker.php` | site user | Renders the queued scores in the background (`gregobase-render@<site>.service`) |
| `pdf-worker.php` | site user | Splits the PDFs uploaded into page images of the sources (`gregobase-pdf@<site>.service`, low priority) |
| `quality-worker.php` | site user | Refreshes the data quality checks on the whole base asked on `/data-quality`, and fills the index of the search (`gregobase-quality@<site>.service`, lowest priority) |
| `quality.php` | site user | The same refresh, in the foreground |
| `add-maintainer.sh <login> --github <name>` | root | Gives a co-administrator SSH, `gregobase-maint` through sudo and MariaDB, without root (`--remove` takes it back) |
| `maint.sh` (installed as `gregobase-maint`) | maintainers | Update, rollback, read-only mode, backup, restore, reload, logs |

Two PHP scripts are used by them and can be run by hand: `migrate.php` (new tables, and the one-time import from
WordPress) and `adduser.php` (creates an account or gives it a new password).

The scripts can be run again: what is already in place (database, `include/config.php`, accounts, a vhost
changed by hand or by certbot) is kept. They only touch the site they are given, so they can run on a server
that hosts other sites. Packages that are already installed are not upgraded.

## What runs as root

The site's files belong to the site's user, which is also the user of PHP: if the site were compromised, the
attacker could change them. So root never runs code from the site's checkout, nor writes in its directories:

* the settings of each site are in `/etc/gregobase/sites/<site>.conf` (root's), parsed and never sourced.
  Until December 2026 they were in `/srv/www/<site>/.gregobase-install`; `update.sh` moves them, and removes the
  old file once the installed scripts (`gregobase-backup`, `gregobase-restore`...) no longer read it;
* `migrate.php`, `adduser.php` and the scripts installed in `/usr/local/sbin` come from root's own copy of the
  repository, `/var/lib/gregobase/src.git` (`REPO=` of the settings, GitHub by default), exported at the commit
  being deployed into `/var/lib/gregobase/run/<site>`;
* inside `/srv/www/<site>`, directories and files (`sessions`, `READONLY`, `accounts.txt`...) are made by the
  site's user.

`update.sh` installs the new versions of the scripts only when it updates a production site: the branch of a
test instance can be changed by the maintainers (`gregobase-maint branch`). The trust boundary is the write access
to the GitHub repository: whoever can push to a branch can have code run as root by the next update.

## Test instance (test.gregobase.net on ks4)

    git clone https://github.com/gregorio-project/gregobase.git /tmp/gregobase
    sudo /tmp/gregobase/deploy/install.sh --site gregobase-test --domain test.gregobase.net \
        --branch master --data public --test --tls

With `--test`:
* the data is the public dump of the site (`https://gregobase.net/downloads/gregobase.sql.gz`, written every
  night by `export.php`, without personal data; another one with `--dump-url`): no real account is ever copied there,
  and `restore.sh` refuses to run on a test instance;
* there are two accounts, `admin` and `tester` (passwords in `/srv/www/gregobase-test/accounts.txt`);
* every page shows a banner (`GB_SITE_NOTICE` in `include/config.php`) and search engines are asked not to index it;
* `gregobase-update@gregobase-test.timer` updates the code from the branch every 10 minutes.
  To try a pull request, change `BRANCH=` in `/etc/gregobase/sites/gregobase-test.conf`
  (or run `sudo gregobase-update gregobase-test` to update at once).

### Nightly reset of the data

Updates only change the code: the scores, accounts and tokens of a test instance stay as the testers left them.
To bring it back every night to the public dump of gregobase.net, add `--reset-daily` to `install.sh`, or on an
existing test instance:

    sudo gregobase-reset gregobase-testapi --enable     # every night at 04:00, after the export of gregobase.net
    sudo gregobase-reset gregobase-testapi --disable
    sudo gregobase-reset gregobase-testapi              # once, now (maintainers: gregobase-maint reset <site> --yes)

The scores, sources and tags are replaced by the dump; the history, "Please fix" requests, proofreading,
API proposals and batches are emptied. The accounts (passwords, roles, write API access), their API tokens and
their sessions are kept, and so are `include/config.php`, the branch and the page images of the sources (`sources/`).
The imports of PDFs are emptied; the rendering, PDF and data quality workers are stopped while the tables are replaced, and a refresh of the data quality checks is asked. Only the images of the chants that are
the same, with the same id, in the dump are kept: all the others (changed, created or deleted on the test instance,
e.g. by a batch upload, whose ids the dump may give to other chants) are deleted and rendered again when shown. The dump is imported and migrated in a separate
database (`<db>_reset`) that replaces the site's tables only at the end: if the download or a migration fails,
the site is left as it was. Production (no `TEST=1` in its settings) is refused. Reset and update take the same lock
(`/run/lock/gregobase-<site>.lock`), so they never run at the same time.

Scores are rendered when they are first displayed.

## E-mails

Registration, password reset and change of e-mail address send e-mails with PHP's `mail()`, that is the server's
`sendmail` command, from the address `GB_MAIL_FROM` of `include/config.php`. Without them nobody can register or
reset a password (logging in still works): the pages then say that e-mails can't be sent, and `gregobase-update`
warns about a missing `GB_MAIL_FROM` or `.msmtprc`. The simplest setup is `msmtp-mta`, which relays to an SMTP service
(a transactional e-mail service, or a mailbox dedicated to the site, never a personal one):

    sudo apt install msmtp-mta
    # /srv/www/<site>/.msmtprc, owned by the site's user, chmod 600 (msmtp reads it from $HOME)
    defaults
    auth on
    tls on
    tls_trust_file /etc/ssl/certs/ca-certificates.crt
    syslog LOG_MAIL
    account default
    host smtp.example.net
    port 587
    from noreply@gregobase.net
    user ...
    password ...

With Gmail (a Gmail account dedicated to the site): `host smtp.gmail.com`, `port 587`, `user` and `from` = the
address, `password` = an app password (https://myaccount.google.com/apppasswords, needs 2-Step Verification).
With another domain, the sender's domain needs SPF and DKIM records for the provider, or the messages end up in spam.

Ubuntu confines msmtp with AppArmor, whose profile only lets it read `~/.msmtprc` under `/home`: `install.sh` allows
the site's file (`owner /srv/www/<site>/.msmtprc r,` in `/etc/apparmor.d/local/msmtp`; reload with
`sudo apparmor_parser -r /etc/apparmor.d/msmtp`). Otherwise sendmail says "no configuration file available" and
`sudo journalctl -k | grep DENIED` shows the refusal.
Test with `echo test | sudo -u gregobase -H sendmail -f noreply@gregobase.net you@example.org`
(errors: `sudo journalctl -t msmtp`).

## Leaving WordPress (December 2026)

Until phase 1 of the modernisation, accounts, the menu pages and a blog were in WordPress. The first `update.sh` to a
version without it, on a site that still has WordPress:

1. moves the WordPress files to `/srv/www/<site>/wordpress-retired`, `wp-content` and `wp-config.php` included
   (the only file of `wp-content/uploads` still in use, the Summary of GABC, is now in `docs/`);
2. updates the code, creates the new tables, and copies from the WordPress database (`DB_WP=` in `/etc/gregobase/sites/<site>.conf`)
   the accounts that contributed (history, proofreading, "Please fix") and the administrators, with their ID and
   password hash: everybody logs in again once, with the same password. On a test instance all accounts are copied.

The blog posts and comments are not kept (they stay in the WordPress database while it exists). Old addresses
(`?page_id=`, `wp-login.php`, feeds) are redirected; blog posts (`?p=`) lead to the home page.

The WordPress database is not modified. Keep it (and the nightly dumps of it) three months, in case something has to
be taken back. To go back meanwhile: move the files of `wordpress-retired` back into `public/` and deploy the previous
commit (`git reset --hard <commit>`); only accounts created and passwords changed since would be lost.
After that, `DROP DATABASE` it, remove `DB_WP=` from `/etc/gregobase/sites/<site>.conf` and delete `wordpress-retired`.

The sessions of the site are in `/srv/www/<site>/sessions` (created by `install.sh` and `update.sh`): the shared PHP
directory is emptied every 24 minutes by Ubuntu, which would log everyone out.

## Nightly backups

    sudo deploy/install.sh --site gregobase ... --backup        # or on an existing installation, see below

`--backup` installs `gregobase-backup@<site>.timer` (every night around 03:30) and creates a restic password in
`/etc/gregobase-backup/password`. **Keep a copy of that password outside the server** (password manager of two
administrators): without it the backups can't be read.

Each destination is a file `/etc/gregobase-backup/repos/<name>.env`; there can be several, each gets every backup:

    # /etc/gregobase-backup/repos/marteo.env
    RESTIC_REPOSITORY=sftp:gregobase-backup@marteo.fr:/srv/backup/gregobase
    RESTIC_PASSWORD_FILE=/etc/gregobase-backup/password

    # /etc/gregobase-backup/repos/s3.env (any S3-compatible storage in another data centre)
    RESTIC_REPOSITORY=s3:https://s3.example.net/gregobase-backup
    RESTIC_PASSWORD_FILE=/etc/gregobase-backup/password
    AWS_ACCESS_KEY_ID=...
    AWS_SECRET_ACCESS_KEY=...
    # optional, extra restic options: fewer parallel uploads if the provider answers
    # "too many requests" (Backblaze B2 throttles new accounts)
    RESTIC_OPTIONS="-o s3.connections=2"

For SFTP, root's SSH key (`sudo ssh-keygen -t ed25519`) must be accepted by the backup server, ideally for an account
that can only use SFTP. Then:

    sudo gregobase-backup gregobase init        # creates the repositories
    sudo systemctl start gregobase-backup@gregobase   # first backup (12 GB of scores: may take a while)
    sudo gregobase-backup gregobase snapshots
    sudo gregobase-backup gregobase check       # reads 5% of the data: run it now and then

A backup contains the SQL dumps of the database (and of the former WordPress database while it exists, in
`/var/backups/gregobase/<site>`), the whole site directory (code, `include/config.php`, rendered
scores) and the Apache, PHP and AppArmor settings.
Kept: 14 daily, 8 weekly and 12 monthly snapshots. A failed backup leaves the unit failed:
`systemctl status gregobase-backup@gregobase`, `journalctl -u gregobase-backup@gregobase`.

On a server installed before these scripts (the production site on ks4), once the code is up to date:

    sudo /srv/www/gregobase/public/deploy/install.sh --backup-only --site gregobase \
        --domain gregobase.net --db grego --db-wp grego_wp

## Domain, redirections and certificate

The site answers at `https://<domain>/` (`--domain`, and the names given with `--alias`). The names given with
`--redirect-from` send a permanent redirection (301) to the same path and query string there, so that the old
links keep working: `http://gregobase.selapa.net/chant.php?id=132` goes to `https://gregobase.net/chant.php?id=132`,
which the site redirects in turn to `https://gregobase.net/chant/132`.

`install.sh` writes two Apache sites: `/etc/apache2/sites-available/<site>.conf` (the site, and plain HTTP
redirected to HTTPS) and `<site>-redirect.conf` (the redirected names). With `--tls`, it gets one Let's Encrypt
certificate for all these names, named after the site (`/etc/letsencrypt/live/<site>`), with `certbot certonly
--webroot` (`/var/www/letsencrypt`): certbot never changes the Apache files, and its timer renews the certificate
and reloads Apache. Before asking for it, the script checks that every name points to this server only (A and AAAA
records). The names are remembered in `/etc/gregobase/sites/<site>.conf` (`ALIASES=`, `REDIRECT_FROM=`).

To change the domain of an existing installation, or its redirections, without touching anything else:

    sudo /srv/www/gregobase/public/deploy/install.sh --web-only --tls --site gregobase --domain gregobase.net \
        --redirect-from gregobase.org --redirect-from www.gregobase.org --redirect-from www.gregobase.net

The former domain (in the settings) is added to the redirected names by itself. The script stops if another enabled
Apache site answers to one of the names, and puts the former files back if Apache refuses the new ones (copies of
the replaced files in `/etc/gregobase/apache-backup`). The HTTPS site that an earlier `certbot --apache` wrote
(`<site>-le-ssl.conf`) is replaced; its certificate can then be deleted (`sudo certbot delete --cert-name <name>`).
`GB_BASE_URL` (in `include/config.php`), if it is set, must name the new domain: the script warns if it still names
the former one.

## Open data (nightly export)

`install.sh` installs `gregobase-export@<site>.timer`, which runs `deploy/export.php` every night around 02:30 as the
site's user, and a first export right away. On an existing installation, `update.sh` sets it up (with
`install.sh --export-only`, which also installs PHP's zip extension if it's missing), or by hand:

    sudo /srv/www/gregobase/public/deploy/install.sh --export-only --site gregobase --domain gregobase.net

The files go to `public/downloads/` (not versioned, not in the backups), listed on `downloads.php` ("Open data"):

* `gregobase.sql.gz`: dump of the scores, sources and tags; the other tables (history, "Please fix", proofreading)
  only with their structure, no account; the GABC of the chants under copyright is left out;
* `gregobase.json.gz`: the same data, with the records of the API (`api/`, described in `api/openapi.yaml`);
* `gabc/`: ZIP archives of the GABC files, all of them by source and by usage, and one per source and per usage;
* `index.json`: the list of the files with their size and SHA-256.

The new files are written in `downloads.new/` and put in place together at the end. The export takes about
20 seconds. To run it at once: `sudo systemctl start gregobase-export@gregobase`
(log: `journalctl -u gregobase-export@gregobase`).

The API (`api/index.php`) needs `AllowOverride All` (set by `install.sh`) and `mod_rewrite` for its short addresses
(`/api/chants/12`, from `api/.htaccess`); without them, `/api/index.php/chants/12` works too.

## Rendering worker

`install.sh` installs `gregobase-render@<site>.service`, which runs `deploy/render-worker.php` as the site's user,
with the same `HOME` and `TMPDIR` as PHP-FPM (LuaTeX font cache, AppArmor rule of Ghostscript). On an existing
installation, `update.sh` sets it up (with `install.sh --render-only`) and restarts it after each update, so that
it runs the new code. While the site is read-only (`READONLY`), the worker waits.

    sudo systemctl status gregobase-render@gregobase
    sudo journalctl -u gregobase-render@gregobase -n 50

If the worker is stopped, nothing is lost: after 90 seconds without it, `chant_img.php` renders the scores itself
again, as before the queue; the queued ones are rendered when the worker is back.

## PDF worker

`install.sh` installs `gregobase-pdf@<site>.service`, which runs `deploy/pdf-worker.php` as the site's user: it
splits the PDFs uploaded at `/source/<id>/import` into the page images of the sources (see "Sources" in the
README). It is apart from the rendering worker and has a lower priority (`Nice=15`, `IOSchedulingClass=idle`):
a PDF of a thousand pages never delays the scores. On an existing installation, `update.sh` sets it up (with
`install.sh --pdf-only`) and restarts it after each update. The uploads go to the site's `tmp/` (`GB_TEX_TMPDIR`),
shared by PHP-FPM and the worker. While the site is read-only, the worker waits.

    sudo systemctl status gregobase-pdf@gregobase
    sudo journalctl -u gregobase-pdf@gregobase -n 50

If it is stopped, the imports wait in the queue (the import page says so) and are split when it is back; an
interrupted import starts again from the beginning, the source being changed only once every page is rendered.

The former page images of a source (replaced, or renumbered by an insertion, or of a deleted source) are kept in
`sources/deleted/<id>-<time>/`, from where an administrator can bring them back; this directory isn't emptied
automatically. `sources/` isn't in the dump, and `gregobase-reset` doesn't touch it: on a test instance, the
images made by imports stay after a reset, while the labels go back to those of the dump.

## Data quality worker

`install.sh` installs `gregobase-quality@<site>.service`, which runs `deploy/quality-worker.php` as the site's user:
it refreshes the data quality checks on the whole base when an editor asks for it on `/data-quality` (see "Data
quality" in the README), 100 scores at a time, with the lowest priority (`Nice=19`, idle CPU and I/O). On an
existing installation, `update.sh` sets it up (with `install.sh --quality-only`) and restarts it after each update;
the migration `011-quality` (its tables) is applied by `migrate.php` as any other. While the site is read-only, the
worker waits; if it is stopped, the refresh waits (the page says so) and goes on where it was when it is back.

It also writes the lyrics and melodies missing from `gregobase_chant_search` (see "Advanced search" in the README),
before any refresh: for the whole base after the migration `012-search` and after each reset, a minute or so
during which the search by lyrics and melody finds only part of the scores.

    sudo systemctl status gregobase-quality@gregobase
    sudo journalctl -u gregobase-quality@gregobase -n 50

### Checking the scores with gregorio

Every rendering records what gregorio reports about the score (`gregobase_renderings.check_*`), and
`/data-quality/gregorio` lists the scores with errors. For the scores rendered before (with gregorio 5.2.1),
`deploy/check-gabc.php` runs gregorio alone on each score, **without TeX and without touching its images**
(about 20 minutes for the whole base; it can be stopped and started again, it goes on where it was):

    sudo -u gregobase env HOME=/srv/www/gregobase TMPDIR=/srv/www/gregobase/tmp \
      php /srv/www/gregobase/public/deploy/check-gabc.php

Run it again after an upgrade of gregorio: it only checks the scores not checked yet with the installed version
(`--all` for all of them, `--id N` for one). An editor gets the same without a shell by refreshing the check
"gregorio errors" on `/data-quality`: the data quality worker then does it in the background.
The chant page then warns that the score must be fixed before it is rendered again.

## Reinstalling after a disaster

    sudo deploy/install.sh --site gregobase --domain gregobase.net --redirect-from gregobase.selapa.net \
        --redirect-from gregobase.org --redirect-from www.gregobase.org --redirect-from www.gregobase.net \
        --data none --backup --tls
    # copy the restic password and /etc/gregobase-backup/repos/*.env back to the new server
    sudo gregobase-restore gregobase /etc/gregobase-backup/repos/marteo.env

`restore.sh` imports the database under the name of the new installation (and the WordPress one if the new
installation has `--db-wp`), copies back the rendered scores and the other unversioned files, keeps the new
`include/config.php` (its database password), and resets the code to the branch. Everyone logs in again afterwards.
To restore the latest backup of another site name, give it last:
`sudo gregobase-restore gregobase-new <repo.env> latest gregobase`.

A restore should be tried now and then, on a scratch server or a second site name, never on the test instance.

## Other administrators

`add-maintainer.sh` lets other people maintain the server without root and without the backup secrets:
see [MAINTENANCE.md](MAINTENANCE.md) (French: [MAINTENANCE.fr.md](MAINTENANCE.fr.md)) for what they get and how
they update the site.

## Development copy

    sudo deploy/install.sh --site gregobase-dev --domain gregobase.localhost --data public --test --skip-tex

`--skip-tex` leaves out TeX Live and gregorio (several gigabytes): everything works but the rendering of scores.
