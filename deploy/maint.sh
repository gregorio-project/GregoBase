#!/bin/bash
# Maintenance commands for the co-administrators of a GregoBase server, without full root.
# Installed as /usr/local/sbin/gregobase-maint by deploy/add-maintainer.sh; members of the group
# gregobase-maint may run it with sudo (and only it). Every call is logged (journalctl -t gregobase-maint).
#
#   gregobase-maint status    <site>                      code version, read-only mode, timers, last backup
#   gregobase-maint update    <site>                      update the code from its branch (gregobase-update)
#   gregobase-maint rollback  <site> [commit]             back to the code before the last update (or to an
#                                                         earlier version deployed with gregobase-maint)
#   gregobase-maint readonly  <site> on [message]|off     read-only mode (file READONLY of the site)
#   gregobase-maint branch    <site> <branch>             test instance only: deploy another branch (a pull request)
#   gregobase-maint reset     <site> --yes                test instance only: back to the public dump of gregobase.net
#                                                         (accounts kept; gregobase-reset)
#   gregobase-maint backup    <site>                      backup now (gregobase-backup@<site>), waits for the end
#   gregobase-maint snapshots <site>                      list the backups
#   gregobase-maint restore   <site> <repo> <snapshot|latest> --yes
#                                                         restore the database and files of a backup
#   gregobase-maint reload                                check and reload Apache, restart PHP-FPM
#   gregobase-maint logs      <site> [lines]              errors of Apache, PHP-FPM and the GregoBase units
#   gregobase-maint import    <site> --user LOGIN --comment TEXT [options] FILE.gabc|FILE.zip...
#                                                         add new scores (deploy/import-gabc.php; a dry run unless --apply)
#
# <site> is the name of the installation (directory /srv/www/<site>), e.g. gregobase or gregobase-test.
# <repo> is the name of a backup destination, a file /etc/gregobase-backup/repos/<repo>.env.
# The secrets (restic password, keys of the storage) stay readable by root only: this script uses them
# without showing them. See deploy/MAINTENANCE.md.
set -euo pipefail

if [ "$(id -u)" != 0 ]; then exec sudo "$0" "$@"; fi
SELF=$(readlink -f "$0")
export PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
cd /     # never run git or anything else as root in the caller's directory
umask 022

WHO=${SUDO_USER:-root}
HISTORY_DIR=/var/lib/gregobase-maint
REPOS_DIR=/etc/gregobase-backup/repos

usage() { sed -n '5,22p' "$SELF" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }
die() { echo "gregobase-maint: $*" >&2; exit 1; }
note() { logger -t gregobase-maint -- "$WHO: $*" 2>/dev/null || true; }

# The site, validated: its settings are read by root, so they must belong to root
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
SITE='' HOME_DIR='' PUBLIC='' BRANCH='' DB='' TEST='' STATE_FILE=''
load_site() {
	SITE=${1:-}
	[[ $SITE =~ ^[a-z][a-z0-9-]{1,30}$ ]] || die "unknown site '${SITE}' (sites: $(sites))"
	HOME_DIR=/srv/www/$SITE
	PUBLIC=$HOME_DIR/public
	read_state "$SITE" 2>/dev/null || die "no site $SITE (sites: $(sites))"
	[ -n "$BRANCH" ] && [ -n "$DB" ] || die "incomplete settings in $STATE_FILE"
}
sites() {
	local f out=()
	for f in /etc/gregobase/sites/*.conf; do [ -f "$f" ] && out+=("$(basename "$f" .conf)"); done
	for f in /srv/www/*/.gregobase-install; do
		[ -f "$f" ] && [ ! -f "/etc/gregobase/sites/$(basename "$(dirname "$f")").conf" ] && out+=("$(basename "$(dirname "$f")")")
	done
	echo "${out[*]:-none}"
}
git_site() { sudo -u "$SITE" -H git -C "$PUBLIC" "$@"; }
head_line() { git_site log -1 --format='%h %ad %s' --date=format:'%F %H:%M' "${1:-HEAD}"; }

