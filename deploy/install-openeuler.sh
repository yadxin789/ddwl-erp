#!/usr/bin/env bash
# ============================================================================
#  DDWL-ERP 一键部署（openEuler 24.03 LTS-SP4 + PHP 8.3 + MySQL 8 + nginx + HTTPS）
#
#  用法（root）：
#      cd /var/www/ddwl-erp
#      bash deploy/install-openeuler.sh
#
#  可选环境变量：
#      APP_HOST=192.168.2.102        站点 IP（决定证书 SAN 与 APP_URL）
#      APP_DIR=/var/www/ddwl-erp     代码目录
#      SKIP_SEED=1                   只迁移不灌演示数据
#      MYSQL_DB=erp MYSQL_USER=erp   库名/账号
#
#  幂等：重复执行不会重建已有证书、不会重置已有数据库密码、不会重复 seed。
# ============================================================================
set -euo pipefail

APP_HOST="${APP_HOST:-192.168.2.102}"
APP_DIR="${APP_DIR:-/var/www/ddwl-erp}"
MYSQL_DB="${MYSQL_DB:-erp}"
MYSQL_USER="${MYSQL_USER:-erp}"
CRED_DIR="/etc/ddwl-erp"
CRED_FILE="$CRED_DIR/db.env"
CA_DIR="/etc/pki/ddwl-erp"
CA_CERT="$CA_DIR/ca.crt"
CA_KEY="$CA_DIR/ca.key"
TLS_CERT="/etc/pki/tls/certs/ddwl-erp.crt"
TLS_KEY="/etc/pki/tls/private/ddwl-erp.key"
TLS_DAYS=825
SELF="$0"

log()  { echo -e "\n\033[1;34m==> $*\033[0m"; }
warn() { echo -e "\033[1;33m[WARN] $*\033[0m"; }
die()  { echo -e "\033[1;31m[FAIL] $*\033[0m"; exit 1; }

[[ $EUID -eq 0 ]] || die "请用 root 执行"
[[ -f "$APP_DIR/artisan" ]] || die "找不到 $APP_DIR/artisan，先 git clone 代码"

gen_secret() { openssl rand -base64 32 | tr -d '/+=' | head -c 28; }

# ----------------------------------------------------------------------------
log "1/11 安装依赖包（nginx / php-fpm / mysql-server / 工具）"
PKGS=(nginx php-fpm php-cli php-mbstring php-xml php-pdo php-mysqlnd php-gd php-bcmath php-intl php-zip php-opcache php-process unzip git policycoreutils-python-utils)
for p in "${PKGS[@]}"; do
    rpm -q "$p" >/dev/null 2>&1 || dnf install -y "$p" >/dev/null
done
rpm -q mysql-server >/dev/null 2>&1 || dnf install -y mysql-server >/dev/null

php -v | head -1
[[ "$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')" == "8.3" ]] || die "PHP 版本必须是 8.3"

# ----------------------------------------------------------------------------
log "2/11 启动 MySQL 并准备库与账号"
systemctl enable --now mysqld >/dev/null 2>&1 || systemctl enable --now mysql >/dev/null 2>&1
for i in $(seq 1 30); do mysqladmin ping >/dev/null 2>&1 && break; sleep 1; done
mysqladmin ping >/dev/null 2>&1 || die "mysqld 没起来，看 journalctl -u mysqld"

mkdir -p "$CRED_DIR"; chmod 700 "$CRED_DIR"

if [[ -f /root/.ddwl-erp-mysql-root ]]; then
    # shellcheck disable=SC1091
    source /root/.ddwl-erp-mysql-root
fi

mysql_root() {
    if [[ -n "${MYSQL_ROOT_PASSWORD:-}" ]]; then
        MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -h127.0.0.1 "$@"
    else
        mysql -uroot "$@"
    fi
}

