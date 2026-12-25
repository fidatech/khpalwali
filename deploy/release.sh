#!/usr/bin/env bash
# Runs on the cPanel server of fida.af for ONE test site, called by the branch deploy/khpalwali of fida-website.
# Touches only: the folder APP_DIR, the subdomain DOMAIN and its PHP version, the MySQL user and the two
# databases <prefix><name> and <prefix><name>_demo, and this app's own cron line. Nothing else.
#
#   APP_DIR   the app folder, e.g. ~/rohani (its name is also the name of the databases)
#   DOMAIN    e.g. rohani.fida.af
#   PUBKEY    base64 of a PEM public key. The log of the deploy is public, so passwords are written
#             there only encrypted for the holder of the private key.
set -euo pipefail
: "${APP_DIR:?}" "${DOMAIN:?}" "${PUBKEY:?}"
NAME="$(basename "$APP_DIR")"
[[ "$NAME" =~ ^[a-z][a-z0-9]{2,15}$ ]] || { echo "::error::The folder name is not usable: $NAME"; exit 1; }
RELEASE="$APP_DIR/.deploy/release.tgz"
SUB="${DOMAIN%%.*}"; ROOT="${DOMAIN#*.}"
command -v uapi >/dev/null || { echo "::error::No cPanel uapi here."; exit 1; }

PHP_BIN=""
for v in 85 84 83; do
    b="/opt/cpanel/ea-php$v/root/usr/bin/php"
    if [ -x "$b" ] && "$b" -r 'foreach (["bcmath","mbstring","pdo_mysql","fileinfo","openssl","dom","zip"] as $e) if (!extension_loaded($e)) exit(1);'; then PHP_BIN="$b"; PHP_VHOST="ea-php$v"; break; fi
