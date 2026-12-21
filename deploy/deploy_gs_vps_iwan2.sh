#!/usr/bin/env bash
# deploy_gs_vps_iwan2.sh — siapkan/deploy GS Appraisal (gs-app) ke vps-iwan2 (10.10.110.67, Docker).
#
#   bash deploy_gs_vps_iwan2.sh --precheck     # cuma memeriksa host & kesiapan (read-only)
#   bash deploy_gs_vps_iwan2.sh --go           # deploy penuh (rsync, build, up, migrate, import 2025, 2026, admin)
#   bash deploy_gs_vps_iwan2.sh --verify       # ukur hasil (HTTP, container, angka DB)
#   bash deploy_gs_vps_iwan2.sh --rollback     # docker compose down gs-app (data mysql & evidence tidak dihapus)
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
  rsh 'docker --version | head -1; docker compose version | head -1'
  rsh 'free -m | sed -n 2p; df -h / | tail -1'
  log "-- port $PORT (harus belum dipakai gs-app) --"
  rsh "ss -ltn 2>/dev/null | grep -E ':${PORT}\\b' || echo '  port $PORT BEBAS'"
  log "-- container lain (jangan disentuh) --"
  rsh "docker ps --format '{{.Names}}' | tr '\n' ' '; echo"
  log "-- direktori deploy --"
  rsh "[ -d $REMOTE_DIR ] && ls -la $REMOTE_DIR || echo '  belum ada (deploy pertama)'"
  log "-- registry --"
  rsh "timeout 10 curl -s -o /dev/null -w '  registry HTTP %{http_code}\n' https://registry-1.docker.io/v2/ || echo '  registry tidak terjangkau'"
  log "== PRECHECK selesai =="
}

gen_env() {
  # buat .env (compose) + env (Laravel) kalau belum ada. Kredensial dibuat random di host.
  rsh "set -e; cd $REMOTE_DIR
    if [ ! -f .env ]; then
      GP=\$(openssl rand -hex 12); GR=\$(openssl rand -hex 12)
      printf 'GS_DB_PASSWORD=%s\nGS_DB_ROOT_PASSWORD=%s\n' \"\$GP\" \"\$GR\" > .env
      chmod 600 .env
      echo '  .env (compose) dibuat'
    else echo '  .env (compose) sudah ada'; fi
    if [ ! -f env ]; then
      GP=\$(grep '^GS_DB_PASSWORD=' .env | cut -d= -f2-)
      K=\$(openssl rand -base64 32)
      AP\=\"AdminGs-\$(openssl rand -hex 4)!\"
      cp src/deploy/env.prod.example env
      sed -i \"s|^APP_KEY=.*|APP_KEY=base64:\$K|\" env
      sed -i \"s|^DB_PASSWORD=.*|DB_PASSWORD=\$GP|\" env
      sed -i \"s|^GS_ADMIN_PASSWORD=.*|GS_ADMIN_PASSWORD=\$AP|\" env
      chmod 600 env
      echo \"  env (Laravel) dibuat; sandi admin awal tersimpan di env (GS_ADMIN_PASSWORD)\"
    else echo '  env (Laravel) sudah ada'; fi"
}

dump_if_exists() {
  rsh "if docker ps --format '{{.Names}}' | grep -qx gs-mysql; then
         mkdir -p /home/rachmanj/backups
         docker exec gs-mysql sh -c 'mysqldump -uroot -p\"\$MYSQL_ROOT_PASSWORD\" --single-transaction gs_appraisal' \
           > /home/rachmanj/backups/gs_appraisal_pre_${STAMP}.sql 2>/dev/null || true
         ls -l /home/rachmanj/backups/gs_appraisal_pre_${STAMP}.sql 2>/dev/null || true
       else echo '  belum ada gs-mysql (deploy pertama): tidak ada yang di-dump'; fi"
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
    --exclude 'docs' --exclude '.env' \
    "$LOCAL_REPO/" "$HOST:$REMOTE_DIR/src/"
  rsh "cp $REMOTE_DIR/src/deploy/Dockerfile $REMOTE_DIR/src/Dockerfile && cp $REMOTE_DIR/src/deploy/docker-compose.yml $REMOTE_DIR/docker-compose.yml"
  gen_env
  log "-- build & up (maju-app tidak disentuh) --"
  rsh "cd $REMOTE_DIR && docker compose build gs-app 2>&1 | tail -5 && docker compose up -d 2>&1 | tail -8"
  log "-- tunggu gs-mysql sehat --"
  rsh "for i in \$(seq 1 40); do st=\$(docker inspect -f '{{.State.Health.Status}}' gs-mysql 2>/dev/null || echo starting); [ \"\$st\" = healthy ] && { echo '  gs-mysql healthy'; break; }; sleep 3; done"
  log "-- migrasi + data awal --"
  rsh "cd $REMOTE_DIR
    docker exec gs-app php artisan migrate --force 2>&1 | tail -5
    KP=\$(docker exec gs-app php artisan tinker --execute='echo \\App\\Models\\Kpi::count();' 2>/dev/null | tail -1)
    echo \"  kpi awal=\$KP\"
    if [ \"\$KP\" = \"0\" ]; then docker exec gs-app php artisan gs:import-2025 --fresh 2>&1 | tail -8; else echo '  impor 2025 dilewati (sudah ada)'; fi
    Y26=\$(docker exec gs-app php artisan tinker --execute='echo \\App\\Models\\AppraisalYear::where(\"year\",2026)->count();' 2>/dev/null | tail -1)
    if [ \"\$Y26\" = \"0\" ]; then docker exec gs-app php artisan gs:copy-year 2025 2026 2>&1 | tail -3; else echo '  tahun 2026 sudah ada'; fi
    U=\$(docker exec gs-app php artisan tinker --execute='echo \\App\\Models\\User::count();' 2>/dev/null | tail -1)
    if [ \"\$U\" = \"0\" ]; then docker exec gs-app php artisan db:seed --class=AdminUserSeeder --force 2>&1 | tail -3; else echo '  user admin sudah ada (seeder dilewati)'; fi"
  verify
}

verify() {
  log "== VERIFY =="
  rsh "docker ps --filter name=gs-app --filter name=gs-mysql --format '{{.Names}}\t{{.Status}}\t{{.Ports}}'"
  rsh "curl -s -o /dev/null -w '  HTTP http://127.0.0.1:$PORT/login -> %{http_code}\n' http://127.0.0.1:$PORT/login; curl -s -o /dev/null -w '  HTTP / (tanpa sesi) -> %{http_code} (redirect ke login)\n' http://127.0.0.1:$PORT/"
  rsh "docker exec gs-mysql sh -c 'mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -N -B gs_appraisal -e \"select concat(\\\"  kpi=\\\",count(*)) from kpis; select concat(\\\"  kategori=\\\",count(*)) from kpi_categories; select concat(\\\"  tahun=\\\",group_concat(concat(year,\\\":\\\",status)) from appraisal_years; select concat(\\\"  users=\\\",count(*)) from users;\"' 2>/dev/null"
  log "== VERIFY selesai =="
}

rollback() {
  log "== ROLLBACK: matikan gs-app saja (volume & DB tetap) =="
  rsh "cd $REMOTE_DIR && docker compose stop gs-app && echo '  gs-app dihentikan; untuk hapus: docker compose down'"
}

case "${1:-}" in
  --precheck) precheck ;;
  --go) go ;;
  --verify) verify ;;
  --rollback) rollback ;;
  *) echo "pakai: $0 --precheck | --go | --verify | --rollback"; exit 2 ;;
esac
