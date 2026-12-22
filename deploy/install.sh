#!/bin/bash
# Install GregoBase on Ubuntu (26.04, also works on 24.04): production, test instance or new server.
#
#   sudo deploy/install.sh --site gregobase-test --domain test.gregobase.net --branch master \
#        --data public --test --tls
#
# The script can be run again: what is already in place is kept (database, config.php, accounts).
# It never touches another site of the server. See deploy/README.md.
set -euo pipefail

REPO_URL=https://github.com/gregorio-project/gregobase.git
REPO_SET=0
SITE=
DOMAIN=
ALIASES=()
ALIASES_SET=0
REDIRECTS=()
REDIRECTS_SET=0
BRANCH=master
BRANCH_SET=0
DATA=public          # public: the nightly public dump of the site, empty: structure only, none: nothing (restore a backup)
DUMP_URL=https://gregobase.net/downloads/gregobase.sql.gz
TEST=0
TLS=0
BACKUP=0
BACKUP_ONLY=0
EXPORT_ONLY=0
RENDER_ONLY=0
PDF_ONLY=0
QUALITY_ONLY=0
WEB_ONLY=0
RESET_DAILY=0
DB=
DB_WP=
SKIP_TEX=0
GREGORIO_VERSION=${GREGORIO_VERSION:-6.2.0}
WWW_ROOT=/srv/www

SELF=$(readlink -f "$0")
usage() {
	sed -n '2,8p' "$SELF" | sed 's/^# \{0,1\}//'
	cat <<USAGE

Options:
  --site NAME            system user, database and file names (required), e.g. gregobase or gregobase-test
  --domain NAME          address of the site, Apache ServerName (required)
  --alias NAME           extra name that serves the site too (repeatable)
  --redirect-from NAME   name that redirects to https://<domain>/ with the same path (repeatable), e.g. the
                         former address of the site: when --domain changes, the former one is added by itself
  --branch NAME          git branch to deploy (default: master)
  --repo URL             git repository (default: $REPO_URL)
  --data public|empty|none
                         public: import the public dump of the site (default, see --dump-url); empty: tables only;
                         none: no data, to restore a backup afterwards with deploy/restore.sh
  --dump-url URL         public dump to import (default: $DUMP_URL)
  --test                 test instance: banner, noindex, test accounts, automatic update from the branch
  --reset-daily          test instance: back to the public dump every night (deploy/reset.sh, keeps the accounts)
  --backup               nightly restic backup (deploy/backup.sh); repositories in /etc/gregobase-backup/repos
  --backup-only          only set up the nightly backup of an existing installation
  --export-only          only set up the nightly export of the open data (deploy/export.php) of an
                         existing installation (deploy/update.sh does it after an update)
  --render-only          only set up the rendering worker (deploy/render-worker.php, queue of the scores)
                         of an existing installation (deploy/update.sh does it after an update)
  --pdf-only             only set up the PDF worker (deploy/pdf-worker.php, page images of the sources)
                         of an existing installation (deploy/update.sh does it after an update)
  --quality-only         only set up the data quality worker (deploy/quality-worker.php, refreshes of
                         /data-quality) of an existing installation (deploy/update.sh does it after an update)
  --web-only             only write the Apache sites (and get the certificate with --tls) of an existing
                         installation: to change its domain or its redirections
  --db NAME              database name (default: <site>, with _ for -)
  --db-wp NAME           former WordPress database, whose contributors' accounts and blog are imported
                         once (only for a site that still had WordPress; default: none)
  --tls                  get a Let's Encrypt certificate for all the names (the DNS must point here), renewed
                         by certbot's timer
  --gregorio VERSION     gregorio version to build if missing (default: $GREGORIO_VERSION)
  --skip-tex             don't install TeX Live and gregorio (development without score rendering)
USAGE
	exit "${1:-0}"
}

while [ $# -gt 0 ]; do
	case $1 in
		--site) SITE=$2; shift ;;
		--domain) DOMAIN=$2; shift ;;
		--alias) ALIASES+=("$2"); ALIASES_SET=1; shift ;;
		--redirect-from) REDIRECTS+=("$2"); REDIRECTS_SET=1; shift ;;
		--branch) BRANCH=$2; BRANCH_SET=1; shift ;;
		--repo) REPO_URL=$2; REPO_SET=1; shift ;;
		--data) DATA=$2; shift ;;
		--dump-url) DUMP_URL=$2; shift ;;
		--test) TEST=1 ;;
		--reset-daily) RESET_DAILY=1 ;;
		--tls) TLS=1 ;;
		--backup) BACKUP=1 ;;
		--backup-only) BACKUP=1; BACKUP_ONLY=1 ;;
		--export-only) EXPORT_ONLY=1 ;;
		--render-only) RENDER_ONLY=1 ;;
		--pdf-only) PDF_ONLY=1 ;;
		--quality-only) QUALITY_ONLY=1 ;;
		--web-only) WEB_ONLY=1 ;;
		--db) DB=$2; shift ;;
		--db-wp) DB_WP=$2; shift ;;
		--gregorio) GREGORIO_VERSION=$2; shift ;;
		--skip-tex) SKIP_TEX=1 ;;
		-h|--help) usage ;;
		*) echo "Unknown option: $1" >&2; usage 1 ;;
	esac
	shift
done

if [ -z "$SITE" ] || [ -z "$DOMAIN" ]; then usage 1; fi
[[ $SITE =~ ^[a-z][a-z0-9-]{1,30}$ ]] || { echo "--site: lowercase letters, digits and dashes" >&2; exit 1; }
case $DATA in public|empty|none) ;; *) usage 1 ;; esac
[ "$(id -u)" = 0 ] || { echo "Run as root (sudo)." >&2; exit 1; }