if ! mysql_root -e 'SELECT 1' >/dev/null 2>&1; then
    TMP_PW=$(grep -o 'temporary password.*' /var/log/mysqld.log 2>/dev/null | tail -1 | awk '{print $NF}' || true)
    if [[ -n "$TMP_PW" ]] && MYSQL_PWD="$TMP_PW" mysql -uroot -h127.0.0.1 -e 'SELECT 1' >/dev/null 2>&1; then
        MYSQL_ROOT_PASSWORD=$(gen_secret)
        MYSQL_PWD="$TMP_PW" mysql -uroot -h127.0.0.1 -e "ALTER USER 'root'@'localhost' IDENTIFIED BY '${MYSQL_ROOT_PASSWORD}';"
        printf 'MYSQL_ROOT_PASSWORD=%s\n' "$MYSQL_ROOT_PASSWORD" > /root/.ddwl-erp-mysql-root
        chmod 600 /root/.ddwl-erp-mysql-root
        log "已从初始随机密码改为脚本生成密码，存于 /root/.ddwl-erp-mysql-root"
    else
        die "无法以 root 连接 MySQL，请手工确认 root 密码后写入 /root/.ddwl-erp-mysql-root"
    fi
fi

if [[ -f "$CRED_FILE" ]]; then
    # shellcheck disable=SC1090
    source "$CRED_FILE"
    log "复用已有数据库凭据（库 $MYSQL_DB / 账号 $DB_USERNAME）"
else
    DB_PASSWORD=$(gen_secret)
    DB_USERNAME="$MYSQL_USER"
    DB_DATABASE="$MYSQL_DB"
    cat > "$CRED_FILE" <<EOF
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=$DB_DATABASE
DB_USERNAME=$DB_USERNAME
DB_PASSWORD=$DB_PASSWORD
EOF
    chmod 600 "$CRED_FILE"
    log "已生成数据库凭据 $CRED_FILE"
fi

