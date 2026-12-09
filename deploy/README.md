# Installing, updating and backing up GregoBase

These scripts install GregoBase on a plain Ubuntu server (26.04, also tested on 24.04) the same way as
gregobase.selapa.net on ks4: one system user per site in `/srv/www/<site>`, `public/` as a git checkout,
its own PHP-FPM pool, Apache vhost, databases, and score rendering in a bubblewrap sandbox.
They serve three cases: the public test instance, a reinstallation after a disaster, and a development copy.

| Script | Run as | What it does |
|---|---|---|
| `install.sh` | root | Packages, gregorio, user, git checkout, databases, PHP-FPM, Apache, AppArmor, `include/config.php`, WordPress |
| `update.sh <site>` | root | `git fetch` + reset to the branch of the site (every 10 minutes on a test instance) |
| `backup.sh <site>` | root | Dumps the databases, then backs up the site and its settings with restic to every configured repository |
| `restore.sh <site> <repo.env>` | root | Restores a backup into an installation made with `install.sh --data none` |

The scripts can be run again: what is already in place (databases, `include/config.php`, WordPress, a vhost
changed by hand or by certbot) is kept. They only touch the site they are given, so they can run on a server
that hosts other sites. Packages that are already installed are not upgraded.

## Test instance (test.gregobase.net on ks4)

    git clone https://github.com/gregorio-project/gregobase.git /tmp/gregobase
    sudo /tmp/gregobase/deploy/install.sh --site gregobase-test --domain test.gregobase.net \
        --branch master --data public --test --tls \
        --thematic-from /srv/www/gregobase/public/wp-content/themes/thematic

With `--test`:
* the data is `gregobase_online.sql`, the public dump without personal data: no real account is ever copied there,
  and `restore.sh` refuses to run on a test instance;
* WordPress is a new installation with an administrator and a `tester` account (passwords in
  `/srv/www/gregobase-test/wordpress-admin.txt`), the menu pages are placeholders;
* every page shows a banner (`GB_SITE_NOTICE` in `include/config.php`) and search engines are asked not to index it;
* `gregobase-update@gregobase-test.timer` updates the code from the branch every 10 minutes.
  To try a pull request, change `BRANCH=` in `/srv/www/gregobase-test/.gregobase-install`
  (or run `sudo gregobase-update gregobase-test` to update at once).

Scores are rendered when they are first displayed. Thematic, the parent theme of `wp-content/themes/gregobase`,
is no longer distributed on wordpress.org: `--thematic-from` copies it from the production site.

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

For SFTP, root's SSH key (`sudo ssh-keygen -t ed25519`) must be accepted by the backup server, ideally for an account
that can only use SFTP. Then:

    sudo gregobase-backup gregobase init        # creates the repositories
    sudo systemctl start gregobase-backup@gregobase   # first backup (12 GB of scores: may take a while)
    sudo gregobase-backup gregobase snapshots
    sudo gregobase-backup gregobase check       # reads 5% of the data: run it now and then

A backup contains the SQL dumps of both databases (in `/var/backups/gregobase/<site>`), the whole site directory
(code, `include/config.php`, WordPress, rendered scores) and the Apache, PHP and AppArmor settings.
Kept: 14 daily, 8 weekly and 12 monthly snapshots. A failed backup leaves the unit failed:
`systemctl status gregobase-backup@gregobase`, `journalctl -u gregobase-backup@gregobase`.

On a server installed before these scripts (gregobase.selapa.net on ks4), once the code is up to date:

    sudo /srv/www/gregobase/public/deploy/install.sh --backup-only --site gregobase \
        --domain gregobase.selapa.net --db grego --db-wp grego_wp

## Reinstalling after a disaster

    sudo deploy/install.sh --site gregobase --domain gregobase.selapa.net --data none --backup \
        --thematic-from <restored copy>/public/wp-content/themes/thematic
    # copy the restic password and /etc/gregobase-backup/repos/*.env back to the new server
    sudo gregobase-restore gregobase /etc/gregobase-backup/repos/marteo.env

`restore.sh` imports both databases under the names of the new installation, copies back the rendered scores,
WordPress and the other unversioned files, keeps the new `include/config.php` and `wp-config.php`
(their database password), and resets the code to the branch. Everyone logs in again afterwards.
To restore the latest backup of another site name, give it last:
`sudo gregobase-restore gregobase-new <repo.env> latest gregobase`.

A restore should be tried now and then, on a scratch server or a second site name, never on the test instance.

## Development copy

    sudo deploy/install.sh --site gregobase-dev --domain gregobase.localhost --data public --test --skip-tex

`--skip-tex` leaves out TeX Live and gregorio (several gigabytes): everything works but the rendering of scores.
