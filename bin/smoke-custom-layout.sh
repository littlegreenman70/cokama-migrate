#!/usr/bin/env bash
#
# Smoke the built plugin in WordPress with WP_CONTENT_DIR, WP_PLUGIN_DIR
# and uploads moved outside ABSPATH. Dry-run only: load screens and create
# a giver key. Do not start a pull.
#
# Usage:
#   bin/smoke-custom-layout.sh <wordpress-docker-image> <built-plugin-dir> [wp-core-dir]
#
set -euo pipefail

IMAGE="${1:?image}"
BUILD="$(cd "${2:?built plugin dir}" && pwd)"
CORE="${3:-}"
WPCLI_PHAR="${WPCLI_PHAR:-$(dirname "$0")/wp-cli.phar}"

NAME="cokama-mg-layout-$$"
NET="${NAME}-net"
DB="${NAME}-db"
WP="${NAME}-wp"
WORK="$(mktemp -d)"
FAILS=0
SLUG="cokama-migrate"

pass() { echo "  PASS  $*"; }
fail() { echo "  FAIL  $*"; FAILS=$((FAILS + 1)); }

cleanup() {
	docker rm -f "$WP" "$DB" >/dev/null 2>&1 || true
	docker network rm "$NET" >/dev/null 2>&1 || true
	rm -rf "$WORK"
}
trap cleanup EXIT

wp() { docker exec -u www-data -w /var/www/html "$WP" php -d memory_limit=512M /usr/local/bin/wp "$@"; }

echo "== custom-layout $IMAGE"

docker network create "$NET" >/dev/null
docker run -d --name "$DB" --network "$NET" \
	-e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wp mariadb:10.11 >/dev/null

docker create --name "$WP" --network "$NET" \
	-e WORDPRESS_DB_HOST="$DB" -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=root -e WORDPRESS_DB_NAME=wp \
	-e WORDPRESS_DEBUG=1 \
	-e WORDPRESS_CONFIG_EXTRA="define( 'WP_DEBUG_LOG', '/tmp/wp-debug.log' ); define( 'WP_DEBUG_DISPLAY', false ); define( 'WP_ENVIRONMENT_TYPE', 'production' ); define( 'AUTOMATIC_UPDATER_DISABLED', true ); define( 'WP_AUTO_UPDATE_CORE', false );" \
	"$IMAGE" >/dev/null
if [ -n "$CORE" ]; then
	docker cp "$CORE/." "$WP:/var/www/html/"
fi
docker start "$WP" >/dev/null
docker cp "$WPCLI_PHAR" "$WP:/usr/local/bin/wp"

for _ in $(seq 1 60); do
	if docker exec "$WP" test -f /var/www/html/wp-config.php && wp db check >/dev/null 2>&1; then
		break
	fi
	sleep 2
done
docker exec "$WP" chown -R www-data:www-data /var/www/html

PHPV="$(docker exec "$WP" php -r 'echo PHP_VERSION;')"
wp core install --url=http://localhost --title=Smoke --admin_user=smokeadmin --admin_password=smoke-pass-123 \
	--admin_email=smoke@example.com --skip-email >/dev/null
echo "   WordPress $(wp core version), PHP $PHPV"

docker exec "$WP" bash -s <<'EOS'
set -euo pipefail
mkdir -p /var/www/content /var/www/plugins /var/www/uploads
cp -a /var/www/html/wp-content/. /var/www/content/
if [ -d /var/www/content/plugins ]; then
	find /var/www/content/plugins -mindepth 1 -maxdepth 1 -exec mv {} /var/www/plugins/ \;
	rm -rf /var/www/content/plugins
fi
mkdir -p /var/www/content/plugins
if [ -d /var/www/content/uploads ]; then
	find /var/www/content/uploads -mindepth 1 -maxdepth 1 -exec mv {} /var/www/uploads/ \; || true
	rm -rf /var/www/content/uploads
fi
mkdir -p /var/www/uploads /var/www/content/themes
chown -R www-data:www-data /var/www/content /var/www/plugins /var/www/uploads
EOS

wp config set WP_CONTENT_DIR /var/www/content --type=constant >/dev/null
wp config set WP_CONTENT_URL http://localhost/content --type=constant >/dev/null
wp config set WP_PLUGIN_DIR /var/www/plugins --type=constant >/dev/null
wp config set WP_PLUGIN_URL http://localhost/plugins --type=constant >/dev/null
wp option update upload_path /var/www/uploads >/dev/null
wp option update upload_url_path http://localhost/uploads >/dev/null

