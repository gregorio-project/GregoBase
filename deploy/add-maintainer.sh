#!/bin/bash
# Give a co-administrator the access needed to maintain GregoBase on this server, without full root.
#
#   sudo deploy/add-maintainer.sh LOGIN --github GITHUB_LOGIN       SSH keys published on GitHub
#   sudo deploy/add-maintainer.sh LOGIN --key-file their_key.pub    or --key 'ssh-ed25519 AAAA... comment'
#   sudo deploy/add-maintainer.sh --remove LOGIN [--purge]          take the access back
#   sudo deploy/add-maintainer.sh --list
#
# Gives: an SSH account (keys only, no password), the command gregobase-maint through sudo (update,
# rollback, read-only mode, backup, restore, reload, logs: see deploy/maint.sh), the group adm
# (system logs), and a MariaDB account on the databases of the GregoBase sites of this server.
# Not given: root, the restic password and the keys of the backup storage.
# Can be run again (to add a key, change --db-read-only...). See deploy/MAINTENANCE.fr.md.
set -euo pipefail

GROUP=gregobase-maint
SUDOERS=/etc/sudoers.d/gregobase-maint
WRAPPER=/usr/local/sbin/gregobase-maint
HERE=$(cd "$(dirname "$0")" && pwd)

LOGIN='' ACTION=add PURGE=0 DB_ACCESS=write NEW_DB_PASSWORD=0
KEYS=()

usage() {
	sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'
	cat <<USAGE

Options:
  --github NAME        add the public SSH keys of github.com/NAME (repeatable)
  --key 'KEY'          add a public SSH key (repeatable)
  --key-file FILE      add the public SSH keys of a file (repeatable)
  --db-read-only       MariaDB: SELECT only (default: all rights on the GregoBase databases)
  --no-db              no MariaDB account (an existing one is removed)
  --new-db-password    MariaDB: give a new password (written in ~LOGIN/.my.cnf)
  --remove LOGIN       take every access back: SSH keys, sudo, adm, MariaDB; the account is expired
  --purge              with --remove: also delete the account and its home directory
  --list               list the maintainers
USAGE
	exit "${1:-0}"
}
die() { echo "add-maintainer: $*" >&2; exit 1; }
log() { printf '\n\033[1m== %s\033[0m\n' "$*"; }

add_key_lines() { # lines of public keys on stdin, from $1
	local line n=0
	while IFS= read -r line; do
		line=${line%$'\r'}
		[[ -z $line || $line == \#* ]] && continue
		ssh-keygen -l -f <(printf '%s\n' "$line") >/dev/null 2>&1 || die "not a public SSH key ($1): ${line:0:40}..."
		[[ $line =~ ^(ssh-|ecdsa-|sk-) ]] || die "options before the key aren't accepted ($1)"
		KEYS+=("$line"); n=$((n + 1))
	done
	[ $n -gt 0 ] || die "no key in $1"
}

while [ $# -gt 0 ]; do
	case $1 in
		--github)
			[[ ${2:-} =~ ^[A-Za-z0-9-]{1,39}$ ]] || die "--github: a GitHub login"
			gh_keys=$(curl -fsSL "https://github.com/$2.keys") || die "could not fetch https://github.com/$2.keys"
			add_key_lines "github.com/$2" <<< "$gh_keys"; shift ;;
		--key) add_key_lines "--key" <<< "${2:?--key KEY}"; shift ;;
		--key-file) [ -f "${2:-}" ] || die "--key-file: no file ${2:-}"; add_key_lines "file ${2##*/}" < "$2"; shift ;;
		--db-read-only) DB_ACCESS='read' ;;
		--no-db) DB_ACCESS=none ;;
		--new-db-password) NEW_DB_PASSWORD=1 ;;
		--remove) ACTION=remove; LOGIN=${2:?--remove LOGIN}; shift ;;
		--purge) PURGE=1 ;;
		--list) ACTION=list ;;
		-h|--help) usage ;;
		-*) echo "Unknown option: $1" >&2; usage 1 ;;
		*) [ -z "$LOGIN" ] || usage 1; LOGIN=$1 ;;
	esac
	shift
done

[ "$(id -u)" = 0 ] || die "run as root (sudo)"

