#!/bin/bash
# Reset a test instance to the public data of gregobase.net (the nightly dump of deploy/export.php).
# Installed as /usr/local/sbin/gregobase-reset.
#
#   sudo gregobase-reset <site>              reset now (asks for a confirmation; --yes to skip it)
#   sudo gregobase-reset <site> --enable     reset every night at 04:00 (gregobase-reset@<site>.timer),
#                                            after the export of gregobase.net (02:30)
#   sudo gregobase-reset <site> --disable    no more nightly reset
#   --dump-url URL                           another dump (default: https://gregobase.net/downloads/gregobase.sql.gz)
#
# Only for a test instance (TEST=1 in /etc/gregobase/sites/<site>.conf): production is refused.
#
# Replaced by the dump: the scores, sources and tags. Emptied: the history of the changes, "Please fix"
# requests, proofreading, and every table that isn't in the dump (proposals and batches of the API...).
# Kept: the accounts (passwords, roles, write API access, account log) and their write API tokens, so the
# testers stay logged in; include/config.php, the code and the branch; the rendered scores of the chants
# that are the same, with the same id, in the dump (all other images are deleted, and rendered again when
# they are shown).
#
# The dump is imported and migrated in a separate database (<db>_reset), then its tables replace those
# of the site in one go: if anything fails before, the site is left as it was.
set -euo pipefail
SELF=$(readlink -f "$0")
cd /
umask 077

usage() { sed -n '2,20p' "$SELF" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }
SITE='' ACTION=reset YES=0
DUMP_URL=https://gregobase.net/downloads/gregobase.sql.gz
while [ $# -gt 0 ]; do
	case $1 in
		--enable) ACTION=enable ;;
		--disable) ACTION=disable ;;
		--yes) YES=1 ;;
		--dump-url) DUMP_URL=${2:?--dump-url URL}; shift ;;
		-h|--help) usage ;;
		-*) usage 1 ;;
		*) [ -z "$SITE" ] || usage 1; SITE=$1 ;;
	esac
	shift
done
[ -n "$SITE" ] || usage 1
[[ $SITE =~ ^[a-z][a-z0-9-]{1,30}$ ]] || { echo "invalid site name" >&2; exit 1; }
[[ $DUMP_URL =~ ^https?://[A-Za-z0-9._~:/?#@!\$\&\'()*+,\;=%-]+$ ]] || { echo "invalid --dump-url" >&2; exit 1; }
[ "$(id -u)" = 0 ] || { echo "Run as root (sudo)." >&2; exit 1; }

HOME_DIR=/srv/www/$SITE
PUBLIC=$HOME_DIR/public
MIRROR=/var/lib/gregobase/src.git
STATE_DIR=/etc/gregobase/sites
# shellcheck disable=SC2034 # set by read_state, not all used here
DOMAIN='' BRANCH='' DB='' DB_WP='' WP_PREFIX='' TEST=0 REPO='' ALIASES='' REDIRECT_FROM=''

# Parsed, never sourced (same function in update.sh)
read_state() {
	local f=$STATE_DIR/$1.conf key value
	[ -f "$f" ] || f=/srv/www/$1/.gregobase-install
	if [ ! -f "$f" ] || [ -L "$f" ] || [ "$(stat -c %u "$f")" != 0 ]; then
		echo "No settings of site $1 (or not owned by root): $f" >&2; return 1
	fi
	while IFS='=' read -r key value; do
		case $key in
			BRANCH|REPO) [[ $value =~ ^[A-Za-z0-9._/:@+-]*$ ]] ;;
			DOMAIN) [[ $value =~ ^[A-Za-z0-9.-]*$ ]] ;;
			ALIASES|REDIRECT_FROM) [[ $value =~ ^[A-Za-z0-9.,-]*$ ]] ;;
			DB|DB_WP|WP_PREFIX) [[ $value =~ ^[A-Za-z0-9_]*$ ]] ;;
			TEST) [[ $value =~ ^[01]?$ ]] ;;
			*) continue ;;
		esac || { echo "$f: invalid value of $key" >&2; return 1; }
		printf -v "$key" '%s' "$value"
	done < "$f"
}
read_state "$SITE"
[ "$TEST" = 1 ] || { echo "$SITE isn't a test instance (TEST=1): its data is never reset" >&2; exit 1; }
[ -n "$DB" ] || { echo "No DB in the settings of $SITE" >&2; exit 1; }
[ -d "$PUBLIC/.git" ] || { echo "No checkout in $PUBLIC" >&2; exit 1; }
as_site() { sudo -u "$SITE" -H "$@"; }
has_systemd() { [ -d /run/systemd/system ]; }

