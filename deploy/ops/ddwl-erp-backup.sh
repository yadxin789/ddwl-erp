#!/usr/bin/env bash
# ============================================================================
#  DDWL-ERP 数据库备份（MySQL 逻辑备份）
#
#  安装位置：/usr/local/bin/ddwl-erp-backup（install-openeuler.sh 自动拷贝）
#  凭据文件：/etc/ddwl-erp/db.env（root 600，含 DB_PASSWORD）
#  输出目录：/var/backups/ddwl-erp/ddwl-erp-<时间戳>.sql.gz
#  保留策略：默认 14 天，超期自动删除
#  磁盘保护：剩余空间低于 15% 直接退出，不写坏备份
# ============================================================================
set -euo pipefail

APP_DIR="/var/www/ddwl-erp"
CRED_FILE="/etc/ddwl-erp/db.env"
BACKUP_DIR="/var/backups/ddwl-erp"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
MIN_FREE_PCT="${MIN_FREE_PCT:-15}"

log() { echo "[$(date '+%F %T')] $*"; }

if [[ ! -f "$CRED_FILE" ]]; then
    log "ERROR 缺少凭据文件 $CRED_FILE"
    exit 1
fi
# shellcheck disable=SC1090
source "$CRED_FILE"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-erp}"
DB_USERNAME="${DB_USERNAME:-erp}"
DB_PASSWORD="${DB_PASSWORD:-}"

# 磁盘余量检查（取备份目录所在分区）
mkdir -p "$BACKUP_DIR"
FREE_PCT=$(df -P "$BACKUP_DIR" | awk 'NR==2 {gsub("%","",$5); print 100-$5}')
if (( FREE_PCT < MIN_FREE_PCT )); then
    log "ERROR 分区剩余 ${FREE_PCT}% < ${MIN_FREE_PCT}%，跳过本次备份（先清磁盘）"
    exit 2
fi

STAMP=$(date +%Y%m%d-%H%M%S)
OUT="$BACKUP_DIR/ddwl-erp-$STAMP.sql.gz"
TMP="$OUT.part"

log "开始备份 $DB_DATABASE -> $OUT"
if MYSQL_PWD="$DB_PASSWORD" mysqldump \
        --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USERNAME" \
        --single-transaction --quick --routines --triggers --no-tablespaces \\
        --default-character-set=utf8mb4 \
        --databases "$DB_DATABASE" | gzip -6 > "$TMP"; then
    mv "$TMP" "$OUT"
    log "备份完成 $(du -h "$OUT" | cut -f1)"
else
    rm -f "$TMP"
    log "ERROR 备份失败"
    exit 3
fi

# 清理过期备份
DELETED=$(find "$BACKUP_DIR" -maxdepth 1 -name 'ddwl-erp-*.sql.gz' -type f -mtime "+$RETENTION_DAYS" -print -delete | wc -l)
log "清理过期备份 ${DELETED} 个（保留 ${RETENTION_DAYS} 天）"

# 备份目录自身也要防爆满：总量超过 5G 时只留最近 5 份
DIR_SIZE_MB=$(du -sm "$BACKUP_DIR" | cut -f1)
if (( DIR_SIZE_MB > 5120 )); then
    ls -1t "$BACKUP_DIR"/ddwl-erp-*.sql.gz 2>/dev/null | tail -n +6 | xargs -r rm -f
    log "备份目录 ${DIR_SIZE_MB}MB 超阈值，已只保留最近 5 份"
fi

log "结束"