#!/usr/bin/env bash
# ============================================================================
#  DDWL-ERP 更新发布（代码已在 /var/www/ddwl-erp，从远程拉最新后重建）
#
#  用法（root）：
#      bash deploy/deploy.sh            # 拉远程 main 并发布
#      bash deploy/deploy.sh --no-pull  # 只发布当前工作区
# ============================================================================
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/ddwl-erp}"
APP_HOST="${APP_HOST:-192.168.2.102}"
PULL=1
[[ "${1:-}" == "--no-pull" ]] && PULL=0

log() { echo -e "\n\033[1;34m==> $*\033[0m"; }
die() { echo -e "\033[1;31m[FAIL] $*\033[0m"; exit 1; }

[[ $EUID -eq 0 ]] || die "请用 root 执行"
cd "$APP_DIR"

log "1/8 维护模式"
php artisan down --render="errors::503" --retry=30 >/dev/null 2>&1 || php artisan down --retry=30 >/dev/null 2>&1 || true

cleanup() {
    php artisan up >/dev/null 2>&1 || true
}
trap cleanup EXIT

if [[ $PULL -eq 1 ]]; then
    log "2/8 拉取远程代码（GitHub 偶发卡住，超时重试）"
    for i in 1 2 3; do
        if timeout 120 git pull --ff-only origin main; then break; fi
        echo "  第 $i 次拉取失败/超时，5 秒后重试"; sleep 5
    done
    git log --oneline -1
else
    log "2/8 跳过拉取"
fi

log "3/8 composer（仅 lock 变更时）"
if [[ ! -d vendor || composer.lock -nt vendor/composer/installed.json ]]; then
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress
else
    echo "  vendor 已最新，跳过"
fi

log "4/8 数据库迁移"
php -d memory_limit=-1 artisan migrate --force --no-interaction

log "5/8 权限与 SELinux"
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs storage/app/public bootstrap/cache
chown root:nginx .env && chmod 640 .env
chown -R nginx:nginx storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache
restorecon -R storage bootstrap/cache >/dev/null 2>&1 || true
php artisan storage:link --force >/dev/null 2>&1 || true

log "6/8 重建缓存"
php artisan optimize:clear >/dev/null 2>&1 || true
php artisan config:cache >/dev/null
php artisan view:cache >/dev/null
php artisan route:cache >/dev/null 2>&1 || echo "  route:cache 跳过（闭包路由）"
chown -R nginx:nginx storage bootstrap/cache

log "7/8 重启服务"
systemctl restart php-fpm
systemctl restart nginx
systemctl restart ddwl-erp-queue

log "8/8 自检"
php artisan up >/dev/null 2>&1 || true
trap - EXIT
bash "$APP_DIR/deploy/check.sh" || echo -e "\033[1;33m[WARN] 自检有失败项，见上\033[0m"
echo -e "\n\033[1;32m发布完成：https://$APP_HOST/\033[0m"