#!/bin/bash
# Update a GregoBase installation from its git branch (the test instance runs it every 10 minutes).
#
#   sudo deploy/update.sh gregobase-test
#
# The branch is BRANCH= in /srv/www/<site>/.gregobase-install: change it there to test another branch,
# e.g. the branch of a pull request. Local changes to versioned files are discarded; include/config.php,
# the rendered scores and the archive of the former site aren't versioned and are kept.
# After the update, deploy/migrate.php brings the database up to date.
#
# Leaving WordPress (phase 1 of the modernisation), done once by the first update to a version without it:
# the WordPress files are moved to /srv/www/<site>/wordpress-retired (wp-content/uploads stays in place),
# the contributors' accounts are copied from the WordPress database (which is kept, not modified) and
# the blog is archived. To go back: restore these files and deploy the previous commit.
set -euo pipefail

SITE=${1:?usage: update.sh <site>}
HOME_DIR=/srv/www/$SITE
PUBLIC=$HOME_DIR/public
DB_WP=
WP_PREFIX=
TEST=0
# shellcheck source=/dev/null
. "$HOME_DIR/.gregobase-install"
git_site() { sudo -u "$SITE" -H git -C "$PUBLIC" "$@"; }

git_site fetch --quiet --prune origin
NEW=$(git_site rev-parse --verify --quiet "origin/$BRANCH") || { echo "No branch $BRANCH on origin" >&2; exit 1; }
OLD=$(git_site rev-parse HEAD)
CURRENT=$(git_site rev-parse --abbrev-ref HEAD)
if [ "$NEW" = "$OLD" ] && [ "$CURRENT" = "$BRANCH" ]; then
	exit 0
fi

# ---------------------------------------------------------------- leaving WordPress (once)
RETIRED=$HOME_DIR/wordpress-retired
if [ -f "$PUBLIC/wp-includes/version.php" ] && git_site cat-file -e "$NEW:include/auth.php" 2>/dev/null; then
	echo "Leaving WordPress: its files go to $RETIRED"
	if [ -z "$WP_PREFIX" ] && [ -f "$PUBLIC/wp-config.php" ]; then
		WP_PREFIX=$(sed -n "s/^[[:space:]]*\$table_prefix[[:space:]]*=[[:space:]]*['\"]\([A-Za-z0-9_]*\)['\"].*/\1/p" "$PUBLIC/wp-config.php" | head -1)
	fi
	install -d -o "$SITE" -g "$SITE" -m 750 "$RETIRED" "$RETIRED/wp-content"
	shopt -s nullglob
	for f in "$PUBLIC"/wp-*.php "$PUBLIC"/index.php "$PUBLIC"/xmlrpc.php "$PUBLIC"/license.txt "$PUBLIC"/readme.html \
			"$PUBLIC"/wp-admin "$PUBLIC"/wp-includes; do
		mv "$f" "$RETIRED/"
	done
	for f in "$PUBLIC"/wp-content/*; do
		[ "$(basename "$f")" = uploads ] || mv "$f" "$RETIRED/wp-content/"
	done
	shopt -u nullglob
	echo "WP_PREFIX=${WP_PREFIX:-wp_}" > "$RETIRED/wordpress.env"
	if [ -f "$PUBLIC/.htaccess" ] && grep -q "BEGIN WordPress" "$PUBLIC/.htaccess"; then
		echo "NOTE: $PUBLIC/.htaccess has WordPress rules: check it"
	fi
fi
[ -z "$WP_PREFIX" ] && [ -f "$RETIRED/wordpress.env" ] && WP_PREFIX=$(sed -n 's/^WP_PREFIX=//p' "$RETIRED/wordpress.env")

git_site checkout --quiet -B "$BRANCH" "origin/$BRANCH"
git_site reset --quiet --hard "origin/$BRANCH"
echo "$SITE updated to $BRANCH $(git_site log -1 --format='%h %s')"

# ---------------------------------------------------------------- database and files
if [ -f "$PUBLIC/deploy/migrate.php" ]; then
	# Sessions of the site (include/auth.php): not in the shared directory cleaned every 24 minutes
	install -d -o "$SITE" -g "$SITE" -m 700 "$HOME_DIR/sessions"
	ARGS=(--root --quiet)
	if [ -n "$DB_WP" ]; then
		ARGS=(--root --wp-db "$DB_WP" --wp-prefix "${WP_PREFIX:-wp_}")
		[ "$TEST" = 1 ] && ARGS+=(--all-accounts)
	fi
	php "$PUBLIC/deploy/migrate.php" "${ARGS[@]}"
	[ -d "$PUBLIC/archive" ] && chown -R "$SITE:$SITE" "$PUBLIC/archive"
	grep -q "GB_MAIL_FROM" "$PUBLIC/include/config.php" \
		|| echo "NOTE: no GB_MAIL_FROM in include/config.php: registration and password e-mails can't be sent (deploy/README.md)"
fi