mysql_root <<SQL
CREATE DATABASE IF NOT EXISTS \`$MYSQL_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USERNAME'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
CREATE USER IF NOT EXISTS '$DB_USERNAME'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USERNAME'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$DB_USERNAME'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON \`$MYSQL_DB\`.* TO '$DB_USERNAME'@'localhost';
GRANT ALL PRIVILEGES ON \`$MYSQL_DB\`.* TO '$DB_USERNAME'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
MYSQL_PWD="$DB_PASSWORD" mysql -u"$DB_USERNAME" -h127.0.0.1 -e "USE \`$MYSQL_DB\`;" || die "应用账号连不上库"

# ----------------------------------------------------------------------------
log "3/11 内网 CA 与站点证书（SAN=IP:$APP_HOST）"
mkdir -p "$CA_DIR"; chmod 700 "$CA_DIR"

if [[ ! -f "$CA_CERT" || ! -f "$CA_KEY" ]]; then
    # 复用服务器上已存在的内网 CA（如 demo-website 留下的），避免新旧两套根证书
    if [[ -f /etc/pki/demo-website/ca.crt && -f /etc/pki/demo-website/ca.key ]]; then
        cp -a /etc/pki/demo-website/ca.crt "$CA_CERT"
        cp -a /etc/pki/demo-website/ca.key "$CA_KEY"
        [[ -f /etc/pki/demo-website/ca.srl ]] && cp -a /etc/pki/demo-website/ca.srl "$CA_DIR/ca.srl" || true
        log "复用既有内网 CA：/etc/pki/demo-website/ca.crt"
    else
        openssl req -x509 -newkey rsa:4096 -nodes -days 3650 \
            -subj "/C=CN/O=DDWL/CN=DDWL Internal CA" \
            -keyout "$CA_KEY" -out "$CA_CERT" >/dev/null 2>&1
        log "新建内网 CA：$CA_CERT（10 年有效）"
    fi
    chmod 600 "$CA_KEY"
fi
# CA 目录要能被 nginx 读取（/ca.crt 提供下载），私钥单独 600
chmod 755 "$CA_DIR"
chmod 644 "$CA_CERT"
chmod 600 "$CA_KEY"

if [[ ! -s "$TLS_CERT" || ! -s "$TLS_KEY" ]]; then
    openssl req -newkey rsa:2048 -nodes -subj "/C=CN/O=DDWL/CN=$APP_HOST" \
        -keyout "$TLS_KEY" -out /tmp/ddwl-erp.csr >/dev/null 2>&1
    cat > /tmp/ddwl-erp.ext <<EOF
basicConstraints=CA:FALSE
keyUsage=digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=IP:$APP_HOST
EOF
    openssl x509 -req -in /tmp/ddwl-erp.csr -CA "$CA_CERT" -CAkey "$CA_KEY" \
        -CAcreateserial -out "$TLS_CERT" -days "$TLS_DAYS" -sha256 \
        -extfile /tmp/ddwl-erp.ext >/dev/null 2>&1
    rm -f /tmp/ddwl-erp.csr /tmp/ddwl-erp.ext
    chmod 600 "$TLS_KEY"
    log "签发站点证书 $TLS_CERT（$TLS_DAYS 天）"
else
    log "站点证书已存在，跳过签发：$(openssl x509 -in "$TLS_CERT" -noout -enddate)"
fi
openssl verify -CAfile "$CA_CERT" "$TLS_CERT" >/dev/null || die "证书链校验失败"

# ----------------------------------------------------------------------------
log "4/11 生成 / 校正 .env"
if [[ ! -f "$APP_DIR/.env" ]]; then
    cp "$APP_DIR/deploy/env.production.example" "$APP_DIR/.env"
    APP_KEY="base64:$(openssl rand -base64 32)"
    sed -i "s|^APP_KEY=.*|APP_KEY=$APP_KEY|" "$APP_DIR/.env"
    sed -i "s|^APP_URL=.*|APP_URL=https://$APP_HOST|" "$APP_DIR/.env"
    sed -i "s|^DB_DATABASE=.*|DB_DATABASE=$MYSQL_DB|" "$APP_DIR/.env"
    sed -i "s|^DB_USERNAME=.*|DB_USERNAME=$DB_USERNAME|" "$APP_DIR/.env"
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$DB_PASSWORD|" "$APP_DIR/.env"
    sed -i "s|^ONLYOFFICE_PM_INTERNAL_URL=.*|ONLYOFFICE_PM_INTERNAL_URL=https://$APP_HOST|" "$APP_DIR/.env"
    log "已按模板生成 .env"
else
    log ".env 已存在，只校正 APP_URL / DB 段，其余保持"
    sed -i "s|^APP_URL=.*|APP_URL=https://$APP_HOST|" "$APP_DIR/.env"
    sed -i "s|^DB_HOST=.*|DB_HOST=127.0.0.1|" "$APP_DIR/.env"
    sed -i "s|^DB_DATABASE=.*|DB_DATABASE=$MYSQL_DB|" "$APP_DIR/.env"
    sed -i "s|^DB_USERNAME=.*|DB_USERNAME=$DB_USERNAME|" "$APP_DIR/.env"
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$DB_PASSWORD|" "$APP_DIR/.env"
fi
# sed -i 会把 .env 重建为 root:root，必须显式改回 root:nginx 640，
# 否则 nginx 读不到 APP_KEY：整站 500 且 config('app.url') 回落 localhost。
chown root:nginx "$APP_DIR/.env"
chmod 640 "$APP_DIR/.env"

# ----------------------------------------------------------------------------
log "5/11 composer 依赖（无 dev）"
cd "$APP_DIR"
if [[ ! -d vendor || composer.lock -nt vendor/composer/installed.json ]]; then
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress
else
    log "vendor 已是最新，跳过 composer install"
fi

# ----------------------------------------------------------------------------
log "6/11 数据库迁移与演示数据"
if [[ "${SKIP_SEED:-0}" == "1" ]]; then
    php artisan migrate --force --no-interaction
elif [[ "$(php artisan migrate:status --no-interaction 2>/dev/null | grep -c ' Ran' || true)" -eq 0 ]]; then
    php -d memory_limit=-1 artisan migrate --force --seed --no-interaction
else
    php -d memory_limit=-1 artisan migrate --force --no-interaction
    warn "库中已有迁移记录，跳过 seed（需要重建演示数据请手工 migrate:fresh --seed）"
fi

# ----------------------------------------------------------------------------
log "7/11 目录权限与 SELinux 上下文"
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public bootstrap/cache
chown -R nginx:nginx storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
chown -R root:nginx . 2>/dev/null || true
chown -R nginx:nginx storage bootstrap/cache
find . -path ./vendor -prune -o -type d -exec chmod 755 {} + 2>/dev/null || true

if command -v semanage >/dev/null 2>&1; then
    semanage fcontext -a -t httpd_sys_content_t "$APP_DIR(/.*)?" 2>/dev/null || true
    semanage fcontext -a -t httpd_sys_rw_content_t "$APP_DIR/storage(/.*)?" 2>/dev/null || \
        semanage fcontext -m -t httpd_sys_rw_content_t "$APP_DIR/storage(/.*)?" 2>/dev/null || true
    semanage fcontext -a -t httpd_sys_rw_content_t "$APP_DIR/bootstrap/cache(/.*)?" 2>/dev/null || \
        semanage fcontext -m -t httpd_sys_rw_content_t "$APP_DIR/bootstrap/cache(/.*)?" 2>/dev/null || true
    restorecon -R "$APP_DIR" >/dev/null 2>&1 || true
fi

php artisan storage:link --force >/dev/null 2>&1 || true

# ----------------------------------------------------------------------------
log "8/11 php-fpm 池 + nginx 站点"
install -m 644 "$APP_DIR/deploy/openeuler/php-fpm-ddwl-erp.conf" /etc/php-fpm.d/ddwl-erp.conf
install -m 644 "$APP_DIR/deploy/openeuler/nginx-ddwl-erp.conf" /etc/nginx/conf.d/ddwl-erp.conf

mkdir -p /var/log/php-fpm
touch /var/log/php-fpm/ddwl-erp-slow.log /var/log/php-fpm/ddwl-erp-error.log
chown nginx:nginx /var/log/php-fpm/ddwl-erp-*.log 2>/dev/null || true

# 80/443 属于 http_port_t 默认端口，无需为端口打标；仅确保防火墙放行
if systemctl is-active firewalld >/dev/null 2>&1; then
    firewall-cmd --permanent --add-service=http >/dev/null 2>&1 || true
    firewall-cmd --permanent --add-service=https >/dev/null 2>&1 || true
    firewall-cmd --reload >/dev/null 2>&1 || true
fi

nginx -t || die "nginx 配置校验失败"
systemctl enable nginx php-fpm >/dev/null 2>&1
systemctl restart php-fpm
systemctl restart nginx
sleep 2
[[ -S /run/php-fpm/ddwl-erp.sock ]] || die "php-fpm 没生成 /run/php-fpm/ddwl-erp.sock"

# ----------------------------------------------------------------------------
log "9/11 队列 worker 与定时任务"
install -m 644 "$APP_DIR/deploy/systemd/ddwl-erp-queue.service" /etc/systemd/system/ddwl-erp-queue.service
systemctl daemon-reload
systemctl enable --now ddwl-erp-queue >/dev/null 2>&1
systemctl restart ddwl-erp-queue

install -m 755 "$APP_DIR/deploy/ops/ddwl-erp-backup.sh" /usr/local/bin/ddwl-erp-backup
install -m 755 "$APP_DIR/deploy/ops/ddwl-erp-disk-guard.sh" /usr/local/bin/ddwl-erp-disk-guard
install -m 644 "$APP_DIR/deploy/cron/ddwl-erp" /etc/cron.d/ddwl-erp
chmod 644 /etc/cron.d/ddwl-erp
mkdir -p /var/backups/ddwl-erp
systemctl enable crond >/dev/null 2>&1 || true

# ----------------------------------------------------------------------------
log "10/11 生产缓存"
php artisan optimize:clear >/dev/null 2>&1 || true
php artisan config:cache >/dev/null
php artisan view:cache >/dev/null
php artisan route:cache >/dev/null 2>&1 || warn "route:cache 失败（存在闭包路由），已跳过"
chown -R nginx:nginx storage bootstrap/cache

# ----------------------------------------------------------------------------
log "11/11 自检"
bash "$APP_DIR/deploy/check.sh" || warn "自检有未通过项，见上"

log "部署完成：https://$APP_HOST/  （CA 下载：https://$APP_HOST/ca.crt）"