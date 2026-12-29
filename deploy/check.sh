#!/usr/bin/env bash
# ============================================================================
#  DDWL-ERP 自检（部署后 / 每次更新后跑一遍）
#
#  用法：bash deploy/check.sh
#  退出码：0 全通过；1 有失败项
# ============================================================================
set -uo pipefail

APP_HOST="${APP_HOST:-192.168.2.102}"
APP_DIR="${APP_DIR:-/var/www/ddwl-erp}"
URL="https://$APP_HOST"

PASS=0; FAIL=0
ok()   { echo -e "  \033[1;32m[OK]\033[0m   $*"; PASS=$((PASS+1)); }
bad()  { echo -e "  \033[1;31m[FAIL]\033[0m $*"; FAIL=$((FAIL+1)); }
head_() { echo -e "\n\033[1;34m$*\033[0m"; }

head_ "1. 基础服务"
for svc in nginx php-fpm mysqld crond; do
    if systemctl is-active --quiet "$svc"; then ok "$svc active"; else bad "$svc 未运行"; fi
done
systemctl is-active --quiet ddwl-erp-queue && ok "ddwl-erp-queue active" || bad "ddwl-erp-queue 未运行"

head_ "2. PHP 与扩展"
V=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
[[ "$V" == "8.3" ]] && ok "PHP $V" || bad "PHP 版本 $V != 8.3"
for ext in pdo_mysql mbstring openssl intl bcmath gd zip opcache; do
    php -m | grep -qi "$ext" && ok "ext $ext" || bad "缺少扩展 $ext"
done

head_ "3. 数据库"
if [[ -f /etc/ddwl-erp/db.env ]]; then
    set -a; source /etc/ddwl-erp/db.env; set +a
    if MYSQL_PWD="$DB_PASSWORD" mysql -u"$DB_USERNAME" -h"${DB_HOST:-127.0.0.1}" -e "SELECT 1" "$DB_DATABASE" >/dev/null 2>&1; then
        ok "应用账号可连 $DB_DATABASE"
        CNT=$(MYSQL_PWD="$DB_PASSWORD" mysql -N -u"$DB_USERNAME" -h"${DB_HOST:-127.0.0.1}" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_DATABASE'")
        (( CNT > 50 )) && ok "表数量 $CNT" || bad "表数量偏少（$CNT），迁移可能未完成"
        UC=$(MYSQL_PWD="$DB_PASSWORD" mysql -N -u"$DB_USERNAME" -h"${DB_HOST:-127.0.0.1}" -e "SELECT COUNT(*) FROM users" "$DB_DATABASE" 2>/dev/null || echo 0)
        (( UC > 0 )) && ok "users 条数 $UC" || bad "users 表为空，seed 未执行"
    else
        bad "应用账号连不上库（检查 /etc/ddwl-erp/db.env）"
    fi
else
    bad "缺少 /etc/ddwl-erp/db.env"
fi

head_ "4. 站点与证书"
CODE=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 15 "$URL/")
[[ "$CODE" == "200" ]] && ok "GET $URL/ → 200" || bad "GET $URL/ → $CODE"
code_login=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 15 "$URL/login")
[[ "$code_login" == "200" ]] && ok "GET $URL/login → 200" || bad "GET $URL/login → $code_login"
CODE301=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://$APP_HOST/")
[[ "$CODE301" == "301" ]] && ok "http → https 301" || bad "http 未跳转（$CODE301）"
if openssl verify -CAfile /etc/pki/ddwl-erp/ca.crt /etc/pki/tls/certs/ddwl-erp.crt >/dev/null 2>&1; then
    ok "证书链校验通过（$(openssl x509 -in /etc/pki/tls/certs/ddwl-erp.crt -noout -enddate | cut -d= -f2)）"
else
    bad "证书链校验失败"
fi
curl -sk --max-time 10 "$URL/" | grep -q 'DDWL-ERP' && ok "首页含 DDWL-ERP 标识" || bad "首页未出现 DDWL-ERP"

head_ "5. 文件权限"
[[ "$(stat -c '%U:%G %a' "$APP_DIR/.env")" == "root:nginx 640" ]] && ok ".env 权限 root:nginx 640" || bad ".env 权限 $(stat -c '%U:%G %a' "$APP_DIR/.env")，nginx 可能读不到 APP_KEY"
[[ -w "$APP_DIR/storage/logs" ]] && ok "storage 可写" || bad "storage 不可写"

head_ "6. 队列与定时任务"
[[ -f /etc/cron.d/ddwl-erp ]] && ok "/etc/cron.d/ddwl-erp 存在" || bad "缺少 cron 文件（schedule:run 不会跑）"
[[ -x /usr/local/bin/ddwl-erp-backup ]] && ok "备份脚本已安装" || bad "缺少 /usr/local/bin/ddwl-erp-backup"
[[ -x /usr/local/bin/ddwl-erp-disk-guard ]] && ok "磁盘守卫已安装" || bad "缺少 /usr/local/bin/ddwl-erp-disk-guard"
PENDING=$(cd "$APP_DIR" && php artisan queue:monitor default --max=500 2>/dev/null | tail -1 || true)
[[ -n "$PENDING" ]] && ok "队列可查询：$PENDING" || echo "  [SKIP] 队列监控不支持"

head_ "7. 磁盘与备份"
USED=$(df -P / | awk 'NR==2 {gsub("%","",$5); print $5}')
(( USED < 85 )) && ok "根分区使用率 ${USED}%" || bad "根分区使用率 ${USED}%（≥85%）"
ls -1 /var/backups/ddwl-erp/ddwl-erp-*.sql.gz >/dev/null 2>&1 && ok "已存在数据库备份" || echo "  [INFO] 暂无备份文件（首次 02:10 后生成）"

head_ "8. 日志尾部（最近 20 行）"
tail -n 20 "$APP_DIR/storage/logs/laravel.log" 2>/dev/null | grep -E 'ERROR|CRITICAL' && bad "应用日志有错误" || ok "应用日志无 ERROR"

echo
echo "=========== 通过 $PASS 项，失败 $FAIL 项 ==========="
[[ $FAIL -eq 0 ]]