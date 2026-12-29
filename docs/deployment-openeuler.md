# DDWL-ERP 部署手册（openEuler 24.03 + PHP 8.3 + MySQL 8 + nginx + HTTPS）

> 目标服务器：`192.168.2.102`（hostname `dedao-erp`，内网）
> 站点入口：`https://192.168.2.102/`（443，80 只做 301）

## 1. 拓扑

| 项 | 取值 |
|---|---|
| 代码目录 | `/var/www/ddwl-erp` |
| 仓库 | `https://github.com/yadxin789/ddwl-erp.git`（main） |
| PHP | 8.3.x（`php-fpm`，池名 `ddwl-erp`，socket `/run/php-fpm/ddwl-erp.sock`） |
| 数据库 | MySQL 8.0，库 `erp`，账号 `erp`，凭据 `/etc/ddwl-erp/db.env`（root 600） |
| Web | nginx，站点 `/etc/nginx/conf.d/ddwl-erp.conf` |
| 证书 | CA `/etc/pki/ddwl-erp/ca.crt`（+`ca.key` 仅服务器）；站点证书 `/etc/pki/tls/certs/ddwl-erp.crt`（SAN=IP:192.168.2.102，825 天） |
| 队列 | systemd `ddwl-erp-queue`（日志走 journal） |
| 定时 | `/etc/cron.d/ddwl-erp` → `schedule:run` 每分钟；02:10 备份；每 10 分钟磁盘守卫 |
| 备份 | `/var/backups/ddwl-erp/`（保留 14 天，目录超 5G 只留最近 5 份） |

## 2. 一键部署

```bash
sudo -i
cd /var/www
git clone https://github.com/yadxin789/ddwl-erp.git ddwl-erp
cd ddwl-erp
bash deploy/install-openeuler.sh          # 装包 / 建库 / 签证书 / 写 .env / 迁移+灌数 / 起服务
```

可调环境变量：

```bash
APP_HOST=192.168.2.102 \
APP_DIR=/var/www/ddwl-erp \
SKIP_SEED=1 \
bash deploy/install-openeuler.sh
```

脚本幂等：已有证书不重签、已有 DB 密码不重置、已有迁移记录不重复 seed。

## 3. 日常更新

```bash
cd /var/www/ddwl-erp
bash deploy/deploy.sh            # 自动 down → git pull → composer → migrate → 缓存 → 重启 → up → 自检
bash deploy/check.sh             # 只自检
```

> 服务器 `git pull` 到 GitHub 偶发卡住，`deploy.sh` 已用 `timeout 120` 包住并重试 3 次。

## 4. 客户端信任内网 CA

1. 浏览器访问 `http://192.168.2.102/ca.crt`（或 `https://` 忽略告警下载）拿到 `ddwl-erp-ca.crt`；
2. Windows：双击 → 安装证书 → 本地计算机 → 受信任的根证书颁发机构；
3. **完全退出浏览器再打开**（Chrome/Edge 启动时读一次证书库），之后 `https://192.168.2.102` 不再提示不安全。

## 5. 已知坑（都已在脚本里处理）

| 坑 | 现象 | 处理 |
|---|---|---|
| `sed -i` 改 `.env` | 属主变 `root:root`，nginx 读不到 APP_KEY | 整站 500、`APP_URL` 回落 localhost；脚本末尾强制 `chown root:nginx` + `chmod 640` |
| SELinux Enforcing | php-fpm 写 `storage/`、`bootstrap/cache` 被拒 | `semanage fcontext -t httpd_sys_rw_content_t` + `restorecon` |
| systemd 服务写 `storage/logs` | 日志报 Permission denied | 队列 worker 日志改走 journal：`journalctl -u ddwl-erp-queue -f` |
| `schedule:run` 缺失 | 研发截止提醒、供应商评分、电商拉单全部不跑 | `/etc/cron.d/ddwl-erp` 每分钟驱动，`check.sh` 会报缺 |
| 端口 443 | SELinux 非标准端口拦截 | 443/80 属 `http_port_t` 默认放行，无需 semanage；firewalld 需 `--add-service=https` |
| MySQL 8 初始密码 | 首次 `mysql -uroot` 被拒 | 脚本先试空密码，失败则从 `/var/log/mysqld.log` 取临时密码并改成生成密码（存 `/root/.ddwl-erp-mysql-root`） |

## 6. 常用运维

```bash
systemctl status ddwl-erp-queue          # 队列
journalctl -u ddwl-erp-queue -f          # 队列日志
tail -f /var/www/ddwl-erp/storage/logs/laravel-$(date +%F).log
/usr/local/bin/ddwl-erp-backup           # 手工立即备份
/usr/local/bin/ddwl-erp-disk-guard       # 手工跑磁盘守卫
mysql -uerp -p erp                       # 进库（密码见 /etc/ddwl-erp/db.env）
```

## 7. 回滚

```bash
cd /var/www/ddwl-erp
git log --oneline -10
git reset --hard <commit>
bash deploy/deploy.sh --no-pull
```

数据库回滚：`/var/backups/ddwl-erp/ddwl-erp-<时间戳>.sql.gz` 用 `zcat | mysql -uerp -p erp` 恢复。