done
[ -n "$PHP_BIN" ] || { echo "::error::No PHP 8.3 or newer with the modules the app needs."; exit 1; }
echo "PHP: $("$PHP_BIN" -r 'echo PHP_VERSION;')"
art() { "$PHP_BIN" "$APP_DIR/artisan" "$@"; }
uapi_json() { uapi --output=json "$@"; }
uapi_ok() { "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); $r=$d["result"]??[]; if(!($r["status"]??0)){fwrite(STDERR, implode(" ", (array)($r["errors"]??["unknown error"]))."\n"); exit(1);}'; }

# the address may only be ours or not there yet: another site is never replaced
DOCROOT="$(uapi_json DomainInfo single_domain_data domain="$DOMAIN" 2>/dev/null | "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["result"]["data"]["documentroot"]??"";' || true)"
if [ -n "$DOCROOT" ] && [ "$(readlink -f "$DOCROOT")" != "$(readlink -f "$APP_DIR/public" 2>/dev/null || echo "$APP_DIR/public")" ]; then
    echo "::error::$DOMAIN already serves another folder. Nothing was changed."; exit 1
fi

# ---- code
cd "$APP_DIR"
if [ -f artisan ] && [ -f .env ]; then art down --retry=30 >/dev/null 2>&1 || true; fi
trap '[ -f "$APP_DIR/.env" ] && [ -f "$APP_DIR/artisan" ] && "$PHP_BIN" "$APP_DIR/artisan" up >/dev/null 2>&1 || true' EXIT
NEW="$APP_DIR/.deploy/new"
rm -rf "$NEW"; mkdir -p "$NEW"; tar -xzf "$RELEASE" -C "$NEW"
if command -v rsync >/dev/null; then
    rsync -a --delete --exclude='/.env' --exclude='/.deploy/' --exclude='/storage/' --exclude='/public/.well-known/' "$NEW"/ "$APP_DIR"/
else
    cp -a "$NEW"/. "$APP_DIR"/
fi
rm -rf "$NEW" "$RELEASE"
mkdir -p storage/app/private storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
rm -f bootstrap/cache/*.php
chmod -R u+rwX,go-rwx storage

# ---- databases and .env, the first time only
PREFIX="$(uapi_json Mysql get_restrictions | "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["result"]["data"]["prefix"]??"";')"
DB="${PREFIX}${NAME}"
if [ ! -f .env ]; then
    DBPASS="$("$PHP_BIN" -r 'echo "Kp7-".bin2hex(random_bytes(14));')"
    # creating refuses a name that is there already, so a database of another system is never used
    uapi_json Mysql create_database name="$DB" | uapi_ok
    uapi_json Mysql create_database name="${DB}_demo" | uapi_ok
    uapi_json Mysql create_user name="$DB" password="$DBPASS" | uapi_ok
    uapi_json Mysql set_privileges_on_database user="$DB" database="$DB" privileges="ALL PRIVILEGES" | uapi_ok
    uapi_json Mysql set_privileges_on_database user="$DB" database="${DB}_demo" privileges="ALL PRIVILEGES" | uapi_ok
    ( umask 077; cp .env.production.example .env.new )
    DB="$DB" DBPASS="$DBPASS" DOMAIN="$DOMAIN" "$PHP_BIN" -r '
        $e = file_get_contents(".env.new");
        $set = ["APP_ENV"=>"staging","APP_DEBUG"=>"false","APP_URL"=>"https://".getenv("DOMAIN"),"APP_TEST_SITE"=>"true","APP_LOCALE"=>"fa","APP_KEY"=>"base64:".base64_encode(random_bytes(32)),
            "CENTRAL_DOMAINS"=>"panel.khpalwali.invalid","TENANT_BASE_DOMAIN"=>"khpalwali.invalid","TENANT_DATABASE_PREFIX"=>getenv("DB")."_","TENANT_DATABASES_READY"=>"true",
            "DB_CONNECTION"=>"mysql","DB_HOST"=>"localhost","DB_DATABASE"=>getenv("DB"),"DB_USERNAME"=>getenv("DB"),"DB_PASSWORD"=>getenv("DBPASS"),
            "SESSION_ENCRYPT"=>"true","SESSION_SECURE_COOKIE"=>"true","BACKUP_KEEP_DAYS"=>"3"];
        foreach ($set as $k => $v) {
            $n = 0;
            $e = preg_replace_callback("/^".$k."=.*$/m", fn () => $k."=".$v, $e, -1, $n);
            if (! $n) $e = rtrim($e)."\n".$k."=".$v."\n";
        }
        file_put_contents(".env.new", $e);'
    mv .env.new .env; chmod 600 .env
    echo "Made two databases, their user and .env."
fi

art config:clear >/dev/null
art migrate --force
if [ ! -f storage/app/.opened ]; then
    OWNER_PASSWORD="$("$PHP_BIN" -r 'echo bin2hex(random_bytes(8));')"; export OWNER_PASSWORD
    DEMO_PASSWORD="$("$PHP_BIN" -r 'echo bin2hex(random_bytes(8));')"; export DEMO_PASSWORD
    art tenants:create demo --name="Test tribe (invented)" --domain="$DOMAIN" --owner-name="Administrator" --owner-email="admin@$DOMAIN" >/dev/null
    art demo:fill demo --families=60
    touch storage/app/.opened
    printf '%s' "$PUBKEY" | base64 -d > .deploy/pub.pem
    echo "SEALED $(printf 'admin=%s demo=%s' "$OWNER_PASSWORD" "$DEMO_PASSWORD" | openssl pkeyutl -encrypt -pubin -inkey .deploy/pub.pem -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 | base64 -w0)"
    unset OWNER_PASSWORD DEMO_PASSWORD
else
    art tenants:migrate
fi
art optimize >/dev/null

# ---- this app's own cron line
if ! crontab -l 2>/dev/null | grep -qF "cd $APP_DIR && "; then
    (crontab -l 2>/dev/null; echo "* * * * * cd $APP_DIR && $PHP_BIN artisan schedule:run >> /dev/null 2>&1") | crontab - && echo "Added the cron line."
fi

# ---- the subdomain
if [ -z "$DOCROOT" ]; then
    if uapi_json SubDomain addsubdomain domain="$SUB" rootdomain="$ROOT" dir="${APP_DIR#"$HOME"/}/public" | uapi_ok; then
        echo "Made the subdomain $DOMAIN."
    elif [ ! -e "$HOME/public_html/$DOMAIN" ] && uapi_json SubDomain addsubdomain domain="$SUB" rootdomain="$ROOT" dir="public_html/$DOMAIN" | uapi_ok; then
        # document roots are allowed only inside public_html: that new, empty folder points at the app
        R="$HOME/public_html/$DOMAIN"
        if [ -d "$R" ] && [ -z "$(ls -A "$R" | grep -v '^cgi-bin$' || true)" ]; then rm -rf "$R"; ln -s "$APP_DIR/public" "$R"; fi
        echo "Made the subdomain $DOMAIN through public_html."
    else
        echo "::error::Could not make $DOMAIN."; exit 1
    fi
fi
uapi_json LangPHP php_set_vhost_versions vhost="$DOMAIN" version="$PHP_VHOST" | uapi_ok && echo "Website PHP: $PHP_VHOST"
uapi_json SSL start_autossl_check >/dev/null 2>&1 || true
art up >/dev/null
echo "Deployed $(date -u +%FT%TZ)."