# ---------------------------------------------------------------- nightly timer
if [ "$ACTION" = enable ]; then
	[ "$SELF" = /usr/local/sbin/gregobase-reset ] || install -m 755 "$SELF" /usr/local/sbin/gregobase-reset
	cat > /etc/systemd/system/gregobase-reset@.service <<UNIT
[Unit]
Description=Reset the test instance GregoBase %i to the public data of gregobase.net
After=mariadb.service

[Service]
Type=oneshot
Nice=10
IOSchedulingClass=idle
ExecStart=/usr/local/sbin/gregobase-reset %i --yes
UNIT
	cat > /etc/systemd/system/gregobase-reset@.timer <<UNIT
[Unit]
Description=Reset the test instance GregoBase %i every night

[Timer]
OnCalendar=*-*-* 04:00
RandomizedDelaySec=10min
Persistent=true

[Install]
WantedBy=timers.target
UNIT
	if has_systemd; then
		systemctl daemon-reload
		systemctl enable --now "gregobase-reset@$SITE.timer"
		systemctl list-timers --no-pager "gregobase-reset@$SITE.timer"
	else
		echo "(no systemd: timer written, not enabled)"
	fi
	exit 0
fi
if [ "$ACTION" = disable ]; then
	if has_systemd; then systemctl disable --now "gregobase-reset@$SITE.timer" 2>/dev/null || true; fi
	echo "$SITE is no longer reset every night"
	exit 0
fi

if [ $YES = 0 ]; then
	echo "This replaces the scores, sources and tags of $SITE (database $DB) by the dump $DUMP_URL,"
	echo "and empties its history and its problem reports. The accounts and their API tokens are kept."
	if [ -t 0 ]; then
		read -r -p "Go on? [y/N] " answer
		[[ $answer =~ ^[yYoO] ]] || exit 1
	else
		echo "To go on: gregobase-reset $SITE --yes"; exit 1
	fi
fi

# ---------------------------------------------------------------- one at a time, never during an update
install -d -m 755 /run/lock
exec 9> "/run/lock/gregobase-$SITE.lock"
flock -w 1800 9 || { echo "$SITE is busy (update or reset running)" >&2; exit 1; }

STAGE=${DB}_reset
WORK=$(mktemp -d /var/lib/gregobase/reset-"$SITE".XXXXXX)
STOPPED=''
cleanup() {
	for w in $STOPPED; do systemctl start "$w@$SITE.service"; done
	rm -rf "$WORK"; mariadb -e "DROP DATABASE IF EXISTS \`$STAGE\`" 2>/dev/null || true
}
trap cleanup EXIT
sql() { mariadb -N -B -e "$1"; }

# ---------------------------------------------------------------- dump
echo "Downloading $DUMP_URL"
curl -fsSL --retry 3 -o "$WORK/dump.sql.gz" "$DUMP_URL"
gzip -t "$WORK/dump.sql.gz"
DUMP_DATE=$(gunzip -c "$WORK/dump.sql.gz" 2>/dev/null | head -1 | sed -n 's/.*(\([0-9-]* [0-9:]* UTC\)).*/\1/p' || true)

sql "DROP DATABASE IF EXISTS \`$STAGE\`; CREATE DATABASE \`$STAGE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gunzip -c "$WORK/dump.sql.gz" | mariadb "$STAGE"
CHANTS=$(sql "SELECT COUNT(*) FROM \`$STAGE\`.gregobase_chants")
[ "$CHANTS" -gt 0 ] || { echo "The dump has no chants: nothing changed" >&2; exit 1; }

