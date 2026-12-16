# Maintenance of GregoBase by other administrators

(Version française : [MAINTENANCE.fr.md](MAINTENANCE.fr.md).)

This document explains how to give a co-administrator the access needed to maintain GregoBase (update,
rollback, backup, restore, diagnosis) without root, and then how to use it. It applies to every GregoBase site
installed on the server: production (`gregobase`) and the test instance (`gregobase-test`).

## What a maintainer gets, and what they don't

| Given | Details |
|---|---|
| An SSH account | key only, no password |
| The command `gregobase-maint` | through `sudo`, and no other root command (see below) |
| The group `adm` | reading the logs: `journalctl`, `/var/log/apache2`, `/var/log/php*-fpm.log` |
| A MariaDB account | all rights on the database of each site (`grego`, `gregobase_test`), read only on the former WordPress database (`grego_wp`); or read only everywhere with `--db-read-only` |

They do **not** get root, the restic password (`/etc/gregobase-backup/password`) or the keys of the backup storage
(`/etc/gregobase-backup/repos/*.env`): `gregobase-maint` uses them without showing them.
Nor can they read `include/config.php` or the site's files, as long as the directory `/srv/www/<site>` is closed to
other users (`chmod 750`, which `install.sh` does; check it on a site installed before these scripts with
`ls -ld /srv/www/gregobase`).

Each call of `gregobase-maint` is logged with the name of whoever ran it (`journalctl -t gregobase-maint`; `sudo`
also logs the full command).

## For the main administrator: giving or taking back access

The script is in the repository, so on the server once production is up to date (`sudo gregobase-update gregobase`).
First you need the person's public SSH key. If they have a GitHub account with a registered key, their GitHub login
is enough:

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh LOGIN --github GITHUB_LOGIN

Otherwise, with the key they sent you (the `.pub` file, never the private key):

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh LOGIN --key-file their_key.pub
    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh LOGIN --key 'ssh-ed25519 AAAA... comment'

`LOGIN` is the name of the account to create on the server (lowercase letters, digits, `-`, `_`). The script can be
run again as often as needed, to add a key or change the MariaDB rights; what is already in place is kept. It works
for any number of administrators.

Useful options:

* `--db-read-only`: MariaDB read only (run again without the option to give write access back);
* `--no-db`: no MariaDB account;
* `--new-db-password`: new MariaDB password.

The MariaDB password is generated when the account is created and written in `~LOGIN/.my.cnf`, readable by that
person only.

See who has access:

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh --list

Take the access back (SSH keys, sudo, `adm`, MariaDB; the account is expired and its sessions closed):

    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh --remove LOGIN
    sudo /srv/www/gregobase/public/deploy/add-maintainer.sh --remove LOGIN --purge   # also deletes the account and its home

For a maintainer to restore a backup in your absence, at least one backup destination must exist in
`/etc/gregobase-backup/repos/` (it does with `b2.env`).

Keep in mind: `gregobase-update` installs the code of the branch, and part of that code (`deploy/migrate.php`,
`deploy/update.sh`) then runs as root. Root takes it from its own copy of the GitHub repository, never from the
site's files, which PHP can change (see "What runs as root" in `deploy/README.md`). So whoever can push to the GitHub
repository can, in practice, act on the server when an update is run. Give write access to the repository only to
people you trust.

Other things to know:

* write access to MariaDB also gives access to the e-mail addresses and password hashes of the accounts, and the
  group `adm` to all the logs of the server (IP addresses included): this is personal data;
* an SSH account with a shell is still a local account: keep the system up to date (`unattended-upgrades`);
* `gregobase-maint` never writes as root in the sites' directories (the file `READONLY` is written by the site's
  user) and only reads the sites' settings from `/etc/gregobase/sites`, which belongs to root.

## For the maintainers: maintenance in the absence of the main administrator

Log in with `ssh LOGIN@<server>`. All the commands below are run as they are (`sudo` is added automatically).
`gregobase-maint help` lists them. `<site>` is `gregobase` for production and `gregobase-test` for the test instance.

### See the state of a site

    gregobase-maint status gregobase

Deployed version of the code, number of commits not yet deployed, read-only mode, last backup, last updates made
with `gregobase-maint`.

### Update production

