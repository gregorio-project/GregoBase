#!/bin/bash
# Nightly backup of a GregoBase installation with restic, to one or several repositories.
#
#   sudo deploy/backup.sh gregobase            back up (run every night by gregobase-backup@gregobase.timer)
#   sudo deploy/backup.sh gregobase init       create the repositories that don't exist yet
#   sudo deploy/backup.sh gregobase snapshots  list the snapshots of each repository
#   sudo deploy/backup.sh gregobase check      check each repository, reading 5% of the data
#
# Each repository is described by a file /etc/gregobase-backup/repos/<name>.env, for example:
#   RESTIC_REPOSITORY=sftp:gregobase-backup@backup.example.org:/srv/backup/gregobase
#   RESTIC_PASSWORD_FILE=/etc/gregobase-backup/password
# See deploy/README.md. The backups contain personal data (e-mails and password hashes): they are
# encrypted by restic, and the password must also be kept somewhere else than on this server.
set -uo pipefail

SITE=${1:?usage: backup.sh <site> [init|snapshots|check]}
ACTION=${2:-backup}
CONF=/etc/gregobase-backup
HOME_DIR=/srv/www/$SITE
DUMPS=/var/backups/gregobase/$SITE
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
DB='' DB_WP=''
read_state "$SITE" || exit 1
cd /

shopt -s nullglob
REPOS=("$CONF"/repos/*.env)
[ ${#REPOS[@]} -gt 0 ] || { echo "No repository in $CONF/repos/*.env" >&2; exit 1; }

dump_databases() {
	install -d -m 700 "$DUMPS"
	local db
	for db in "$DB" "$DB_WP"; do
		mariadb -N -e "SHOW DATABASES LIKE '$db'" | grep -q . || continue
		# Plain SQL, not compressed: restic compresses and deduplicates it between nights
		mariadb-dump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
			--databases "$db" > "$DUMPS/$db.sql.new" && mv "$DUMPS/$db.sql.new" "$DUMPS/$db.sql" || return 1
	done
}

FAILED=0
if [ "$ACTION" = backup ]; then
	dump_databases || { echo "Database dump failed" >&2; exit 1; }
fi
for env in "${REPOS[@]}"; do
	name=$(basename "$env" .env)
	(
		set -a; # shellcheck source=/dev/null
		. "$env"; set +a
		export RESTIC_CACHE_DIR=/var/cache/restic
		# Extra restic options of this repository, e.g. RESTIC_OPTIONS="-o s3.connections=2" in its .env
		# shellcheck disable=SC2086
		restic() { command restic ${RESTIC_OPTIONS:-} "$@"; }
		case $ACTION in
			init) restic cat config >/dev/null 2>&1 && echo "$name: already initialised" || restic init ;;
			snapshots) restic snapshots --tag "$SITE" ;;
			check) restic check --read-data-subset=5% ;;
			backup)
				restic backup --quiet --tag "$SITE" --host "$(hostname -f)" \
					--exclude "$HOME_DIR/tmp" --exclude "$HOME_DIR/sessions" --exclude "$HOME_DIR/.texlive*" --exclude "$HOME_DIR/.cache" \
					--exclude "$HOME_DIR/public/downloads" --exclude "$HOME_DIR/public/downloads.new" --exclude "$HOME_DIR/public/downloads.old" \
					"$HOME_DIR" "$DUMPS" \
					/etc/apache2/sites-available /etc/php /etc/apparmor.d/local /etc/gregobase-backup/repos /etc/gregobase \
				&& restic forget --quiet --tag "$SITE" --group-by host,tags \
					--keep-daily 14 --keep-weekly 8 --keep-monthly 12 --prune
				;;
			*) echo "Unknown action $ACTION" >&2; exit 2 ;;
		esac
	) || { echo "$name: $ACTION FAILED" >&2; FAILED=1; continue; }
	[ "$ACTION" = backup ] && echo "$name: backup done"
done
exit $FAILED
