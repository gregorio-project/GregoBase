#!/bin/bash
# Update a GregoBase installation from its git branch (the test instance runs it every 10 minutes).
#
#   sudo deploy/update.sh gregobase-test
#
# The branch is BRANCH= in /etc/gregobase/sites/<site>.conf: change it there to test another branch,
# e.g. the branch of a pull request. Local changes to versioned files are discarded; include/config.php,
# and the rendered scores aren't versioned and are kept.
# After the update, deploy/migrate.php brings the database up to date, and the nightly export of the
# open data (deploy/export.php, gregobase-export@<site>.timer) is set up if it isn't there yet.
# So is the rendering worker (deploy/render-worker.php, gregobase-render@<site>), restarted after an update,
# and the PDF worker (deploy/pdf-worker.php, gregobase-pdf@<site>), and the data quality worker
# (deploy/quality-worker.php, gregobase-quality@<site>).
#
# Root never runs code from the site's checkout, which the site's user (that is, PHP) can change:
# migrate.php and the installed scripts come from root's own copy of the repository
# (/var/lib/gregobase/src.git), at the same commit. The settings of the site used to be in
# /srv/www/<site>/.gregobase-install, in the site's home: they are moved to /etc/gregobase/sites.
#
# Leaving WordPress (phase 1 of the modernisation), done once by the first update to a version without it:
# the WordPress files are moved to /srv/www/<site>/wordpress-retired (with wp-content: the Summary of GABC is now in docs/),
# and the contributors' accounts are copied from the WordPress database (which is kept, not modified). To go back: restore these files and deploy the previous commit.
set -euo pipefail
cd /

SITE=${1:?usage: update.sh <site>}
[[ $SITE =~ ^[a-z][a-z0-9-]{1,30}$ ]] || { echo "invalid site name" >&2; exit 1; }
HOME_DIR=/srv/www/$SITE
PUBLIC=$HOME_DIR/public
DEFAULT_REPO=https://github.com/gregorio-project/gregobase.git
MIRROR=/var/lib/gregobase/src.git
STATE_DIR=/etc/gregobase/sites
DOMAIN='' BRANCH='' DB='' DB_WP='' WP_PREFIX='' TEST=0 REPO='' ALIASES='' REDIRECT_FROM=''

# ---------------------------------------------------------------- settings (same functions in install.sh)
# Parsed, never sourced: only known keys, with checked values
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
write_state() {
	install -d -m 755 /etc/gregobase "$STATE_DIR"
	cat > "$STATE_DIR/$SITE.conf.new" <<STATE
# Settings of GregoBase $SITE, read by update.sh, backup.sh, restore.sh and gregobase-maint
SITE=$SITE
DOMAIN=$DOMAIN
BRANCH=$BRANCH
DB=$DB
DB_WP=$DB_WP
TEST=$TEST
REPO=${REPO:-$DEFAULT_REPO}
ALIASES=$ALIASES
REDIRECT_FROM=$REDIRECT_FROM
STATE
	[ -n "$WP_PREFIX" ] && echo "WP_PREFIX=$WP_PREFIX" >> "$STATE_DIR/$SITE.conf.new"
	chmod 644 "$STATE_DIR/$SITE.conf.new"
	mv "$STATE_DIR/$SITE.conf.new" "$STATE_DIR/$SITE.conf"
}
# Root's own copy of the repository: what root runs never comes from the site's checkout
mirror_fetch() {
	if [ ! -d "$MIRROR" ]; then
		install -d -m 755 /var/lib/gregobase
		git clone --quiet --bare "$REPO" "$MIRROR"
	fi
	git --git-dir="$MIRROR" fetch --quiet --prune "$REPO" '+refs/heads/*:refs/heads/*'
}
# deploy/ of a commit, in /var/lib/gregobase/run/<site>, with an include/config.php that only names the database
export_deploy() {
	RUN=/var/lib/gregobase/run/$SITE
	rm -rf "$RUN"
	install -d -m 700 "$RUN" "$RUN/include"
	git --git-dir="$MIRROR" archive "$1" deploy | tar -x -C "$RUN"
	printf "<?php\ndefine('DATABASE', '%s');\n" "$DB" > "$RUN/include/config.php"
}

if [ ! -f "$STATE_DIR/$SITE.conf" ]; then
	read_state "$SITE"
	write_state
	echo "Settings of $SITE moved to $STATE_DIR/$SITE.conf"
fi
read_state "$SITE"
REPO=${REPO:-$DEFAULT_REPO}
# One at a time, never during a reset of the data (deploy/reset.sh takes the same lock)
install -d -m 755 /run/lock
exec 9> "/run/lock/gregobase-$SITE.lock"
flock -w 1800 9 || { echo "$SITE is busy (update or reset running)" >&2; exit 1; }
as_site() { sudo -u "$SITE" -H "$@"; }
git_site() { as_site git -C "$PUBLIC" "$@"; }
# The WordPress table prefix used to be in wordpress-retired/wordpress.env
if [ -n "$DB_WP" ] && [ -z "$WP_PREFIX" ] && [ -f "$HOME_DIR/wordpress-retired/wordpress.env" ]; then
	WP_PREFIX=$(as_site sed -n 's/^WP_PREFIX=//p' "$HOME_DIR/wordpress-retired/wordpress.env" | head -1)
	[[ $WP_PREFIX =~ ^[A-Za-z0-9_]+$ ]] && write_state || WP_PREFIX=''