cmd_status() {
	load_site "$1"
	echo "Site:      $SITE (branch $BRANCH$([ "$TEST" = 1 ] && echo ', test instance'))"
	echo "Code:      $(head_line)"
	git_site fetch --quiet origin 2>/dev/null || true
	local behind
	behind=$(git_site rev-list --count "HEAD..origin/$BRANCH" 2>/dev/null || echo '?')
	echo "Behind:    $behind commit(s) not yet deployed on origin/$BRANCH"
	if [ -f "$PUBLIC/READONLY" ]; then
		echo "Read-only: ON ($(sudo -u "$SITE" head -c 200 "$PUBLIC/READONLY" 2>/dev/null | tr -d '\000-\010\013-\037'))"
	else
		echo "Read-only: off"
	fi
	echo "Backup:    $(systemctl show "gregobase-backup@$SITE.service" -p Result --value 2>/dev/null || echo '?')," \
		"last run $(systemctl show "gregobase-backup@$SITE.service" -p ExecMainExitTimestamp --value 2>/dev/null || echo '?')"
	systemctl list-timers --no-pager "gregobase-*@$SITE.timer" 2>/dev/null || true
	if [ -f "$HISTORY_DIR/$SITE.history" ]; then
		echo "Last updates made with gregobase-maint (date, by, before, after):"
		tail -n 5 "$HISTORY_DIR/$SITE.history"
	fi
}

cmd_update() {
	load_site "$1"
	local old new
	old=$(git_site rev-parse HEAD)
	note "update $SITE (from $old)"
	/usr/local/sbin/gregobase-update "$SITE"
	new=$(git_site rev-parse HEAD)
	if [ "$old" = "$new" ]; then echo "$SITE was already up to date: $(head_line)"; return; fi
	install -d -m 755 "$HISTORY_DIR"
	echo "$(date '+%F %T') $WHO $old $new" >> "$HISTORY_DIR/$SITE.history"
	echo "Before: $(head_line "$old")"
	echo "Now:    $(head_line)"
	echo "To go back: gregobase-maint rollback $SITE"
}

cmd_rollback() {
	load_site "$1"
	local target=${2:-}
	if [ -z "$target" ]; then
		[ -f "$HISTORY_DIR/$SITE.history" ] || die "no update made with gregobase-maint on $SITE: give the commit"
		target=$(tail -n 1 "$HISTORY_DIR/$SITE.history" | awk '{print $4}')
	fi
	[[ $target =~ ^[0-9a-f]{7,40}$ ]] || die "commit: 7 to 40 hexadecimal characters"
	git_site fetch --quiet origin || true
	local commit
	commit=$(git_site rev-parse --verify --quiet "$target^{commit}") || die "no commit $target"
	target=$commit
	# Only versions that were on the branch of the site
	git_site merge-base --is-ancestor "$target" "origin/$BRANCH" || die "$target isn't on origin/$BRANCH"
	# Only a version that was deployed here before: an old commit could bring back fixed security holes
	awk '{print $4; print $5}' "$HISTORY_DIR/$SITE.history" 2>/dev/null | grep -qxF "$target" \
		|| die "$target was never deployed with gregobase-maint on $SITE (see 'gregobase-maint status $SITE')"
	local old
	old=$(git_site rev-parse HEAD)
	note "rollback $SITE from $old to $target"
	git_site reset --quiet --hard "$target"
	install -d -m 755 "$HISTORY_DIR"
	echo "$(date '+%F %T') $WHO $old $target rollback" >> "$HISTORY_DIR/$SITE.history"
	echo "$SITE is back to $(head_line)"
	echo "The database isn't changed (see 'restore' for that)."
	if [ "$TEST" = 1 ]; then
		echo "NOTE: on a test instance the timer updates the code again within 10 minutes."
	else
		echo "The next 'gregobase-maint update $SITE' brings the latest version back."
	fi
}

cmd_readonly() {
	load_site "$1"
	local mode=${2:-}; shift 2 || true
	case $mode in
		on)
			# Written by the site user: root never writes in a directory that user controls (symlinks)
			printf '%s\n' "$*" | sudo -u "$SITE" tee "$PUBLIC/READONLY" >/dev/null
			note "readonly $SITE on"
			echo "$SITE is read-only$([ $# -gt 0 ] && echo ", message: $*")" ;;
		off)
			sudo -u "$SITE" rm -f "$PUBLIC/READONLY"
			note "readonly $SITE off"
			echo "$SITE accepts edits again" ;;
		*) die "usage: gregobase-maint readonly <site> on [message] | off" ;;
	esac
}

