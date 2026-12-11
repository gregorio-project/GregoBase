#!/bin/bash
# Update a GregoBase installation from its git branch (the test instance runs it every 10 minutes).
#
#   sudo deploy/update.sh gregobase-test
#
# The branch is BRANCH= in /srv/www/<site>/.gregobase-install: change it there to test another branch,
# e.g. the branch of a pull request. Local changes to versioned files are discarded; include/config.php,
# WordPress and the rendered scores aren't versioned and are kept.
set -euo pipefail

SITE=${1:?usage: update.sh <site>}
HOME_DIR=/srv/www/$SITE
PUBLIC=$HOME_DIR/public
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
git_site checkout --quiet -B "$BRANCH" "origin/$BRANCH"
git_site reset --quiet --hard "origin/$BRANCH"
echo "$SITE updated to $BRANCH $(git_site log -1 --format='%h %s')"
