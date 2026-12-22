#!/usr/bin/env bash
# deploy_gs_vps_iwan2.sh — siapkan/deploy GS Appraisal (gs-app) ke vps-iwan2 (10.10.110.67, Docker).
#
#   bash deploy_gs_vps_iwan2.sh --precheck     # cuma memeriksa host & kesiapan (read-only)
#   bash deploy_gs_vps_iwan2.sh --go           # deploy penuh (rsync, build, up, migrate, import 2025, 2026, admin)
#   bash deploy_gs_vps_iwan2.sh --verify       # ukur hasil (HTTP, container, angka DB)
#   bash deploy_gs_vps_iwan2.sh --rollback     # stop gs-app saja (data mysql & evidence tidak dihapus)
#
# Host: vps-iwan2 = rachmanj@10.10.110.67. Aplikasi lain di host ini (maju-app, maju-mysql, paperclip-td) TIDAK disentuh.
set -euo pipefail

HOST="rachmanj@10.10.110.67"
REMOTE_DIR="/home/rachmanj/docker-apps/gs-app"
LOCAL_REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT=3011
SSH="ssh -o BatchMode=yes -o ConnectTimeout=20 $HOST"
STAMP="$(date +%Y%m%d_%H%M)"

log() { printf '%s\n' "$*"; }
rsh() { $SSH "$@"; }

precheck() {
  log "== PRECHECK vps-iwan2 =="
  $SSH "bash -s" <<'EOS'
docker --version | head -1
docker compose version | head -1
free -m | sed -n 2p
df -h / | tail -1
echo "-- port 3011 --"
ss -ltn 2>/dev/null | grep -E ':3011\b' || echo '  port 3011 BEBAS'
echo "-- container lain (jangan disentuh) --"
docker ps --format '{{.Names}}' | tr '\n' ' '; echo
echo "-- direktori deploy --"
[ -d /home/rachmanj/docker-apps/gs-app ] && ls -la /home/rachmanj/docker-apps/gs-app || echo '  belum ada (deploy pertama)'
echo "-- registry --"
timeout 10 curl -s -o /dev/null -w '  registry HTTP %{http_code}\n' https://registry-1.docker.io/v2/ || echo '  registry tidak terjangkau'
EOS
  log "== PRECHECK selesai =="
}

gen_env() {
  log "-- siapkan .env (compose) + env (Laravel) --"
  $SSH "bash -s" <<'EOS'
set -e
cd /home/rachmanj/docker-apps/gs-app
if [ ! -f .env ]; then
  GP=$(openssl rand -hex 12); GR=$(openssl rand -hex 12)
  printf 'GS_DB_PASSWORD=%s\nGS_DB_ROOT_PASSWORD=%s\n' "$GP" "$GR" > .env
  chmod 600 .env
  echo '  .env (compose) dibuat'
else
  echo '  .env (compose) sudah ada'
fi
if [ ! -f env ]; then
  GP=$(grep '^GS_DB_PASSWORD=' .env | cut -d= -f2-)
  K=$(openssl rand -base64 32)
  AP="AdminGs-$(openssl rand -hex 4)!"
  cp src/deploy/env.prod.example env
  sed -i "s|^APP_KEY=.*|APP_KEY=base64:$K|" env
  sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$GP|" env
  sed -i "s|^GS_ADMIN_PASSWORD=.*|GS_ADMIN_PASSWORD=$AP|" env
  chmod 600 env
  echo '  env (Laravel) dibuat (APP_KEY, DB_PASSWORD, GS_ADMIN_PASSWORD acak, file 600)'
else
  echo '  env (Laravel) sudah ada'
fi
EOS
}

dump_if_exists() {
  $SSH "bash -s" <<EOS
if docker ps --format '{{.Names}}' | grep -qx gs-mysql; then
  mkdir -p /home/rachmanj/backups
  docker exec gs-mysql sh -c 'mysqldump -uroot -p"\$MYSQL_ROOT_PASSWORD" --single-transaction gs_appraisal' \
    > /home/rachmanj/backups/gs_appraisal_pre_${STAMP}.sql 2>/dev/null || true
  ls -l /home/rachmanj/backups/gs_appraisal_pre_${STAMP}.sql 2>/dev/null || true
else
  echo '  belum ada gs-mysql (deploy pertama): tidak ada yang di-dump'
fi
EOS
}