cmd_branch() {
	load_site "$1"
	local branch=$2
	[ "$TEST" = 1 ] || die "$SITE isn't a test instance: its branch is changed by root only"
	if ! [[ $branch =~ ^[A-Za-z0-9][A-Za-z0-9._/-]{0,100}$ ]] || ! git check-ref-format --branch "$branch" >/dev/null 2>&1; then
		die "invalid branch name '$branch'"
	fi
	git_site fetch --quiet --prune origin
	git_site rev-parse --verify --quiet "origin/$branch" >/dev/null || die "no branch $branch on origin"
	note "branch $SITE $BRANCH -> $branch"
	[ "$STATE_FILE" = "/etc/gregobase/sites/$SITE.conf" ] || die "old settings file: run 'gregobase-maint update $SITE' once first"
	sed -i "s|^BRANCH=.*|BRANCH=$branch|" "$STATE_FILE"
	echo "$SITE now follows $branch (it followed $BRANCH)"
	cmd_update "$SITE"
}

cmd_reset() {
	load_site "$1"
	[ "$TEST" = 1 ] || die "$SITE isn't a test instance: its data is never reset"
	[ -x /usr/local/sbin/gregobase-reset ] || die "gregobase-reset isn't installed (it comes with 'gregobase-maint update gregobase')"
	if [ "${2:-}" != --yes ]; then
		echo "This replaces the scores, sources and tags of $SITE by the public dump of gregobase.net, and empties"
		echo "its history and problem reports. The accounts and their API tokens are kept."
		echo "To go on: gregobase-maint reset $SITE --yes"
		exit 1
	fi
	note "reset $SITE"
	/usr/local/sbin/gregobase-reset "$SITE" --yes
}

cmd_backup() {
	load_site "$1"
	note "backup $SITE"
	echo "Backup of $SITE running (several minutes)..."
	if systemctl start "gregobase-backup@$SITE.service"; then
		echo "Backup done."
	else
		journalctl -u "gregobase-backup@$SITE.service" -n 20 --no-pager || true
		die "backup FAILED"
	fi
}

cmd_snapshots() {
	load_site "$1"
	/usr/local/sbin/gregobase-backup "$SITE" snapshots
}

cmd_restore() {
	load_site "$1"
	local repo=${2:-} snapshot=${3:-} confirm=${4:-}
	[[ $repo =~ ^[A-Za-z0-9_-]+$ ]] && [ -f "$REPOS_DIR/$repo.env" ] \
		|| die "repo: one of $(find "$REPOS_DIR" -maxdepth 1 -name '*.env' -printf '%f ' 2>/dev/null | sed 's/\.env / /g')"
	[[ $snapshot =~ ^(latest|[0-9a-f]{8,64})$ ]] || die "snapshot: 'latest' or the ID given by 'gregobase-maint snapshots $SITE'"
	[ "$TEST" = 1 ] && die "$SITE is a test instance: no restore of real data there"
	if [ "$confirm" != --yes ]; then
		echo "This replaces the database $DB and the rendered scores of $SITE by those of backup $snapshot ($repo)."
		echo "The code stays at $(head_line)."
		echo "Changes made since that backup are lost (a dump of the current database is kept first)."
		echo "To go on: gregobase-maint restore $SITE $repo $snapshot --yes"
		exit 1
	fi
	local dumps=/var/backups/gregobase/$SITE safety
	install -d -m 700 "$dumps"
	safety=$dumps/$DB.before-restore-$(date +%F-%H%M%S).sql
	mariadb-dump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
		--databases "$DB" > "$safety"
	echo "Current database saved in $safety"
	note "restore $SITE from $repo $snapshot (current database saved in $safety)"
	/usr/local/sbin/gregobase-restore "$SITE" "$REPOS_DIR/$repo.env" "$snapshot"
}