Production never updates itself, and a plain `git pull` must never be run there: updates always go through the
command, which also applies the database migrations.

1. Check the same version on the test instance (https://test.gregobase.net), which follows `master` and updates
   itself every 10 minutes (or at once with `gregobase-maint update gregobase-test`).
2. For a risky update: a backup just before, and read-only mode during the operation.

        gregobase-maint backup gregobase
        gregobase-maint readonly gregobase on "Maintenance in progress, back in a few minutes."

3. The update:

        gregobase-maint update gregobase

4. Check the site (home page, a score, logging in), then allow edits again:

        gregobase-maint readonly gregobase off

### If an update breaks the site

Back to the code from before the last update:

    gregobase-maint rollback gregobase

or to an older version already deployed with `gregobase-maint` (listed by `gregobase-maint status gregobase`):
`gregobase-maint rollback gregobase 1c5165d`. A commit that was never deployed this way is refused, so that a
version with since-fixed security holes can't be brought back by mistake.
Only the code goes back, not the database. The next `update` brings the latest version back: fix the problem in the
repository first.

If the database is damaged, restore a backup:

    gregobase-maint snapshots gregobase                 # list of the backups and their IDs
    gregobase-maint restore gregobase b2 latest         # explains what will happen
    gregobase-maint restore gregobase b2 latest --yes   # restores

`b2` is the name of the backup destination, `latest` the most recent backup (or give a backup ID).
Before restoring, the command keeps a copy of the current database in `/var/backups/gregobase/<site>/`.
Everything changed since the backup is lost: put the site in read-only mode during the operation.
Restoring is refused on the test instance (real data never goes there).

### Try a pull request on the test instance

    gregobase-maint branch gregobase-test branch-name
    gregobase-maint branch gregobase-test master        # back to master afterwards

Only branches of the main repository are possible (not those of a fork). Production always stays on `master`.

To bring the data of a test instance back to the public dump of gregobase.net (accounts kept, everything else
replaced; see `deploy/README.md`):

    gregobase-maint reset gregobase-test --yes

### Diagnosis

    gregobase-maint logs gregobase 100       # errors of Apache, PHP-FPM, updates and backups
    journalctl -u 'gregobase-*' --since today
    gregobase-maint reload                   # checks the Apache settings, reloads Apache, restarts PHP-FPM

### Add many scores at once

Put the `.gabc` files (or a `.zip` of them) on the server, then try them, and add them once the list is right:

    gregobase-maint import gregobase --user LOGIN --comment "Hymns of the Antiphonale monasticum 1934" \
        --source 12 --page-from-name --tags "Hymni" ~/hymns.zip
    gregobase-maint import gregobase ... --apply

Without `--apply`, nothing is written: each file is listed as OK or REFUSED, with the reason (gregorio errors, no
name, a score with the same incipit, usage and mode already there, or in another file). The headers `name`,
`office-part`, `mode`, `mode-differentia`, `transcriber` and `commentary` fill the fields. The scores are added in
the name of the GregoBase account `--user`, with the comment in their history. With `--page-from-name`, the page
in the source is the first number of each file name (`0123-ave-maria.gabc`: page 123). A `book` header as GregoBase
writes it (`book: The Liber Usualis, 1961, p. 123;`, several joined by ` & `) gives the sources and pages of its
file instead of `--source`; a book that is no GregoBase source (same title and year) is only reported.
`--allow-duplicates` adds a score even when one looks the same. If an AI transcribed or corrected the files, name it
with `--agent "Claude Opus 4"`: the history then shows "LOGIN, prepared with Claude Opus 4". Details:
`deploy/import-gabc.php`.

### The database

On the server, `mariadb grego` (production) or `mariadb gregobase_test` (test), without a password.
From your own computer, with a graphical tool, through an SSH tunnel:

    ssh -L 3307:127.0.0.1:3306 LOGIN@<server>

then connect to `127.0.0.1`, port `3307`, with the login and password found in `~/.my.cnf` on the server.
A direct change to the production database can't be undone: run `gregobase-maint backup gregobase` first.

### What still needs the main administrator

Installing packages or updating the system, changing the Apache, PHP or backup settings, renewing certificates by
hand, changing the branch of production, adding a maintainer.