go() {
  log "== DEPLOY gs-app -> vps-iwan2 ($STAMP) =="
  precheck
  log "-- siapkan direktori $REMOTE_DIR --"
  rsh "mkdir -p $REMOTE_DIR/src $REMOTE_DIR/evidence $REMOTE_DIR/mysql-data"
  dump_if_exists
  log "-- rsync kode --"
  rsync -az --delete \
    --exclude '.git' --exclude 'vendor' --exclude 'node_modules' \
    --exclude 'storage/logs/*' --exclude 'storage/framework/cache/*' --exclude 'storage/framework/sessions/*' \
    --exclude 'storage/framework/views/*' --exclude 'storage/app/evidence/*' \
    --exclude 'docs' --exclude '.env' --exclude 'mysql-data' --exclude 'evidence' \
    "$LOCAL_REPO/" "$HOST:$REMOTE_DIR/src/"
  rsh "cp $REMOTE_DIR/src/deploy/Dockerfile $REMOTE_DIR/src/Dockerfile && cp $REMOTE_DIR/src/deploy/docker-compose.yml $REMOTE_DIR/docker-compose.yml"
  gen_env
  log "-- build & up (maju-app tidak disentuh) --"
  $SSH "bash -s" <<'EOS'
set -e
cd /home/rachmanj/docker-apps/gs-app
docker compose build gs-app 2>&1 | tail -5
docker compose up -d 2>&1 | tail -8
EOS
  log "-- izin storage --"
  $SSH "bash -s" <<'EOS'
cd /home/rachmanj/docker-apps/gs-app
docker exec -u root gs-app mkdir -p \
  /var/www/html/storage/app/evidence /var/www/html/storage/logs \
  /var/www/html/storage/framework /var/www/html/bootstrap/cache 2>/dev/null || true
docker exec -u root gs-app chown -R www-data:www-data \
  /var/www/html/storage/app/evidence /var/www/html/storage/logs \
  /var/www/html/storage/framework /var/www/html/bootstrap/cache \
  || echo '  PERINGATAN: chown storage gagal (periksa container/direktori)'
docker exec -u root gs-app chmod -R u+rwX,g+rwX /var/www/html/storage /var/www/html/bootstrap/cache \
  || echo '  PERINGATAN: chmod storage gagal (periksa container/direktori)'
EOS
  log "-- tunggu gs-mysql sehat --"
  $SSH "bash -s" <<'EOS'
for i in $(seq 1 40); do
  st=$(docker inspect -f '{{.State.Health.Status}}' gs-mysql 2>/dev/null || echo starting)
  if [ "$st" = healthy ]; then echo '  gs-mysql healthy'; break; fi
  sleep 3
done
EOS
  log "-- migrasi + data awal --"
  $SSH "bash -s" <<'EOS'
set -e
cd /home/rachmanj/docker-apps/gs-app
docker exec gs-app php artisan migrate --force 2>&1 | tail -5
KP=$(docker exec gs-app php artisan tinker --execute='echo \App\Models\Kpi::count();' 2>/dev/null | tail -1)
echo "  kpi awal=$KP"
if [ "$KP" = "0" ]; then
  docker exec gs-app php artisan gs:import-2025 --fresh 2>&1 | tail -8
else
  echo '  impor 2025 dilewati (sudah ada)'
fi
Y26=$(docker exec gs-app php artisan tinker --execute='echo \App\Models\AppraisalYear::where("year",2026)->count();' 2>/dev/null | tail -1)
if [ "$Y26" = "0" ]; then
  docker exec gs-app php artisan gs:copy-year 2025 2026 2>&1 | tail -3
else
  echo '  tahun 2026 sudah ada'
fi
U=$(docker exec gs-app php artisan tinker --execute='echo \App\Models\User::count();' 2>/dev/null | tail -1)
if [ "$U" = "0" ]; then
  docker exec gs-app php artisan db:seed --class=AdminUserSeeder --force 2>&1 | tail -3
else
  echo '  user admin sudah ada (seeder dilewati)'
fi
EOS
  verify
}

verify() {
  log "== VERIFY =="
  $SSH "bash -s" <<EOS
docker ps --filter name=gs-app --filter name=gs-mysql --format '{{.Names}}	{{.Status}}	{{.Ports}}'
curl -s -o /dev/null -w '  HTTP http://127.0.0.1:${PORT}/login -> %{http_code}\n' http://127.0.0.1:${PORT}/login
curl -s -o /dev/null -w '  HTTP / (tanpa sesi) -> %{http_code} -> %{redirect_url}\n' http://127.0.0.1:${PORT}/
docker exec gs-mysql sh -c 'mysql -uroot -p"\$MYSQL_ROOT_PASSWORD" -N -B gs_appraisal -e "select concat(\"  kpi=\",count(*)) from kpis; select concat(\"  kategori=\",count(*)) from kpi_categories; select concat(\"  tahun=\",group_concat(concat(year,\":\",status))) from appraisal_years; select concat(\"  users=\",count(*)) from users; select concat(\"  nilai_bulan=\",count(*)) from kpi_month_values;"' 2>/dev/null
docker exec -u www-data gs-app sh -c 'd=/var/www/html/storage/app/evidence; mkdir -p \$d/.probe && touch \$d/.probe/x && rm -rf \$d/.probe && echo "  evidence writable: ya"' \
  || echo "  evidence writable: TIDAK"
EOS
  log "== VERIFY selesai =="
}

rollback() {
  log "== ROLLBACK: matikan gs-app saja (volume & DB tetap) =="
  rsh "cd $REMOTE_DIR && docker compose stop gs-app && echo '  gs-app dihentikan'"
}

case "${1:-}" in
  --precheck) precheck ;;
  --go) go ;;
  --verify) verify ;;
  --rollback) rollback ;;
  *) echo "pakai: $0 --precheck | --go | --verify | --rollback"; exit 2 ;;
esac