HOME_DIR=$WWW_ROOT/$SITE
PUBLIC=$HOME_DIR/public
STATE=/etc/gregobase/sites/$SITE.conf   # settings of this installation, read by update.sh, backup.sh...
OLD_STATE=$HOME_DIR/.gregobase-install  # where they were before December 2026 (moved by update.sh)
MIRROR=/var/lib/gregobase/src.git
cd /
# Settings of an existing installation: what isn't given again is remembered (database, branch, names...)
state_get() { # key: from the settings (or the old file, if root's); only plain values
	local f=$STATE
	[ -f "$f" ] || f=$OLD_STATE
	[ -f "$f" ] && [ ! -L "$f" ] && [ "$(stat -c %u "$f")" = 0 ] || return 0
	sed -n "s/^$1=\([A-Za-z0-9._\/:@+,-]*\)\$/\1/p" "$f" | tail -1
}
[ -n "$DB" ] || DB=$(state_get DB)
DB=${DB:-${SITE//-/_}}
DB_USER=${DB}
[ -n "$DB_WP" ] || DB_WP=$(state_get DB_WP)
[ "$(state_get TEST)" = 1 ] && TEST=1
if [ $REPO_SET = 0 ] && [ -n "$(state_get REPO)" ]; then REPO_URL=$(state_get REPO); fi
[ $ALIASES_SET = 1 ] || IFS=, read -r -a ALIASES <<< "$(state_get ALIASES)"
[ $REDIRECTS_SET = 1 ] || IFS=, read -r -a REDIRECTS <<< "$(state_get REDIRECT_FROM)"
OLD_DOMAIN=$(state_get DOMAIN)
in_list() { local x=$1; shift; local y; for y in "$@"; do [ "$x" = "$y" ] && return 0; done; return 1; }
# The former address of a site whose domain changes redirects to the new one
if [ -n "$OLD_DOMAIN" ] && [ "$OLD_DOMAIN" != "$DOMAIN" ] && ! in_list "$OLD_DOMAIN" "${ALIASES[@]}" "${REDIRECTS[@]}"; then
	REDIRECTS+=("$OLD_DOMAIN")
	echo "The domain changes from $OLD_DOMAIN to $DOMAIN: $OLD_DOMAIN will redirect to $DOMAIN"
fi
# Neither the domain nor an alias is redirected; each name once
r=()
for n in "${REDIRECTS[@]}"; do
	[ "$n" = "$DOMAIN" ] || in_list "$n" "${ALIASES[@]}" "${r[@]}" || r+=("$n")
done
REDIRECTS=("${r[@]}")
for n in "$DOMAIN" "${ALIASES[@]}" "${REDIRECTS[@]}"; do
	[[ $n =~ ^[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$ ]] || { echo "Invalid name: $n" >&2; exit 1; }
done

log() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
as_site() { sudo -u "$SITE" -H "$@"; }
# Without systemd (container used to test this script): start the services with service(8), skip the timers
service_ctl() {
	if [ -d /run/systemd/system ]; then systemctl "$@"; return; fi
	local action=$1; shift
	case $action in
		enable) [ "${1:-}" = --now ] && shift; for u in "$@"; do [[ $u == *.timer ]] || service "$u" start; done ;;
		reload) for u in "$@"; do service "$u" reload || service "$u" restart; done ;;
		*) echo "(no systemd: skipped systemctl $action $*)" ;;
	esac
}

# ---------------------------------------------------------------- settings of this installation
write_state() {
	# A branch chosen since in the file (to test a pull request) is kept, unless --branch is given
	if [ $BRANCH_SET = 0 ] && [ -n "$(state_get BRANCH)" ]; then
		BRANCH=$(state_get BRANCH)
	fi
	local prefix
	prefix=$(state_get WP_PREFIX)
	install -d -m 755 /etc/gregobase /etc/gregobase/sites
	cat > "$STATE.new" <<STATE
# Written by deploy/install.sh on $(date -u +%F), read by update.sh, backup.sh, restore.sh and gregobase-maint
SITE=$SITE
DOMAIN=$DOMAIN
BRANCH=$BRANCH
DB=$DB
DB_WP=$DB_WP
TEST=$TEST
REPO=$REPO_URL
ALIASES=$(IFS=,; echo "${ALIASES[*]}")
REDIRECT_FROM=$(IFS=,; echo "${REDIRECTS[*]}")
STATE
	[ -n "$prefix" ] && echo "WP_PREFIX=$prefix" >> "$STATE.new"
	chmod 644 "$STATE.new"
	mv "$STATE.new" "$STATE"
}

# ---------------------------------------------------------------- code run as root
# Root never runs code from the site's checkout, which the site's user (PHP) can change: the scripts and
# migrate.php come from root's own copy of the repository, at the commit of the checkout (as in update.sh)
RUN=/var/lib/gregobase/run/$SITE
export_deploy() {
	if [ ! -d "$MIRROR" ]; then
		install -d -m 755 /var/lib/gregobase
		git clone --quiet --bare "$REPO_URL" "$MIRROR"
	fi
	git --git-dir="$MIRROR" fetch --quiet --prune "$REPO_URL" '+refs/heads/*:refs/heads/*'
	local commit
	commit=$(as_site git -C "$PUBLIC" rev-parse HEAD)
	git --git-dir="$MIRROR" cat-file -e "$commit^{commit}" 2>/dev/null \
		|| { echo "Commit $commit of $PUBLIC isn't in $REPO_URL" >&2; exit 1; }
	rm -rf "$RUN"
	install -d -m 700 "$RUN" "$RUN/include"
	git --git-dir="$MIRROR" archive "$commit" deploy | tar -x -C "$RUN"
	printf "<?php\ndefine('DATABASE', '%s');\n" "$DB" > "$RUN/include/config.php"
}