docker exec "$WP" bash -s <<'EOS'
set -euo pipefail
rm -rf /var/www/html/wp-content
cat > /etc/apache2/conf-available/custom-layout.conf <<'CONF'
Alias /content /var/www/content
Alias /plugins /var/www/plugins
Alias /uploads /var/www/uploads
<Directory /var/www/content>
	Options FollowSymLinks
	AllowOverride All
	Require all granted
</Directory>
<Directory /var/www/plugins>
	Options FollowSymLinks
	AllowOverride All
	Require all granted
</Directory>
<Directory /var/www/uploads>
	Options FollowSymLinks
	AllowOverride All
	Require all granted
</Directory>
CONF
a2enmod alias >/dev/null
a2enconf custom-layout >/dev/null
apache2ctl graceful >/dev/null 2>&1 || apachectl graceful >/dev/null 2>&1 || true
mkdir -p /var/www/content/upgrade /var/www/plugins /var/www/uploads
chown -R www-data:www-data /var/www/content /var/www/plugins /var/www/uploads
EOS

( cd "$(dirname "$BUILD")" && python3 -m zipfile -c "$WORK/${SLUG}.zip" "$(basename "$BUILD")" )
docker cp "$WORK/${SLUG}.zip" "$WP:/tmp/${SLUG}.zip"
docker exec "$WP" php -r '
$zip = new ZipArchive();
if (true !== $zip->open("/tmp/'"$SLUG"'.zip")) { fwrite(STDERR, "zip open failed\n"); exit(1); }
$zip->extractTo("/var/www/plugins");
$zip->close();
'
docker exec "$WP" bash -c "mkdir -p /var/www/content/upgrade /var/www/content/upgrade-temp-backup /var/www/uploads /var/www/plugins && chown -R www-data:www-data /var/www/plugins /var/www/content /var/www/uploads"
if wp plugin activate "$SLUG" >/dev/null; then
	pass "installs and activates from zip"
else
	fail "install/activate"
fi

IP="$(docker inspect -f "{{(index .NetworkSettings.Networks \"$NET\").IPAddress}}" "$WP")"
C=(curl -sS --resolve "localhost:80:$IP" -b "$WORK/jar" -c "$WORK/jar")
docker exec "$WP" rm -f /var/www/html/.maintenance
wp option delete auto_updater.lock >/dev/null 2>&1 || true
for _ in $(seq 1 30); do
	if [ "$("${C[@]}" -o /dev/null -w '%{http_code}' http://localhost/wp-login.php || true)" = "200" ]; then
		break
	fi
	sleep 1
done
"${C[@]}" -o /dev/null http://localhost/wp-login.php
"${C[@]}" -o /dev/null -d "log=smokeadmin&pwd=smoke-pass-123&testcookie=1&rememberme=forever&wp-submit=Log+In&redirect_to=http%3A%2F%2Flocalhost%2Fwp-admin%2F" http://localhost/wp-login.php
dash="$("${C[@]}" -o /dev/null -w '%{http_code}' -L http://localhost/wp-admin/)"
if [ "$dash" = "200" ]; then pass "wp-admin dashboard HTTP 200"; else fail "wp-admin dashboard HTTP $dash"; fi

load_screen() {
	local label="$1"
	local url="$2"
	local needle="$3"
	local code
	code="$("${C[@]}" -o "$WORK/page.html" -w '%{http_code}' -L "$url")"
	if [ "$code" != "200" ] || ! grep -q "$needle" "$WORK/page.html"; then
		# WP 6.5 custom-layout smokes can drop the auth cookie mid-run.
		"${C[@]}" -o /dev/null http://localhost/wp-login.php
		"${C[@]}" -o /dev/null -d "log=smokeadmin&pwd=smoke-pass-123&testcookie=1&rememberme=forever&wp-submit=Log+In&redirect_to=http%3A%2F%2Flocalhost%2Fwp-admin%2F" http://localhost/wp-login.php
		code="$("${C[@]}" -o "$WORK/page.html" -w '%{http_code}' -L "$url")"
	fi
	if [ "$code" = "200" ] && grep -q "$needle" "$WORK/page.html"; then
		pass "screen $label"
	else
		fail "screen $label (HTTP $code)"
	fi
}

load_screen receive 'http://localhost/wp-admin/admin.php?page=cokama-migrate' 'Copy from another site'
GIVE_URL="$(python3 - "$WORK/page.html" <<'PY'
import re, sys
html = open(sys.argv[1], encoding='utf-8', errors='replace').read()
m = re.search(r'href="([^"]*?tab=give[^"]*)"', html)
url = m.group(1).replace('&amp;', '&') if m else '/wp-admin/admin.php?page=cokama-migrate&tab=give'
if url.startswith('http://') or url.startswith('https://'):
    print(url)
elif url.startswith('/'):
    print('http://localhost' + url)
else:
    print('http://localhost/wp-admin/admin.php?page=cokama-migrate&tab=give')
PY
)"
REPORT_URL="$(python3 - "$WORK/page.html" <<'PY'
import re, sys
html = open(sys.argv[1], encoding='utf-8', errors='replace').read()
m = re.search(r'href="([^"]*?tab=report[^"]*)"', html)
url = m.group(1).replace('&amp;', '&') if m else '/wp-admin/admin.php?page=cokama-migrate&tab=report'
if url.startswith('http://') or url.startswith('https://'):
    print(url)
elif url.startswith('/'):
    print('http://localhost' + url)
else:
    print('http://localhost/wp-admin/admin.php?page=cokama-migrate&tab=report')
PY
)"
load_screen give "$GIVE_URL" 'Let another site copy'
load_screen report "$REPORT_URL" 'Report'