# New scores from .gabc files (deploy/import-gabc.php), run as the site's user. The files are read as the
# caller (sudo -u $SUDO_USER), so that nobody imports a file they couldn't read themselves.
cmd_import() {
	load_site "$1"; shift
	local args=() files=() f i=0 tmp
	while [ $# -gt 0 ]; do
		case $1 in
			--user) [[ ${2:-} =~ ^[A-Za-z0-9._@-]{1,60}$ ]] || die "--user: a login"; args+=("$1" "$2"); shift 2 ;;
			--source) [[ ${2:-} =~ ^[0-9]{1,6}$ ]] || die "--source: the id of a source"; args+=("$1" "$2"); shift 2 ;;
			--comment|--tags|--agent) [ $# -ge 2 ] || die "$1: a text"; args+=("$1" "$2"); shift 2 ;;
			--page-from-name|--allow-duplicates|--apply) args+=("$1"); shift ;;
			-*) die "unknown option $1 (see deploy/import-gabc.php)" ;;
			*) [[ $1 =~ \.(gabc|zip)$ ]] || die "only .gabc and .zip files: $1"; files+=("$1"); shift ;;
		esac
	done
	[ ${#files[@]} -gt 0 ] || die "no file to import"
	tmp=$(sudo -u "$SITE" mktemp -d "$HOME_DIR/tmp/import.XXXXXX")
	for f in "${files[@]}"; do
		i=$((i + 1))
		sudo -u "$SITE" mkdir "$tmp/$i"
		# shellcheck disable=SC2024 # read as the caller on purpose, written by the site's user
		sudo -u "$WHO" cat -- "$f" | sudo -u "$SITE" tee "$tmp/$i/$(basename -- "$f")" > /dev/null || { sudo -u "$SITE" rm -rf "$tmp"; die "cannot read $f"; }
	done
	note "import $SITE ${args[*]} (${#files[@]} file(s))"
	local status=0
	(cd "$HOME_DIR" && sudo -u "$SITE" env HOME="$HOME_DIR" TMPDIR="$HOME_DIR/tmp" php "$PUBLIC/deploy/import-gabc.php" "${args[@]}" "$tmp"/*/*) || status=$?
	sudo -u "$SITE" rm -rf "$tmp"
	return "$status"
}

cmd_reload() {
	note "reload apache2, php-fpm and the rendering workers"
	apache2ctl configtest || die "Apache settings have an error: not reloaded"
	systemctl reload apache2
	local fpm
	for fpm in $(systemctl list-units --type=service --plain --no-legend 'php*-fpm.service' | awk '{print $1}'); do
		systemctl restart "$fpm" && echo "$fpm restarted"
	done
	local w
	for w in $(systemctl list-units --type=service --plain --no-legend 'gregobase-render@*.service' 'gregobase-pdf@*.service' 'gregobase-quality@*.service' | awk '{print $1}'); do
		systemctl restart "$w" && echo "$w restarted"
	done
	echo "Apache reloaded"
}

cmd_logs() {
	load_site "$1"
	local n=${2:-50}
	[[ $n =~ ^[0-9]{1,5}$ ]] || die "lines: a number"
	local f
	for f in /var/log/apache2/*error.log /var/log/php*-fpm.log; do
		[ -f "$f" ] || continue
		echo "==== $f"; tail -n "$n" "$f"
	done
	echo "==== journal of gregobase-*@$SITE"
	journalctl -u "gregobase-update@$SITE.service" -u "gregobase-backup@$SITE.service" -u "gregobase-render@$SITE.service" -u "gregobase-pdf@$SITE.service" -u "gregobase-quality@$SITE.service" \
		-u "gregobase-export@$SITE.service" -u "gregobase-reset@$SITE.service" -n "$n" --no-pager || true
}

CMD=${1:-}
[ $# -gt 0 ] && shift
case $CMD in
	status|update|backup|snapshots) [ $# -eq 1 ] || usage 1; "cmd_$CMD" "$1" ;;
	branch) [ $# -eq 2 ] || usage 1; cmd_branch "$@" ;;
	reset) [ $# -ge 1 ] && [ $# -le 2 ] || usage 1; cmd_reset "$@" ;;
	rollback) [ $# -ge 1 ] && [ $# -le 2 ] || usage 1; cmd_rollback "$@" ;;
	readonly) [ $# -ge 2 ] || usage 1; cmd_readonly "$@" ;;
	restore) [ $# -ge 3 ] && [ $# -le 4 ] || usage 1; cmd_restore "$@" ;;
	logs) [ $# -ge 1 ] && [ $# -le 2 ] || usage 1; cmd_logs "$@" ;;
	reload) [ $# -eq 0 ] || usage 1; cmd_reload ;;
	import) [ $# -ge 2 ] || usage 1; cmd_import "$@" ;;
	-h|--help|help|'') usage ;;
	*) echo "Unknown command: $CMD" >&2; usage 1 ;;
esac
