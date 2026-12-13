#!/bin/bash
# Restore a backup made by deploy/backup.sh into an installation made by deploy/install.sh --data none.
#
#   sudo deploy/restore.sh gregobase /etc/gregobase-backup/repos/<name>.env [snapshot-id|latest] [backed-up site]
#
# The backed-up site defaults to the site restored into; give it to restore the latest backup of another
# site name, e.g. the backup of gregobase into a new installation named gregobase-new.
#
# Restores the databases, the rendered scores and the
# other unversioned files. include/config.php of the new installation is kept (it holds its database
# password); sessions aren't restored, so everyone logs in again.
# Refused on a test instance: real accounts must never end up there.
set -euo pipefail

USAGE="usage: restore.sh <site> <repo.env> [snapshot|latest] [backed-up site]"
SITE=${1:?$USAGE}
ENV_FILE=${2:?$USAGE}
SNAPSHOT=${3:-latest}
FROM_SITE=${4:-$SITE}
HOME_DIR=/srv/www/$SITE
# Settings of the site, parsed (never sourced): /etc/gregobase/sites/<site>.conf, or before December 2026
# /srv/www/<site>/.gregobase-install if it belongs to root (same function in update.sh)
read_state() {
	local f=/etc/gregobase/sites/$1.conf key value
	[ -f "$f" ] || f=/srv/www/$1/.gregobase-install
	if [ ! -f "$f" ] || [ -L "$f" ] || [ "$(stat -c %u "$f")" != 0 ]; then
		echo "No settings of site $1 (or not owned by root): $f" >&2; return 1
	fi
	while IFS='=' read -r key value; do
		case $key in
			BRANCH|REPO) [[ $value =~ ^[A-Za-z0-9._/:@+-]*$ ]] ;;
			DOMAIN) [[ $value =~ ^[A-Za-z0-9.-]*$ ]] ;;
			DB|DB_WP|WP_PREFIX) [[ $value =~ ^[A-Za-z0-9_]*$ ]] ;;
			TEST) [[ $value =~ ^[01]?$ ]] ;;
			*) continue ;;
		esac || { echo "$f: invalid value of $key" >&2; return 1; }
		printf -v "$key" '%s' "$value"
	done < "$f"
	# shellcheck disable=SC2034 # used by gregobase-maint
	STATE_FILE=$f
}
DB='' DB_WP='' TEST=0
read_state "$SITE"
[ "$TEST" = 1 ] && { echo "$SITE is a test instance: no restore of real data there." >&2; exit 1; }
set -a; # shellcheck source=/dev/null
. "$ENV_FILE"; set +a

TARGET=$(mktemp -d /var/tmp/gregobase-restore.XXXXXX)
trap 'rm -rf "$TARGET"' EXIT
echo "== Restoring snapshot $SNAPSHOT into $TARGET"
restic restore "$SNAPSHOT" --tag "$FROM_SITE" --target "$TARGET"

SRC_HOME=$TARGET/srv/www/$FROM_SITE
SRC_DUMPS=$TARGET/var/backups/gregobase/$FROM_SITE
SRC_STATE=$TARGET/etc/gregobase/sites/$FROM_SITE.conf
[ -f "$SRC_STATE" ] || SRC_STATE=$SRC_HOME/.gregobase-install    # backups made before December 2026
SRC_DB=$(sed -n 's/^DB=//p' "$SRC_STATE"); SRC_DB_WP=$(sed -n 's/^DB_WP=//p' "$SRC_STATE")

echo "== Databases $SRC_DB -> $DB${SRC_DB_WP:+, $SRC_DB_WP -> ${DB_WP:-(none: not restored)}}"
for pair in "$SRC_DB:$DB" "$SRC_DB_WP:$DB_WP"; do
	from=${pair%%:*}; to=${pair##*:}
	if [ -z "$from" ] || [ -z "$to" ]; then continue; fi
	[ -f "$SRC_DUMPS/$from.sql" ] || { echo "no dump of $from"; continue; }
	# The dumps start with CREATE DATABASE / USE of their own name: import under the new name
	sed -e "s/^CREATE DATABASE .*\`$from\`.*;\$//" -e "s/^USE \`$from\`;\$//" "$SRC_DUMPS/$from.sql" | mariadb "$to"
done

echo "== Files"
rsync -a --exclude /.git --exclude /include/config.php --exclude /wp-config.php \
	"$SRC_HOME/public/" "$HOME_DIR/public/"
chown -R "$SITE:$SITE" "$HOME_DIR/public"
# Back to the versioned code of the branch (the restored copy of the code may be older)
sudo -u "$SITE" -H git -C "$HOME_DIR/public" reset --quiet --hard
echo "== Done. The Apache, PHP-FPM and AppArmor settings of the backup can be compared with these ones after:"
echo "   restic restore $SNAPSHOT --tag $FROM_SITE --target /var/tmp/gregobase-etc --include /etc"