fi

# Production only (the branch of a test instance can be changed by the maintainers): install the scripts
# of the deployed commit (gregobase-update and gregobase-reset always, the others if already installed),
# and remove the old settings files once the scripts that read them are replaced
install_tools() {
	[ "$TEST" = 1 ] && return 0
	local f name
	for f in update reset backup restore maint; do
		name=gregobase-$f
		case $f in update|reset) ;; *) [ -f "/usr/local/sbin/$name" ] || continue ;; esac
		[ -f "$RUN/deploy/$f.sh" ] || continue
		cmp -s "$RUN/deploy/$f.sh" "/usr/local/sbin/$name" || install -m 755 "$RUN/deploy/$f.sh" "/usr/local/sbin/$name"
	done
	for f in "$STATE_DIR"/*.conf; do
		name=$(basename "$f" .conf)
		[ -f "/srv/www/$name/.gregobase-install" ] || continue
		rm -f "/srv/www/$name/.gregobase-install"
		echo "Removed /srv/www/$name/.gregobase-install (now $f)"
	done
}

# Nightly export of the open data (phase 2), set up once with install.sh --export-only, from root's copy.
# Also checked when there is nothing to update: the first update to a version that has it may be
# run by the former copy of this script.
ensure_export() {
	if [ -f "$RUN/deploy/export.php" ] && [ -f "$RUN/deploy/install.sh" ] && [ -d /run/systemd/system ] \
			&& ! systemctl -q is-enabled "gregobase-export@$SITE.timer" 2>/dev/null; then
		bash "$RUN/deploy/install.sh" --site "$SITE" --domain "$DOMAIN" --export-only
	fi
}

# Rendering worker (phase 3), set up once with install.sh --render-only, from root's copy.
# After an update, restarted so that it runs the new code.
ensure_render() {
	[ -f "$RUN/deploy/install.sh" ] && grep -q -- --render-only "$RUN/deploy/install.sh" && [ -d /run/systemd/system ] || return 0
	[ -f "$PUBLIC/deploy/render-worker.php" ] || return 0
	if ! systemctl -q is-enabled "gregobase-render@$SITE.service" 2>/dev/null; then
		bash "$RUN/deploy/install.sh" --site "$SITE" --domain "$DOMAIN" --render-only
	elif [ "${1:-}" = restart ]; then
		systemctl restart "gregobase-render@$SITE.service"
	fi
}

# PDF worker (page images of the sources), set up once with install.sh --pdf-only, restarted after an update
ensure_pdf() {
	[ -f "$RUN/deploy/install.sh" ] && grep -q -- --pdf-only "$RUN/deploy/install.sh" && [ -d /run/systemd/system ] || return 0
	[ -f "$PUBLIC/deploy/pdf-worker.php" ] || return 0
	if ! systemctl -q is-enabled "gregobase-pdf@$SITE.service" 2>/dev/null; then
		bash "$RUN/deploy/install.sh" --site "$SITE" --domain "$DOMAIN" --pdf-only
	elif [ "${1:-}" = restart ]; then
		systemctl restart "gregobase-pdf@$SITE.service"
	fi
}

# Data quality worker (refreshes of /data-quality), set up once with install.sh --quality-only, restarted after an update
ensure_quality() {
	[ -f "$RUN/deploy/install.sh" ] && grep -q -- --quality-only "$RUN/deploy/install.sh" && [ -d /run/systemd/system ] || return 0
	[ -f "$PUBLIC/deploy/quality-worker.php" ] || return 0
	if ! systemctl -q is-enabled "gregobase-quality@$SITE.service" 2>/dev/null; then
		bash "$RUN/deploy/install.sh" --site "$SITE" --domain "$DOMAIN" --quality-only
	elif [ "${1:-}" = restart ]; then
		systemctl restart "gregobase-quality@$SITE.service"
	fi
}

# The rendering used to hide public/ only, not the sessions and .msmtprc next to it (see README.md)
check_wrapper() {
	if as_site grep -Eq "^[^/#]*--tmpfs '\.escapeshellarg\(dirname\(__DIR__\)\)" "$PUBLIC/include/config.php"; then
		echo "WARNING: GB_TEX_WRAPPER in include/config.php must hide the whole directory of the site: replace --tmpfs '.escapeshellarg(dirname(__DIR__)) with --tmpfs '.escapeshellarg(dirname(__DIR__, 2))"
	fi
}

mirror_fetch
NEW=$(git --git-dir="$MIRROR" rev-parse --verify --quiet "refs/heads/$BRANCH^{commit}") \
	|| { echo "No branch $BRANCH in $REPO" >&2; exit 1; }
git_site fetch --quiet --prune origin
git_site cat-file -e "$NEW^{commit}" 2>/dev/null \
	|| { echo "The checkout of $SITE doesn't have $NEW: is its origin $REPO?" >&2; exit 1; }
OLD=$(git_site rev-parse HEAD)
CURRENT=$(git_site rev-parse --abbrev-ref HEAD)
if [ "$NEW" = "$OLD" ] && [ "$CURRENT" = "$BRANCH" ]; then
	export_deploy "$NEW"
	check_wrapper
	install_tools
	ensure_export
	ensure_render
	ensure_pdf
	ensure_quality
	exit 0
fi

# ---------------------------------------------------------------- leaving WordPress (once)
# Done by the site's user: root never moves files in directories that user controls
RETIRED=$HOME_DIR/wordpress-retired
if [ -f "$PUBLIC/wp-includes/version.php" ] && git_site cat-file -e "$NEW:include/auth.php" 2>/dev/null; then
	echo "Leaving WordPress: its files go to $RETIRED"
	if [ -z "$WP_PREFIX" ] && [ -f "$PUBLIC/wp-config.php" ]; then
		WP_PREFIX=$(as_site sed -n "s/^[[:space:]]*\$table_prefix[[:space:]]*=[[:space:]]*['\"]\([A-Za-z0-9_]*\)['\"].*/\1/p" "$PUBLIC/wp-config.php" | head -1)
	fi
	as_site install -d -m 750 "$RETIRED" "$RETIRED/wp-content"
	retire() { # file or directory, destination directory (an interrupted run can be run again)
		[ -e "$1" ] || return 0
		if [ -e "$2/$(basename "$1")" ]; then echo "NOTE: $2/$(basename "$1") already exists, $1 left in place"; return 0; fi
		as_site mv "$1" "$2/"
	}
	shopt -s nullglob
	for f in "$PUBLIC"/wp-*.php "$PUBLIC"/index.php "$PUBLIC"/xmlrpc.php "$PUBLIC"/license.txt "$PUBLIC"/readme.html \
			"$PUBLIC"/wp-admin "$PUBLIC"/wp-includes; do
		retire "$f" "$RETIRED"
	done
	for f in "$PUBLIC"/wp-content/*; do
		retire "$f" "$RETIRED/wp-content"
	done
	as_site rmdir "$PUBLIC/wp-content" 2>/dev/null || true
	shopt -u nullglob
	[[ ${WP_PREFIX:-wp_} =~ ^[A-Za-z0-9_]+$ ]] || WP_PREFIX=wp_
	WP_PREFIX=${WP_PREFIX:-wp_}
	write_state     # the prefix is kept with the settings
	if [ -f "$PUBLIC/.htaccess" ] && grep -q "BEGIN WordPress" "$PUBLIC/.htaccess"; then
		echo "NOTE: $PUBLIC/.htaccess has WordPress rules: check it"
	fi
fi

# The site's .htaccess is versioned (single entry point, phase 3): an untracked one (WordPress rules) is kept aside
if [ -f "$PUBLIC/.htaccess" ] && git_site cat-file -e "$NEW:.htaccess" 2>/dev/null \
		&& ! git_site ls-files --error-unmatch .htaccess >/dev/null 2>&1; then
	as_site mv "$PUBLIC/.htaccess" "$PUBLIC/.htaccess.before-$(date +%Y%m%d%H%M%S)"
	echo "NOTE: the former .htaccess was renamed $PUBLIC/.htaccess.before-*"
fi
git_site checkout --quiet -B "$BRANCH" "$NEW"
git_site reset --quiet --hard "$NEW"
echo "$SITE updated to $BRANCH $(git_site log -1 --format='%h %s')"

# ---------------------------------------------------------------- database and files
export_deploy "$NEW"
if [ -f "$RUN/deploy/migrate.php" ]; then
	# Sessions of the site (include/auth.php): not in the shared directory cleaned every 24 minutes
	as_site install -d -m 700 "$HOME_DIR/sessions"
	ARGS=(--root --quiet)
	if [ -n "$DB_WP" ]; then
		ARGS=(--root --wp-db "$DB_WP" --wp-prefix "${WP_PREFIX:-wp_}")
		[ "$TEST" = 1 ] && ARGS+=(--all-accounts)
	fi
	php "$RUN/deploy/migrate.php" "${ARGS[@]}"
	# The define() of install.sh's config.php is commented out: only an active one counts
	as_site grep -Eq "^[[:space:]]*define\([[:space:]]*['\"]GB_MAIL_FROM['\"][[:space:]]*,[[:space:]]*['\"][^'\"]" "$PUBLIC/include/config.php" \
		|| echo "WARNING: no GB_MAIL_FROM in include/config.php: registration and password e-mails can't be sent, the pages say so (deploy/README.md)"
	if [ "$(readlink -f /usr/sbin/sendmail 2>/dev/null)" = /usr/bin/msmtp ] && [ ! -f "$HOME_DIR/.msmtprc" ]; then
		echo "WARNING: no $HOME_DIR/.msmtprc: msmtp can't send the site's e-mails (deploy/README.md)"
	fi
fi

check_wrapper
install_tools
ensure_export
ensure_render restart
ensure_pdf restart
ensure_quality restart
