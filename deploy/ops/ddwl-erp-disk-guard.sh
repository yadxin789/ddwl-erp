#!/usr/bin/env bash
# ============================================================================
#  DDWL-ERP 磁盘防爆满守卫
#
#  安装位置：/usr/local/bin/ddwl-erp-disk-guard（install-openeuler.sh 自动拷贝）
#  策略（按根分区使用率分档，只清可再生的东西，绝不动数据库与业务上传文件）：
#    >= 80%  清 Laravel 日志（保留 3 天）、清框架缓存与编译视图、清 php-fpm 慢日志
#    >= 90%  额外清理 /var/backups/ddwl-erp 中 3 天前的备份、清 journal 到 200M、
#            清 nginx 轮转历史
#    >= 95%  写一条 ERROR 到应用日志并退出非 0（由 cron 邮件/巡检发现）
#  业务上传目录 storage/app/public 永不清理。
# ============================================================================
set -uo pipefail

APP_DIR="/var/www/ddwl-erp"
BACKUP_DIR="/var/backups/ddwl-erp"
THRESHOLD_WARN=80
THRESHOLD_HIGH=90
THRESHOLD_CRIT=95

log() { echo "[$(date '+%F %T')] $*"; }

USED_PCT=$(df -P / | awk 'NR==2 {gsub("%","",$5); print $5}')
log "根分区使用率 ${USED_PCT}%"

if (( USED_PCT < THRESHOLD_WARN )); then
    log "低于 ${THRESHOLD_WARN}%，无需处理"
    exit 0
fi

collect() {
    local target="$1" find_args="$2"
    [[ -e "$target" ]] || return 0
    # shellcheck disable=SC2086
    find "$target" $find_args -type f -print -delete 2>/dev/null | while read -r f; do :; done
}

log "触发清理：应用日志（保留 3 天）"
collect "$APP_DIR/storage/logs" "-maxdepth 1 -name '*.log' -mtime +3"
: > "$APP_DIR/storage/logs/laravel.log" 2>/dev/null || true

log "触发清理：框架缓存与编译视图"
rm -rf "$APP_DIR"/storage/framework/cache/data/* 2>/dev/null
rm -rf "$APP_DIR"/storage/framework/views/*.php 2>/dev/null
rm -rf "$APP_DIR"/storage/framework/sessions/* 2>/dev/null

log "触发清理：php-fpm 慢日志 / nginx 访问日志轮转历史"
: > /var/log/php-fpm/ddwl-erp-slow.log 2>/dev/null || true
find /var/log/nginx -maxdepth 1 -name 'ddwl-erp.*.gz' -mtime +3 -delete 2>/dev/null

if (( USED_PCT >= THRESHOLD_HIGH )); then
    log "高水位：清理 3 天前备份与 journal"
    find "$BACKUP_DIR" -maxdepth 1 -name 'ddwl-erp-*.sql.gz' -mtime +3 -delete 2>/dev/null

    if command -v journalctl >/dev/null 2>&1; then
        journalctl --vacuum-size=200M >/dev/null 2>&1 || true
    fi

    find /var/log -maxdepth 2 -name '*.gz' -mtime +7 -delete 2>/dev/null
    find /var/log -maxdepth 2 -name '*.1' -mtime +7 -delete 2>/dev/null
fi

AFTER=$(df -P / | awk 'NR==2 {gsub("%","",$5); print $5}')
log "清理后根分区使用率 ${AFTER}%"

if (( AFTER >= THRESHOLD_CRIT )); then
    log "CRITICAL 磁盘使用率 ${AFTER}% >= ${THRESHOLD_CRIT}%，需要人工介入"
    /usr/bin/php "$APP_DIR/artisan" tinker --execute="logger()->error('磁盘使用率 ${AFTER}% 超过 ${THRESHOLD_CRIT}%，需人工清理');" >/dev/null 2>&1 || true
    exit 1
fi

exit 0