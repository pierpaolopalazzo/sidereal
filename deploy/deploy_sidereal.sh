#!/usr/bin/env bash
# Deploy SIDEREAL — SQLite, porta configurabile, dietro Basic Auth.
# Idempotente e non invasivo verso altri vhost: aggiunge solo Listen $PORT + un vhost dedicato.
# Uso (sul server):  bash deploy_sidereal.sh
# Config via variabili d'ambiente (con default). Imposta almeno HT_PASS:
#   HT_USER=admin HT_PASS='<password-forte>' PORT=82 bash deploy_sidereal.sh
set -euo pipefail

APP_DIR=${APP_DIR:-/var/www/sidereal}
PORT=${PORT:-82}
BUNDLE=${BUNDLE:-/tmp/sidereal_app.tar.gz}
HT_USER=${HT_USER:-sidereal}
HT_PASS=${HT_PASS:-changeme}   # sovrascrivi con una password reale via ambiente

echo "==> 1. Estensioni PHP (MES gira su MySQL: pdo_sqlite può mancare)"
apt-get update -qq
apt-get install -y -qq php-sqlite3 php-mbstring

echo "==> 2. Codice applicazione in $APP_DIR"
mkdir -p "$APP_DIR"
tar -xzf "$BUNDLE" -C "$APP_DIR"
mkdir -p "$APP_DIR/storage/database" "$APP_DIR/storage/isee"

echo "==> 3. .env (SQLite)"
cat > "$APP_DIR/.env" <<'ENV'
SID_DB_DRIVER="sqlite"
SID_SQLITE_PATH="storage/database/sidereal.sqlite"
SID_APP_TITLE="SIDEREAL — Prototipo TRL-4"
ENV

echo "==> 4. Basic Auth htaccess ($HT_USER)"
# bcrypt via PHP: Apache 2.4 lo supporta in AuthUserFile, niente binario htpasswd.
HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT);' "$HT_PASS")
printf '%s:%s\n' "$HT_USER" "$HASH" > "$APP_DIR/.htpasswd"
cat > "$APP_DIR/public/.htaccess" <<HTA
AuthType Basic
AuthName "SIDEREAL — accesso riservato"
AuthUserFile $APP_DIR/.htpasswd
Require valid-user
HTA

echo "==> 5. Permessi (www-data)"
chown -R www-data:www-data "$APP_DIR"

echo "==> 6. Heavy seed (crea la SQLite di proprietà www-data)"
sudo -u www-data php "$APP_DIR/resources/install.php" heavy

echo "==> 7. Apache: Listen $PORT + vhost dedicato (MES :81 intatto)"
grep -qE "^[[:space:]]*Listen[[:space:]]+$PORT([[:space:]]|$)" /etc/apache2/ports.conf \
  || echo "Listen $PORT" >> /etc/apache2/ports.conf
cat > /etc/apache2/sites-available/sidereal.conf <<VHOST
<VirtualHost *:$PORT>
    DocumentRoot $APP_DIR/public
    DirectoryIndex index.php index.html
    <Directory $APP_DIR/public>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog \${APACHE_LOG_DIR}/sidereal_error.log
    CustomLog \${APACHE_LOG_DIR}/sidereal_access.log combined
</VirtualHost>
VHOST
a2enmod auth_basic authn_file authz_user >/dev/null 2>&1 || true
a2ensite sidereal >/dev/null

echo "==> 8. Firewall locale (se ufw attivo)"
if command -v ufw >/dev/null && ufw status 2>/dev/null | grep -q "Status: active"; then
  ufw allow "$PORT"/tcp || true
fi

echo "==> 9. Verifica config e reload"
apache2ctl configtest
systemctl reload apache2

echo
echo "FATTO. → http://<server>:$PORT/   Basic Auth utente: '$HT_USER' (password impostata via HT_PASS)."
echo "Se non risponde da fuori: apri la porta $PORT nel firewall (cloud e/o host)."