# ---------------------------------------------------------------- nightly backup (deploy/backup.sh)
setup_backup() {
	[ $TEST = 1 ] && echo "(--backup on a test instance: its data is the public dump, a backup is rarely useful)"
	log "Nightly backup of $SITE"
	command -v restic >/dev/null || apt-get install -y -q restic
	install -m 755 "$RUN/deploy/backup.sh" /usr/local/sbin/gregobase-backup
	install -m 755 "$RUN/deploy/restore.sh" /usr/local/sbin/gregobase-restore
	install -d -m 700 /etc/gregobase-backup /etc/gregobase-backup/repos
	if [ ! -f /etc/gregobase-backup/password ]; then
		head -c 32 /dev/urandom | base64 > /etc/gregobase-backup/password
		chmod 600 /etc/gregobase-backup/password
		echo "New restic password in /etc/gregobase-backup/password: KEEP A COPY OUTSIDE THIS SERVER"
	fi
	cat > "/etc/systemd/system/gregobase-backup@.service" <<UNIT
[Unit]
Description=Back up GregoBase %i with restic
After=mariadb.service network-online.target
Wants=network-online.target

[Service]
Type=oneshot
Nice=10
IOSchedulingClass=idle
ExecStart=/usr/local/sbin/gregobase-backup %i
UNIT
	cat > "/etc/systemd/system/gregobase-backup@.timer" <<UNIT
[Unit]
Description=Back up GregoBase %i every night

[Timer]
OnCalendar=*-*-* 03:30
RandomizedDelaySec=30min
Persistent=true

[Install]
WantedBy=timers.target
UNIT
	service_ctl daemon-reload
	service_ctl enable --now "gregobase-backup@$SITE.timer"
	ls /etc/gregobase-backup/repos/*.env >/dev/null 2>&1 \
		|| echo "No repository yet: add /etc/gregobase-backup/repos/<name>.env, then: sudo gregobase-backup $SITE init"
}

# ---------------------------------------------------------------- nightly export of the open data (deploy/export.php)
setup_export() {
	log "Nightly export of the open data of $SITE"
	# The GABC archives need PHP's zip extension (command line)
	if ! php -m | grep -qi '^zip$'; then
		PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
		apt-get install -y -q --no-upgrade "php$PHPV-zip" || echo "NOTE: php$PHPV-zip couldn't be installed: the export will have no GABC archives"
	fi
	cat > "/etc/systemd/system/gregobase-export@.service" <<UNIT
[Unit]
Description=Export the open data of GregoBase %i (public/downloads)
After=mariadb.service

[Service]
Type=oneshot
User=%i
Group=%i
Nice=10
IOSchedulingClass=idle
ExecStart=/usr/bin/php $WWW_ROOT/%i/public/deploy/export.php --quiet
UNIT
	cat > "/etc/systemd/system/gregobase-export@.timer" <<UNIT
[Unit]
Description=Export the open data of GregoBase %i every night

[Timer]
OnCalendar=*-*-* 02:30
RandomizedDelaySec=15min
Persistent=true

[Install]
WantedBy=timers.target
UNIT
	service_ctl daemon-reload
	service_ctl enable --now "gregobase-export@$SITE.timer"
	# A first export right away, in the background (about a minute)
	if [ -d /run/systemd/system ]; then
		systemctl start --no-block "gregobase-export@$SITE.service"
	else
		as_site php "$PUBLIC/deploy/export.php" --quiet || echo "NOTE: the export failed"
	fi
}

# ---------------------------------------------------------------- rendering worker (deploy/render-worker.php)
# Renders the queued scores in the background, as the site's user, with the same environment as PHP-FPM
setup_render() {
	if ! command -v lualatex > /dev/null || ! command -v gregorio > /dev/null; then
		echo "NOTE: TeX or gregorio isn't installed: no rendering worker (scores are rendered by chant_img.php)"
		return 0
	fi
	log "Rendering worker of $SITE"
	cat > "/etc/systemd/system/gregobase-render@.service" <<UNIT
[Unit]
Description=Render the queued scores of GregoBase %i
After=mariadb.service

[Service]
User=%i
Group=%i
WorkingDirectory=$WWW_ROOT/%i/public
Environment=HOME=$WWW_ROOT/%i TMPDIR=$WWW_ROOT/%i/tmp PATH=/usr/local/bin:/usr/bin:/bin
Nice=5
ExecStart=/usr/bin/php $WWW_ROOT/%i/public/deploy/render-worker.php --quiet
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT
	service_ctl daemon-reload
	service_ctl enable --now "gregobase-render@$SITE.service"
}

# The PDFs uploaded for the page images of the sources are split by a worker apart from the rendering
# of the scores, with a lower priority (CPU and I/O): a long PDF never delays the scores
setup_pdf() {
	if ! command -v mutool > /dev/null; then
		echo "NOTE: mutool (mupdf-tools) isn't installed: no PDF worker (no import of the page images of the sources)"
		return 0
	fi
	log "PDF worker of $SITE"
	cat > "/etc/systemd/system/gregobase-pdf@.service" <<UNIT
[Unit]
Description=Split the PDFs uploaded into page images of the sources of GregoBase %i
After=mariadb.service

[Service]
User=%i
Group=%i
WorkingDirectory=$WWW_ROOT/%i/public
Environment=HOME=$WWW_ROOT/%i TMPDIR=$WWW_ROOT/%i/tmp PATH=/usr/local/bin:/usr/bin:/bin
Nice=15
IOSchedulingClass=idle
CPUSchedulingPolicy=batch
ExecStart=/usr/bin/php $WWW_ROOT/%i/public/deploy/pdf-worker.php --quiet
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT
	service_ctl daemon-reload
	service_ctl enable --now "gregobase-pdf@$SITE.service"
}

# The refreshes of the data quality checks on the whole base (/data-quality) are made by a worker of their own,
# with the lowest priority (CPU and I/O): it only uses what the site and the other workers leave. It runs
# gregorio for the check of the same name, hence the environment of the rendering worker.
setup_quality() {
	log "Data quality worker of $SITE"
	cat > "/etc/systemd/system/gregobase-quality@.service" <<UNIT
[Unit]
Description=Refresh the data quality checks of GregoBase %i
After=mariadb.service

[Service]
User=%i
Group=%i
WorkingDirectory=$WWW_ROOT/%i/public
Environment=HOME=$WWW_ROOT/%i TMPDIR=$WWW_ROOT/%i/tmp PATH=/usr/local/bin:/usr/bin:/bin
Nice=19
IOSchedulingClass=idle
CPUSchedulingPolicy=idle
ExecStart=/usr/bin/php $WWW_ROOT/%i/public/deploy/quality-worker.php --quiet
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
UNIT
	service_ctl daemon-reload
	service_ctl enable --now "gregobase-quality@$SITE.service"
}

# ---------------------------------------------------------------- Apache sites and certificate
# <site>.conf serves the site at https://<domain>/ (and its aliases); <site>-redirect.conf sends the other names
# (former address, gregobase.org...) to the same path there. The certificate (Let's Encrypt, one for all the
# names, named after the site) is obtained with certbot --webroot, which never changes these files.
VHOST=/etc/apache2/sites-available/$SITE.conf
RVHOST=/etc/apache2/sites-available/$SITE-redirect.conf
LE_VHOST=/etc/apache2/sites-available/$SITE-le-ssl.conf   # written by certbot --apache before December 2026
ACME_ROOT=/var/www/letsencrypt
CERT_DIR=/etc/letsencrypt/live/$SITE
APACHE_BACKUP=/etc/gregobase/apache-backup
HTTPS=0
[ -f "$CERT_DIR/fullchain.pem" ] && HTTPS=1

all_names() { printf '%s\n' "$DOMAIN" "${ALIASES[@]}" "${REDIRECTS[@]}"; }

# PHP-FPM handler of an existing installation: from its pool, or from the Apache site that serves it
find_handler() {
	local f s
	for f in /etc/php/*/fpm/pool.d/"$SITE".conf; do
		[ -f "$f" ] || continue
		s=$(sed -n 's/^[[:space:]]*listen[[:space:]]*=[[:space:]]*\(\/[^[:space:];]*\)[[:space:]]*$/\1/p' "$f" | head -1)
		[ -n "$s" ] && { echo "proxy:unix:$s|fcgi://localhost"; return 0; }
	done
	for f in "$VHOST" /etc/apache2/sites-enabled/*; do
		if [ ! -f "$f" ] || ! grep -qF "$PUBLIC" "$f"; then continue; fi
		s=$(sed -n 's/^[[:space:]]*SetHandler[[:space:]]*"\{0,1\}\(proxy:[^"[:space:]]*\)"\{0,1\}[[:space:]]*$/\1/p' "$f" | head -1)
		[ -n "$s" ] && { echo "$s"; return 0; }
	done
	return 1
}

# Enabled Apache sites, other than this one's, that answer to one of its names
apache_conflicts() {
	local f real n re
	for f in /etc/apache2/sites-enabled/*; do
		[ -e "$f" ] || continue
		real=$(readlink -f "$f")
		case $real in "$VHOST"|"$RVHOST"|"$LE_VHOST") continue ;; esac
		while read -r n; do
			re="^[[:space:]]*Server(Name|Alias)([[:space:]]+[^[:space:]]+)*[[:space:]]+${n//./\\.}(:[0-9]+)?([[:space:]]|\$)"
			grep -qiE "$re" "$real" && echo "  $real: $n"
		done < <(all_names)
	done
	return 0
}

backup_conf() { # file: copied to $APACHE_BACKUP before it's replaced
	[ -f "$1" ] || return 0
	install -d -m 700 "$APACHE_BACKUP"
	cp -p "$1" "$APACHE_BACKUP/$(basename "$1").$(date +%Y%m%d-%H%M%S)"
}

vhost_site() { # what serves the site
	echo "	DocumentRoot $PUBLIC"
	echo "	<Directory $PUBLIC>"
	echo "		Options FollowSymLinks"
	echo "		AllowOverride All"
	echo "		Require all granted"
	echo "	</Directory>"
	echo "	<FilesMatch \"\\.php\$\">"
	echo "		SetHandler \"$HANDLER\""
	echo "	</FilesMatch>"
	echo "	# git metadata isn't for the web"
	echo "	RedirectMatch 404 /\\.git"
	[ $TEST = 1 ] && echo "	Header always set X-Robots-Tag \"noindex, nofollow\""
	echo "	ErrorLog \${APACHE_LOG_DIR}/$SITE-error.log"
	echo "	CustomLog \${APACHE_LOG_DIR}/$SITE-access.log combined"
}
vhost_acme() { # Let's Encrypt's challenges, over plain HTTP
	echo "	Alias /.well-known/acme-challenge/ $ACME_ROOT/.well-known/acme-challenge/"
	echo "	<Directory $ACME_ROOT>"
	echo "		Require all granted"
	echo "	</Directory>"
}
vhost_to_domain() { # port: permanent redirection to the same path (and query string) at https://<domain>/
	if [ "$1" = 80 ]; then
		echo "	RedirectMatch 301 \"^/(?!\\.well-known/acme-challenge/)(.*)\$\" \"https://$DOMAIN/\$1\""
	else
		echo "	RedirectMatch 301 \"^/(.*)\$\" \"https://$DOMAIN/\$1\""
	fi
}
vhost_tls() {
	echo "	SSLEngine on"
	echo "	SSLCertificateFile $CERT_DIR/fullchain.pem"
	echo "	SSLCertificateKeyFile $CERT_DIR/privkey.pem"
}
vhost_names() { # ServerName and ServerAlias lines
	local first=1 n
	for n in "$@"; do
		if [ $first = 1 ]; then echo "	ServerName $n"; first=0; else echo "	ServerAlias $n"; fi
	done
}

setup_apache() {
	log "Apache: $DOMAIN$([ ${#ALIASES[@]} -gt 0 ] && echo " (also ${ALIASES[*]})")$([ ${#REDIRECTS[@]} -gt 0 ] && echo ", redirected from ${REDIRECTS[*]}")"
	local conflicts
	conflicts=$(apache_conflicts)
	if [ -n "$conflicts" ]; then
		echo "Other enabled Apache sites answer to these names:" >&2
		echo "$conflicts" >&2
		echo "Check them, disable them (sudo a2dissite <name>), then run this again." >&2
		exit 1
	fi
	# A site written by hand, or that certbot --apache changed, is only replaced when this script manages the
	# certificate (otherwise the site would lose HTTPS)
	if [ -f "$VHOST" ] && { ! grep -q "written by deploy/install.sh" "$VHOST" || grep -q "RewriteEngine" "$VHOST"; } \
		&& [ $HTTPS = 0 ] && [ $TLS = 0 ]; then
		echo "$VHOST wasn't written by this script, or certbot changed it: kept (use --tls to replace it)"
		return 0
	fi
	[ $HTTPS = 1 ] && a2enmod -q ssl >/dev/null
	a2enmod -q alias headers rewrite proxy_fcgi setenvif >/dev/null
	install -d -m 755 "$ACME_ROOT" "$ACME_ROOT/.well-known" "$ACME_ROOT/.well-known/acme-challenge"

	# Copies of the current files, put back if Apache refuses the new ones
	local snap f
	snap=$(mktemp -d)
	for f in "$VHOST" "$RVHOST" "$LE_VHOST"; do
		[ -f "$f" ] && cp -p "$f" "$snap/"
		[ -e "/etc/apache2/sites-enabled/$(basename "$f")" ] && touch "$snap/$(basename "$f").enabled"
	done
	backup_conf "$VHOST"

	{
		echo "# GregoBase ($SITE), written by deploy/install.sh (changes are lost when it runs again)"
		echo "<VirtualHost *:80>"
		vhost_names "$DOMAIN" "${ALIASES[@]}"
		vhost_acme
		if [ $HTTPS = 1 ]; then
			vhost_to_domain 80
			echo "	CustomLog \${APACHE_LOG_DIR}/$SITE-access.log combined"
		else
			vhost_site
		fi
		echo "</VirtualHost>"
		if [ $HTTPS = 1 ]; then
			echo "<VirtualHost *:443>"
			vhost_names "$DOMAIN" "${ALIASES[@]}"
			vhost_site
			vhost_tls
			echo "</VirtualHost>"
		fi
	} > "$VHOST"
	a2ensite -q "$SITE" >/dev/null

	if [ ${#REDIRECTS[@]} -gt 0 ]; then
		backup_conf "$RVHOST"
		{
			echo "# GregoBase ($SITE): names redirected to https://$DOMAIN/, written by deploy/install.sh"
			echo "<VirtualHost *:80>"
			vhost_names "${REDIRECTS[@]}"
			vhost_acme
			vhost_to_domain 80
			echo "	CustomLog \${APACHE_LOG_DIR}/$SITE-redirect.log combined"
			echo "</VirtualHost>"
			if [ $HTTPS = 1 ]; then
				echo "<VirtualHost *:443>"
				vhost_names "${REDIRECTS[@]}"
				vhost_to_domain 443
				vhost_tls
				echo "	CustomLog \${APACHE_LOG_DIR}/$SITE-redirect.log combined"
				echo "</VirtualHost>"
			fi
		} > "$RVHOST"
		a2ensite -q "$SITE-redirect" >/dev/null
	elif [ -f "$RVHOST" ]; then
		backup_conf "$RVHOST"
		a2dissite -q "$SITE-redirect" >/dev/null || true
		rm -f "$RVHOST"
	fi

	# certbot --apache's own HTTPS site is replaced by ours
	if [ $HTTPS = 1 ] && [ -f "$LE_VHOST" ]; then
		backup_conf "$LE_VHOST"
		a2dissite -q "$SITE-le-ssl" >/dev/null || true
		rm -f "$LE_VHOST"
		echo "certbot's $LE_VHOST replaced (copy in $APACHE_BACKUP)"
	fi

	if ! apache2ctl configtest; then
		echo "Apache refuses the new sites: former ones put back (new ones in $APACHE_BACKUP/*.refused)" >&2
		install -d -m 700 "$APACHE_BACKUP"
		for f in "$VHOST" "$RVHOST" "$LE_VHOST"; do
			[ -f "$f" ] && cp -p "$f" "$APACHE_BACKUP/$(basename "$f").refused"
			a2dissite -q "$(basename "$f" .conf)" >/dev/null 2>&1 || true
			rm -f "$f"
			if [ -f "$snap/$(basename "$f")" ]; then
				cp -p "$snap/$(basename "$f")" "$f"
				[ -f "$snap/$(basename "$f").enabled" ] && a2ensite -q "$(basename "$f" .conf)" >/dev/null
			fi
		done
		rm -rf "$snap"
		exit 1
	fi
	rm -rf "$snap"
	service_ctl reload apache2
}

# Let's Encrypt certificate for all the names: they must all point to this server, IPv6 too (a forgotten
# AAAA record of the registrar's parking page is enough to make Let's Encrypt fail)
get_cert() {
	local mine bad=() n a ok args=()
	mine=" $(hostname -I 2>/dev/null) "
	while read -r n; do
		ok=0
		while read -r a; do
			if [[ $mine == *" $a "* ]]; then ok=1; else ok=0; break; fi
		done < <(getent ahosts "$n" | awk '{print $1}' | sort -u)
		[ $ok = 1 ] || bad+=("$n")
		args+=(-d "$n")
	done < <(all_names)
	if [ ${#bad[@]} -gt 0 ]; then
		echo "These names don't point (only) to this server ($(hostname -I 2>/dev/null)):" >&2
		for n in "${bad[@]}"; do echo "  $n: $(getent ahosts "$n" | awk '{print $1}' | sort -u | tr '\n' ' ')" >&2; done
		echo "Fix their A/AAAA records (or leave them out), wait for the DNS, then run this again." >&2
		exit 1
	fi
	# The challenges are answered over HTTP by the sites written now (plain HTTP if there's no certificate yet)
	setup_apache
	log "Let's Encrypt certificate $SITE: $(all_names | tr '\n' ' ')"
	certbot certonly --webroot -w "$ACME_ROOT" --cert-name "$SITE" "${args[@]}" \
		--non-interactive --agree-tos --register-unsafely-without-email --keep-until-expiring \
		--deploy-hook "systemctl reload apache2"
	[ -f "$CERT_DIR/fullchain.pem" ] && HTTPS=1
}

# include/config.php may still name the former domain (GB_BASE_URL, banner of a test instance)
check_config_names() {
	local config=$PUBLIC/include/config.php
	[ -n "$OLD_DOMAIN" ] && [ "$OLD_DOMAIN" != "$DOMAIN" ] && [ -f "$config" ] || return 0
	if grep -qF "$OLD_DOMAIN" "$config"; then
		echo "NOTE: $config still names $OLD_DOMAIN:"
		grep -nF "$OLD_DOMAIN" "$config"
		echo "Change it with: sudo -u $SITE nano $config"
	fi
}

if [ $RENDER_ONLY = 1 ]; then
	[ -f "$PUBLIC/deploy/render-worker.php" ] || { echo "$PUBLIC/deploy/render-worker.php is missing: update the code first" >&2; exit 1; }
	setup_render
	exit 0
fi

if [ $PDF_ONLY = 1 ]; then
	[ -f "$PUBLIC/deploy/pdf-worker.php" ] || { echo "$PUBLIC/deploy/pdf-worker.php is missing: update the code first" >&2; exit 1; }
	setup_pdf
	exit 0
fi

if [ $QUALITY_ONLY = 1 ]; then
	[ -f "$PUBLIC/deploy/quality-worker.php" ] || { echo "$PUBLIC/deploy/quality-worker.php is missing: update the code first" >&2; exit 1; }
	setup_quality
	exit 0
fi

if [ $EXPORT_ONLY = 1 ]; then
	[ -f "$PUBLIC/deploy/export.php" ] || { echo "$PUBLIC/deploy/export.php is missing: update the code first" >&2; exit 1; }
	setup_export
	exit 0
fi

if [ $BACKUP_ONLY = 1 ]; then
	# Existing installation (made before these scripts, e.g. ks4): only the nightly backup
	[ -d "$PUBLIC/deploy" ] || { echo "$PUBLIC/deploy is missing: update the code first" >&2; exit 1; }
	[ -f "$STATE" ] || write_state
	export_deploy
	setup_backup
	exit 0
fi

if [ $WEB_ONLY = 1 ]; then
	# Existing installation: only its Apache sites (new domain, redirections, certificate)
	[ -d "$PUBLIC" ] || { echo "$PUBLIC is missing: not an existing installation" >&2; exit 1; }
	HANDLER=$(find_handler) || { echo "PHP-FPM of $SITE not found (no pool /etc/php/*/fpm/pool.d/$SITE.conf, no Apache site with $PUBLIC)" >&2; exit 1; }
	echo "PHP: $HANDLER"
	if [ $TLS = 1 ]; then get_cert; fi
	setup_apache
	write_state
	check_config_names
	log "Done"
	echo "Site: http$([ $HTTPS = 1 ] && echo s)://$DOMAIN/"
	[ ${#REDIRECTS[@]} -gt 0 ] && echo "Redirected to it: ${REDIRECTS[*]}"
	exit 0
fi

# ---------------------------------------------------------------- packages
log "Packages"
export DEBIAN_FRONTEND=noninteractive
PKGS=(apache2 mariadb-server php-fpm php-mysql php-mbstring php-xml php-curl php-zip php-intl
      git curl rsync ca-certificates unzip sudo bubblewrap restic certbot python3-certbot-apache)
if [ $SKIP_TEX = 0 ]; then
	PKGS+=(texlive-luatex texlive-latex-extra texlive-music texlive-lang-european texlive-fonts-extra
	       texlive-extra-utils fonts-lmodern fonts-noto-cjk mupdf-tools ghostscript build-essential)
fi
apt-get update -q
# --no-upgrade: packages already there (on a server with other sites) are left as they are
apt-get install -y -q --no-upgrade "${PKGS[@]}"
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
FPM_SERVICE=php$PHPV-fpm
a2enmod -q proxy_fcgi setenvif rewrite headers >/dev/null
service_ctl enable --now mariadb "$FPM_SERVICE" apache2

# ---------------------------------------------------------------- gregorio
if [ $SKIP_TEX = 0 ]; then
	log "gregorio $GREGORIO_VERSION"
	if gregorio --version 2>/dev/null | head -3 | grep -qF "$GREGORIO_VERSION"; then
		echo "already installed"
	else
		BUILD=$(mktemp -d)
		curl -fsSL "https://github.com/gregorio-project/gregorio/releases/download/v$GREGORIO_VERSION/gregorio-$GREGORIO_VERSION.tar.bz2" \
			| tar -xj -C "$BUILD"
		( cd "$BUILD/gregorio-$GREGORIO_VERSION" && ./build.sh && ./install.sh )
		rm -rf "$BUILD"
		mktexlsr >/dev/null 2>&1 || true
	fi
	gregorio --version | head -2
fi

# ---------------------------------------------------------------- system user and files
log "User $SITE and $HOME_DIR"
if ! id "$SITE" >/dev/null 2>&1; then
	mkdir -p "$WWW_ROOT"
	useradd --system --home-dir "$HOME_DIR" --create-home --shell /usr/sbin/nologin --user-group "$SITE"
fi
chmod 750 "$HOME_DIR"
usermod -a -G "$SITE" www-data              # Apache serves the static files
# Inside the site's directories, the site's user does the work: root never writes where that user could
# have put a symbolic link
as_site install -d -m 700 "$HOME_DIR/tmp" "$HOME_DIR/sessions"

if [ ! -d "$PUBLIC/.git" ]; then
	as_site git clone --branch "$BRANCH" "$REPO_URL" "$PUBLIC"
else
	echo "git checkout already there: $(as_site git -C "$PUBLIC" rev-parse --abbrev-ref HEAD)"
fi
for d in scores scores/pdf scores/png scores/svg scores/eps; do
	as_site install -d -m 2775 "$PUBLIC/$d"
done
as_site chmod 750 "$PUBLIC"

# ---------------------------------------------------------------- database
log "Database $DB"
CONFIG=$PUBLIC/include/config.php
if [ -f "$CONFIG" ]; then
	# shellcheck disable=SC2016
	DB_PASS=$(as_site php -r 'include $argv[1]; echo PASSWORD;' "$CONFIG")
else
	DB_PASS=$(head -c 24 /dev/urandom | base64 | tr -d '/+=' | head -c 32)
fi
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB\`.* TO '$DB_USER'@'localhost';
SQL
TABLES=$(mariadb -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB'")
if [ "$TABLES" = 0 ]; then
	case $DATA in
		public)
			echo "importing the public dump $DUMP_URL"
			curl -fsSL "$DUMP_URL" | gunzip | mariadb "$DB" \
				|| { echo "The public dump couldn't be imported: try again later, or use --data empty" >&2; exit 1; } ;;
		empty) echo "importing gregobase_structure.sql"; mariadb "$DB" < "$PUBLIC/gregobase_structure.sql" ;;
		none) echo "no data imported: restore a backup with deploy/restore.sh" ;;
	esac
else
	echo "$DB already has $TABLES tables: kept"
fi

# ---------------------------------------------------------------- PHP-FPM pool
log "PHP-FPM pool ($FPM_SERVICE)"
SOCK=/run/php/$SITE.sock
POOL_FILE=/etc/php/$PHPV/fpm/pool.d/$SITE.conf
cat > "$POOL_FILE.new" <<POOL
; GregoBase ($SITE), written by deploy/install.sh
[$SITE]
user = $SITE
group = $SITE
listen = $SOCK
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 30s
env[HOME] = $HOME_DIR
env[TMPDIR] = $HOME_DIR/tmp
env[PATH] = /usr/local/bin:/usr/bin:/bin
php_admin_value[upload_max_filesize] = 8M
php_admin_value[max_execution_time] = 120
POOL
if [ -f "$POOL_FILE" ] && ! grep -q "written by deploy/install.sh" "$POOL_FILE"; then
	echo "$POOL_FILE exists and wasn't written by this script: new version left in $POOL_FILE.new"
else
	mv "$POOL_FILE.new" "$POOL_FILE"
fi
service_ctl reload "$FPM_SERVICE"

# ---------------------------------------------------------------- AppArmor (Ghostscript, see README.md)
if [ -d /etc/apparmor.d ] && [ -f /etc/apparmor.d/gs ]; then
	log "AppArmor: Ghostscript may write in $HOME_DIR"
	RULE="owner $HOME_DIR/{tmp,public/scores}/** rw,"
	touch /etc/apparmor.d/local/gs
	grep -qxF "$RULE" /etc/apparmor.d/local/gs || echo "$RULE" >> /etc/apparmor.d/local/gs
	apparmor_parser -r /etc/apparmor.d/gs 2>/dev/null || echo "(apparmor_parser failed: reload it by hand)"
fi
# msmtp (e-mails, see deploy/README.md) may only read ~/.msmtprc under /home: allow the site's one
for prof in msmtp usr.bin.msmtp; do
	[ -f "/etc/apparmor.d/$prof" ] || continue
	log "AppArmor: msmtp may read $HOME_DIR/.msmtprc"
	RULE="owner $HOME_DIR/.msmtprc r,"
	touch "/etc/apparmor.d/local/$prof"
	grep -qxF "$RULE" "/etc/apparmor.d/local/$prof" || echo "$RULE" >> "/etc/apparmor.d/local/$prof"
	apparmor_parser -r "/etc/apparmor.d/$prof" 2>/dev/null || echo "(apparmor_parser failed: reload it by hand)"
done

# ---------------------------------------------------------------- Apache
HANDLER="proxy:unix:$SOCK|fcgi://localhost"
if [ $TLS = 1 ]; then get_cert; fi   # writes the sites in plain HTTP first, for Let's Encrypt
setup_apache

# ---------------------------------------------------------------- TeX font cache and sandbox
TEX_WRAPPER_LINE="// define('GB_TEX_WRAPPER', 'bwrap ...'); // TeX not installed"
if [ $SKIP_TEX = 0 ]; then
	log "LuaTeX font cache of $SITE"
	TEXMFVAR=$(as_site env HOME="$HOME_DIR" kpsewhich -var-value TEXMFVAR)
	as_site env HOME="$HOME_DIR" luaotfload-tool --update >/dev/null 2>&1 || echo "(luaotfload-tool --update failed; the first rendering will build the cache)"
	FONT_CACHE=$(dirname "$TEXMFVAR")     # ~/.texliveYYYY
	as_site install -d "$FONT_CACHE"
	TEX_WRAPPER_LINE="define('GB_TEX_WRAPPER', 'bwrap --ro-bind / / --dev /dev --proc /proc'
	.' --tmpfs '.escapeshellarg(dirname(__DIR__, 2))
	.' --ro-bind '.escapeshellarg(__DIR__.'/tex_sandbox.lua').' '.escapeshellarg(__DIR__.'/tex_sandbox.lua')
	.' --bind \"\$PWD\" \"\$PWD\" --bind $FONT_CACHE $FONT_CACHE'
	.' --unshare-all --die-with-parent --new-session');"
fi

# ---------------------------------------------------------------- include/config.php
if [ ! -f "$CONFIG" ]; then
	log "include/config.php"
	NOTICE="// define('GB_SITE_NOTICE', '...');"
	[ $TEST = 1 ] && NOTICE="define('GB_SITE_NOTICE', 'This is the test instance of GregoBase: changes made here are not kept. The real site is https://gregobase.net');"
	as_site tee "$CONFIG" > /dev/null <<PHP
<?php
// Local settings of $SITE, written by deploy/install.sh (see include/config.sample.php)

define('HOST', 'localhost');
define('USER', '$DB_USER');
define('PASSWORD', '$DB_PASS');
define('DATABASE', '$DB');

define('GB_TEX_TMPDIR', '$HOME_DIR/tmp');
$TEX_WRAPPER_LINE

// Sender of the registration and password e-mails, sent with the server's sendmail (deploy/README.md)
// define('GB_MAIL_FROM', 'noreply@$DOMAIN');

$NOTICE
PHP
	as_site chmod 640 "$CONFIG"
fi

# ---------------------------------------------------------------- database tables and accounts
log "Database migrations and accounts"
MIGRATE=(--root)
[ -n "$DB_WP" ] && MIGRATE+=(--wp-db "$DB_WP")
[ -n "$DB_WP" ] && [ $TEST = 1 ] && MIGRATE+=(--all-accounts)
export_deploy
php "$RUN/deploy/migrate.php" "${MIGRATE[@]}"
ACCOUNTS=$HOME_DIR/accounts.txt
USERS=$(mariadb -N -e "SELECT COUNT(*) FROM \`$DB\`.gregobase_users")
if [ "$USERS" = 0 ]; then
	# New installation: an administrator, and a contributor on a test instance (passwords in $ACCOUNTS)
	# Written by the site's user (who can read the database anyway): see above
	# shellcheck disable=SC2016
	{
		php "$RUN/deploy/adduser.php" --root --login admin --email "admin@$DOMAIN" --role admin --name Administrator
		if [ $TEST = 1 ]; then
			php "$RUN/deploy/adduser.php" --root --login tester --email "tester@$DOMAIN" --name "Test contributor"
		fi
	} | as_site sh -c 'umask 077; cat > "$0"' "$ACCOUNTS"
else
	echo "$USERS accounts already there: kept"
fi

# ---------------------------------------------------------------- test instance: update from the branch
if [ $TEST = 1 ]; then
	log "Automatic update of $SITE from $BRANCH"
	install -m 755 "$RUN/deploy/update.sh" /usr/local/sbin/gregobase-update
	install -m 755 "$RUN/deploy/reset.sh" /usr/local/sbin/gregobase-reset
	cat > "/etc/systemd/system/gregobase-update@.service" <<UNIT
[Unit]
Description=Update GregoBase %i from its git branch

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/gregobase-update %i
UNIT
	cat > "/etc/systemd/system/gregobase-update@.timer" <<UNIT
[Unit]
Description=Update GregoBase %i from its git branch every 10 minutes

[Timer]
OnBootSec=5min
OnUnitActiveSec=10min

[Install]
WantedBy=timers.target
UNIT
	service_ctl daemon-reload
	service_ctl enable --now "gregobase-update@$SITE.timer"
fi

write_state

if [ $RESET_DAILY = 1 ]; then
	if [ $TEST = 1 ]; then
		log "Nightly reset of $SITE to the public dump"
		/usr/local/sbin/gregobase-reset "$SITE" --enable
	else
		echo "NOTE: --reset-daily is only for a test instance (--test): ignored"
	fi
fi
[ $BACKUP = 1 ] && setup_backup
setup_export
[ $SKIP_TEX = 0 ] && setup_render
[ $SKIP_TEX = 0 ] && setup_pdf
setup_quality

log "Done"
echo "Site:       http$([ $HTTPS = 1 ] && echo s)://$DOMAIN/"
[ ${#REDIRECTS[@]} -gt 0 ] && echo "Redirected: ${REDIRECTS[*]}"
echo "Files:      $HOME_DIR (user $SITE)"
echo "Database:   $DB"
[ -f "$ACCOUNTS" ] && echo "Accounts:   sudo cat $ACCOUNTS"
[ $TEST = 1 ] && echo "Updates:    every 10 min from $BRANCH (systemctl list-timers 'gregobase-update@*')"
[ $TEST = 1 ] && [ $RESET_DAILY = 1 ] && echo "Reset:      every night at 04:00 to the public dump (sudo gregobase-reset $SITE --disable to stop)"
echo "Open data:  http$([ $HTTPS = 1 ] && echo s)://$DOMAIN/downloads, written every night (systemctl list-timers 'gregobase-export@*')"
echo "Rendering:  systemctl status gregobase-render@$SITE (queue of the scores to render)"
echo "PDFs:       systemctl status gregobase-pdf@$SITE (page images of the sources)"
echo "Quality:    systemctl status gregobase-quality@$SITE (refreshes of /data-quality)"
exit 0