# The GregoBase sites of this server and their databases (state files written by install.sh)
SITE_DBS=()      # "db:rights"
for state in /etc/gregobase/sites/*.conf /srv/www/*/.gregobase-install; do
	[ -f "$state" ] && [ ! -L "$state" ] && [ "$(stat -c %u "$state")" = 0 ] || continue
	# the old file of a site whose settings were moved to /etc/gregobase/sites
	[[ $state == /srv/www/* ]] && [ -f "/etc/gregobase/sites/$(basename "$(dirname "$state")").conf" ] && continue
	db=$(sed -n 's/^DB=//p' "$state"); db_wp=$(sed -n 's/^DB_WP=//p' "$state")
	[[ $db =~ ^[A-Za-z0-9_]*$ && $db_wp =~ ^[A-Za-z0-9_]*$ ]] || { echo "$state: invalid database name" >&2; continue; }
	[ -n "$db" ] && SITE_DBS+=("$db:main")
	[ -n "$db_wp" ] && SITE_DBS+=("$db_wp:old")     # former WordPress database: read only
done
have_db() { command -v mariadb >/dev/null && mariadb -e 'SELECT 1' >/dev/null 2>&1; }
sql_quote() { printf '%s' "$1" | sed "s/'/''/g"; }
# In GRANT, _ and % of a database name are wildcards
db_pattern() { printf '%s' "$1" | sed -e 's/[_%]/\\&/g'; }

maintainers() { getent group "$GROUP" | cut -d: -f4 | tr ',' ' '; }

if [ "$ACTION" = list ]; then
	echo "Maintainers (group $GROUP): $(maintainers)"
	for u in $(maintainers); do
		home=$(getent passwd "$u" | cut -d: -f6)
		keys=$(grep -c '^[^#]' "$home/.ssh/authorized_keys" 2>/dev/null || true)
		echo "  $u: ${keys:-0} SSH key(s), expires: $(chage -l "$u" | sed -n 's/^Account expires[[:space:]]*:[[:space:]]*//p')"
	done
	if have_db; then
		echo "MariaDB accounts of the maintainers:"
		for u in $(maintainers); do
			mariadb -N -e "SELECT CONCAT('  ', User, '@', Host) FROM mysql.user WHERE User='$(sql_quote "$u")'"
		done
	fi
	exit 0
fi

[[ $LOGIN =~ ^[a-z][a-z0-9_-]{0,31}$ ]] || die "LOGIN: lowercase letters, digits, - and _ (got '${LOGIN}')"

# ---------------------------------------------------------------- remove
if [ "$ACTION" = remove ]; then
	id "$LOGIN" >/dev/null 2>&1 || die "no account $LOGIN"
	log "Removing the access of $LOGIN"
	gpasswd -d "$LOGIN" "$GROUP" >/dev/null 2>&1 && echo "sudo gregobase-maint: removed" || true
	gpasswd -d "$LOGIN" adm >/dev/null 2>&1 && echo "group adm: removed" || true
	home=$(getent passwd "$LOGIN" | cut -d: -f6)
	if [ -f "$home/.ssh/authorized_keys" ]; then
		mv "$home/.ssh/authorized_keys" "$home/.ssh/authorized_keys.removed-$(date +%F)"
		echo "SSH keys: removed (kept in $home/.ssh/authorized_keys.removed-$(date +%F))"
	fi
	usermod --expiredate 1 "$LOGIN"
	if have_db; then
		for host in localhost 127.0.0.1; do
			mariadb -e "DROP USER IF EXISTS '$(sql_quote "$LOGIN")'@'$host'"
		done
		echo "MariaDB account: removed"
	fi
	loginctl terminate-user "$LOGIN" 2>/dev/null || pkill -KILL -u "$LOGIN" 2>/dev/null || true
	if [ $PURGE = 1 ]; then
		userdel --remove "$LOGIN" && echo "Account and home directory deleted"
	else
		echo "Account $LOGIN expired (kept: run this script again without --remove to give the access back)"
	fi
	exit 0
fi

# ---------------------------------------------------------------- add
# Checked before anything is changed: an account of the system, or no key (nobody could log in)
if id "$LOGIN" >/dev/null 2>&1 && [ "$(id -u "$LOGIN")" -lt 1000 ]; then die "$LOGIN is a system account"; fi
if [ ${#KEYS[@]} = 0 ]; then
	home=$(getent passwd "$LOGIN" | cut -d: -f6 || true)
	if [ -z "$home" ] || ! grep -q '^[^#]' "$home/.ssh/authorized_keys" 2>/dev/null; then
		die "$LOGIN has no SSH key yet: give --github, --key or --key-file"
	fi
fi
log "Command gregobase-maint and its sudo rule"
[ -f "$HERE/maint.sh" ] || die "$HERE/maint.sh is missing"
install -m 755 -o root -g root "$HERE/maint.sh" "$WRAPPER"
getent group "$GROUP" >/dev/null || groupadd --system "$GROUP"
TMP_SUDOERS=$(mktemp)
trap 'rm -f "$TMP_SUDOERS"' EXIT
cat > "$TMP_SUDOERS" <<SUDO
# Written by deploy/add-maintainer.sh: the GregoBase maintainers may run gregobase-maint as root, and nothing else
%$GROUP ALL=(root) NOPASSWD: $WRAPPER
SUDO
visudo -cqf "$TMP_SUDOERS" || die "sudo rule refused by visudo"
install -m 440 -o root -g root "$TMP_SUDOERS" "$SUDOERS"
echo "$SUDOERS: %$GROUP may run $WRAPPER"

log "Account $LOGIN"
if id "$LOGIN" >/dev/null 2>&1; then
	usermod --expiredate '' "$LOGIN"     # given back after a --remove
	echo "Account already there: kept"
else
	useradd --create-home --shell /bin/bash --user-group --comment "GregoBase maintainer" "$LOGIN"
	echo "Account created"
fi
# No password: '*' and not '!', which some sshd settings take for a locked account and refuse even with a key
case $(getent shadow "$LOGIN" | cut -d: -f2) in '!'|'!!'|'!*') usermod -p '*' "$LOGIN" ;; esac
usermod -a -G "$GROUP,adm" "$LOGIN"
echo "Groups: $(id -nG "$LOGIN")"

HOME_U=$(getent passwd "$LOGIN" | cut -d: -f6)
install -d -o "$LOGIN" -g "$LOGIN" -m 700 "$HOME_U/.ssh"
AK=$HOME_U/.ssh/authorized_keys
touch "$AK"; chown "$LOGIN:$LOGIN" "$AK"; chmod 600 "$AK"
added=0
for k in "${KEYS[@]}"; do
	# The same key (type and data) is only added once, whatever its comment
	kd=$(awk '{print $1" "$2}' <<< "$k")
	if awk '{print $1" "$2}' "$AK" | grep -qxF "$kd"; then continue; fi
	printf '%s\n' "$k" >> "$AK"; added=$((added + 1))
done
total=$(grep -c '^[^#]' "$AK" || true)
echo "SSH keys: $added added, ${total:-0} in all"

log "MariaDB"
if ! have_db; then
	echo "(no MariaDB reachable as root: skipped)"
elif [ ${#SITE_DBS[@]} = 0 ]; then
	echo "(no GregoBase site on this server: skipped)"
elif [ "$DB_ACCESS" = none ]; then
	for host in localhost 127.0.0.1; do mariadb -e "DROP USER IF EXISTS '$(sql_quote "$LOGIN")'@'$host'"; done
	echo "No MariaDB account"
else
	Q=$(sql_quote "$LOGIN")
	EXISTS=$(mariadb -N -e "SELECT COUNT(*) FROM mysql.user WHERE User='$Q' AND Host='localhost'")
	MYCNF=$HOME_U/.my.cnf
	if [ "$EXISTS" = 0 ] || [ $NEW_DB_PASSWORD = 1 ] || [ ! -f "$MYCNF" ]; then
		PW=$(head -c 24 /dev/urandom | base64 | tr -d '/+=' | head -c 24)
		# Through SSH: by the unix socket (no password) or with the password (tunnel, graphical tools)
		mariadb -e "CREATE OR REPLACE USER '$Q'@'localhost' IDENTIFIED VIA unix_socket OR mysql_native_password USING PASSWORD('$PW');
			CREATE OR REPLACE USER '$Q'@'127.0.0.1' IDENTIFIED BY '$PW';"
		umask 077
		printf '[client]\nuser=%s\npassword=%s\n' "$LOGIN" "$PW" > "$MYCNF"
		chown "$LOGIN:$LOGIN" "$MYCNF"; chmod 600 "$MYCNF"
		echo "Password written in $MYCNF (readable by $LOGIN only)"
	fi
	for host in localhost 127.0.0.1; do
		mariadb -e "REVOKE ALL PRIVILEGES, GRANT OPTION FROM '$Q'@'$host'"
		for entry in "${SITE_DBS[@]}"; do
			db=${entry%%:*}; kind=${entry##*:}
			rights=SELECT
			[ "$DB_ACCESS" = write ] && [ "$kind" = main ] && rights="ALL PRIVILEGES"
			mariadb -e "GRANT $rights ON \`$(db_pattern "$db")\`.* TO '$Q'@'$host'"
		done
	done
	for entry in "${SITE_DBS[@]}"; do
		db=${entry%%:*}; kind=${entry##*:}
		if [ "$DB_ACCESS" = write ] && [ "$kind" = main ]; then echo "  $db: all rights"; else echo "  $db: read only"; fi
	done
fi

log "Done"
cat <<DONE
$LOGIN can now:
  ssh $LOGIN@$(hostname -f)
  gregobase-maint help            (update, rollback, readonly, backup, restore, reload, logs)
  mariadb <database>              (no password over SSH)
  journalctl, /var/log/apache2    (group adm)
Take the access back: sudo $0 --remove $LOGIN
DONE