# Migrations of the deployed code (root's copy of deploy/, at the commit of the checkout, as in update.sh)
COMMIT=$(as_site git -C "$PUBLIC" rev-parse HEAD)
git --git-dir="$MIRROR" cat-file -e "$COMMIT^{commit}" 2>/dev/null \
	|| { echo "Commit $COMMIT of $PUBLIC isn't in $MIRROR: run gregobase-update $SITE first" >&2; exit 1; }
install -d -m 700 "$WORK/run/include"
git --git-dir="$MIRROR" archive "$COMMIT" deploy | tar -x -C "$WORK/run"
printf "<?php\ndefine('DATABASE', '%s');\n" "$STAGE" > "$WORK/run/include/config.php"
php "$WORK/run/deploy/migrate.php" --root --quiet     # without --wp-db: the accounts are copied below

# ---------------------------------------------------------------- what is kept
table_in() { [ "$(sql "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$1' AND table_name='$2'")" = 1 ]; }
# Columns of table $1 found in both databases
common_columns() {
	sql "SELECT GROUP_CONCAT(CONCAT('\`', a.column_name, '\`') ORDER BY a.ordinal_position)
		FROM information_schema.columns a JOIN information_schema.columns b
			ON b.table_schema = '$STAGE' AND b.table_name = a.table_name AND b.column_name = a.column_name
		WHERE a.table_schema = '$DB' AND a.table_name = '$1'"
}
copy_table() {
	table_in "$DB" "$1" && table_in "$STAGE" "$1" || return 0
	local cols
	cols=$(common_columns "$1")
	[ -n "$cols" ] && [ "$cols" != NULL ] || return 0
	sql "REPLACE INTO \`$STAGE\`.\`$1\` ($cols) SELECT $cols FROM \`$DB\`.\`$1\`"
}
copy_table gregobase_users
copy_table gregobase_account_log
copy_table gregobase_api_tokens      # write API (testers keep their tokens; tokens of a missing account are dropped below)
if table_in "$STAGE" gregobase_api_tokens; then
	mariadb "$STAGE" -e "DELETE t FROM gregobase_api_tokens t LEFT JOIN gregobase_users u ON u.id = t.user_id WHERE u.id IS NULL"
fi
# The accounts were copied from WordPress once: not again
if table_in "$DB" gregobase_schema; then
	sql "INSERT IGNORE INTO \`$STAGE\`.gregobase_schema SELECT * FROM \`$DB\`.gregobase_schema WHERE name = 'wp-accounts'"
fi
USERS=$(sql "SELECT COUNT(*) FROM \`$STAGE\`.gregobase_users")

# Renderings: kept only for the chants that are the same, with the same id, in the site and in the dump.
# Every other image goes, even of a chant deleted since (an id the dump may give to another chant later,
# e.g. after a batch upload): it is rendered again when it is shown.
: > "$WORK/keep"
if table_in "$DB" gregobase_chants; then
	cols=$(common_columns gregobase_chants)
	if [ -n "$cols" ] && [ "$cols" != NULL ]; then
		o="o.${cols//,/,o.}"
		n="n.${cols//,/,n.}"
		sql "SELECT o.id FROM \`$DB\`.gregobase_chants o JOIN \`$STAGE\`.gregobase_chants n ON n.id = o.id
			WHERE JSON_ARRAY($o) <=> JSON_ARRAY($n) ORDER BY o.id" > "$WORK/keep"
		copy_table gregobase_renderings
	fi
fi
grep -qvx '[0-9]\+' "$WORK/keep" && { echo "unexpected chant ids" >&2; exit 1; }
KEPT=$(wc -l < "$WORK/keep")
if table_in "$STAGE" gregobase_renderings; then
	sql "CREATE TABLE \`$STAGE\`.reset_keep (id int NOT NULL PRIMARY KEY)"
	xargs -r -n 500 < "$WORK/keep" | while read -r ids; do
		sql "INSERT IGNORE INTO \`$STAGE\`.reset_keep VALUES (${ids// /),(})"
	done
	mariadb "$STAGE" -e "DELETE r FROM gregobase_renderings r LEFT JOIN reset_keep k ON k.id = r.chant_id WHERE k.id IS NULL;
		DROP TABLE reset_keep"
fi
# Ids of the images in scores/ (pdf/123.pdf, svg/123.1.svg...) that aren't kept
sudo -u "$SITE" -H find "$PUBLIC/scores/pdf" "$PUBLIC/scores/png" "$PUBLIC/scores/svg" "$PUBLIC/scores/eps" \
		-maxdepth 1 -type f -name '[0-9]*' -printf '%f\n' 2>/dev/null \
	| sed -n 's/^\([0-9]\{1,10\}\)\..*/\1/p' | LC_ALL=C sort -u > "$WORK/files" || true
LC_ALL=C sort "$WORK/keep" > "$WORK/keep.sorted"
LC_ALL=C comm -23 "$WORK/files" "$WORK/keep.sorted" > "$WORK/changed"
CHANGED=$(wc -l < "$WORK/changed")

# ---------------------------------------------------------------- the new tables replace the site's
# The workers (scores, PDFs of the sources, data quality) don't write while the tables are replaced
for w in gregobase-render gregobase-pdf gregobase-quality; do
	if has_systemd && systemctl -q is-active "$w@$SITE.service" 2>/dev/null; then
		STOPPED="$STOPPED $w"
		systemctl stop "$w@$SITE.service"
	fi
done
OLD_TABLES=$(sql "SELECT GROUP_CONCAT(CONCAT('\`$DB\`.\`', table_name, '\`')) FROM information_schema.tables WHERE table_schema = '$DB'")
RENAMES=$(sql "SELECT GROUP_CONCAT(CONCAT('\`$STAGE\`.\`', table_name, '\` TO \`$DB\`.\`', table_name, '\`'))
	FROM information_schema.tables WHERE table_schema = '$STAGE'")
mariadb <<SQL
SET FOREIGN_KEY_CHECKS = 0;
$( [ -n "$OLD_TABLES" ] && [ "$OLD_TABLES" != NULL ] && echo "DROP TABLE $OLD_TABLES;" )
RENAME TABLE $RENAMES;
SQL

# Images that aren't kept (as the site's user: root never deletes in the site's directories)
if [ "$CHANGED" -gt 0 ]; then
	# shellcheck disable=SC2016
	xargs -r -n 500 < "$WORK/changed" sudo -u "$SITE" -H sh -c 'cd "$0" || exit 1
		for id; do rm -f pdf/"$id".* png/"$id".* svg/"$id".* eps/"$id".*; done' "$PUBLIC/scores"
fi
# The results of the data quality checks aren't in the dump: a refresh of all of them, made by the worker
# (unless one is already waiting). It also fills the index of the search, empty after the migration
if table_in "$DB" gregobase_quality_runs; then
	sql "INSERT INTO \`$DB\`.gregobase_quality_runs (requested) SELECT UNIX_TIMESTAMP() FROM DUAL
		WHERE NOT EXISTS (SELECT 1 FROM \`$DB\`.gregobase_quality_runs WHERE status != 'done')"
fi
for w in $STOPPED; do systemctl start "$w@$SITE.service"; done
STOPPED=''

# A new test instance without accounts: an administrator and a contributor, as install.sh makes them
if [ "$USERS" = 0 ]; then
	printf "<?php\ndefine('DATABASE', '%s');\n" "$DB" > "$WORK/run/include/config.php"
	# shellcheck disable=SC2016
	{
		php "$WORK/run/deploy/adduser.php" --root --login admin --email "admin@$DOMAIN" --role admin --name Administrator
		php "$WORK/run/deploy/adduser.php" --root --login tester --email "tester@$DOMAIN" --name "Test contributor"
	} | as_site sh -c 'umask 077; cat > "$0"' "$HOME_DIR/accounts.txt"
	echo "New accounts: sudo cat $HOME_DIR/accounts.txt"
fi

echo "$SITE reset to the dump of ${DUMP_DATE:-$DUMP_URL}: $CHANTS chants, $USERS accounts kept, $KEPT renderings kept, images of $CHANGED chants deleted"
logger -t gregobase-reset -- "$SITE reset ($CHANTS chants, $USERS accounts kept, images of $CHANGED chants deleted)" 2>/dev/null || true