NONCE="$(python3 - "$WORK/page.html" <<'PY'
import re, sys
html = open(sys.argv[1], encoding='utf-8', errors='replace').read()
m = re.search(r'"nonce":"([^"]+)"', html)
print(m.group(1) if m else '')
PY
)"
# Re-load give tab so the nonce in cokama_mgAdmin is present.
"${C[@]}" -o "$WORK/page.html" -L "$GIVE_URL" >/dev/null
NONCE="$(python3 - "$WORK/page.html" <<'PY'
import re, sys
html = open(sys.argv[1], encoding='utf-8', errors='replace').read()
m = re.search(r'cokama_mgAdmin\s*=\s*\{.*?"nonce":"([^"]+)"', html, re.S)
print(m.group(1) if m else '')
PY
)"
if [ -z "$NONCE" ]; then
	"${C[@]}" -o /dev/null http://localhost/wp-login.php
	"${C[@]}" -o /dev/null -d "log=smokeadmin&pwd=smoke-pass-123&testcookie=1&rememberme=forever&wp-submit=Log+In&redirect_to=http%3A%2F%2Flocalhost%2Fwp-admin%2F" http://localhost/wp-login.php
	"${C[@]}" -o "$WORK/page.html" -L "$GIVE_URL" >/dev/null
	NONCE="$(python3 - "$WORK/page.html" <<'PY'
import re, sys
html = open(sys.argv[1], encoding='utf-8', errors='replace').read()
m = re.search(r'cokama_mgAdmin\s*=\s*\{.*?"nonce":"([^"]+)"', html, re.S)
print(m.group(1) if m else '')
PY
)"
fi
if [ -n "$NONCE" ]; then
	code="$("${C[@]}" -o "$WORK/key.json" -w '%{http_code}' -X POST \
		--data-urlencode "action=cokama_mg_key_create" \
		--data-urlencode "nonce=$NONCE" \
		--data-urlencode "lifetime=24h" \
		"http://localhost/wp-admin/admin-ajax.php")"
	if [ "$code" = "200" ] && python3 - "$WORK/key.json" <<'PY'
import json, sys
data = json.load(open(sys.argv[1], encoding='utf-8'))
sys.exit(0 if data.get('success') and (data.get('data') or {}).get('key') else 1)
PY
	then
		pass "key_create dry run"
	else
		fail "key_create (HTTP $code) $(head -c 300 "$WORK/key.json")"
	fi
else
	fail "missing migrate nonce"
fi

docker exec "$WP" sh -c 'cat /tmp/wp-debug.log 2>/dev/null || true' > "$WORK/debug.log"
if grep -E 'cokama-migrate|cokama_mg' "$WORK/debug.log" > "$WORK/ours.log"; then
	fail "PHP notices from this plugin:"
	head -20 "$WORK/ours.log"
else
	pass "no PHP notices from this plugin"
fi

echo "   Result: $FAILS failure(s)"
exit "$FAILS"
