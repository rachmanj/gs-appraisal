# Deploy GS Appraisal (gs-app) ke vps-iwan2

Host: **vps-iwan2 `10.10.110.67`** (user `rachmanj`, Docker) — host yang sama dengan `maju-app` (koperasi) dan `paperclip-td`.
Aplikasi lain di host itu **tidak disentuh**.

| Item | Nilai |
|---|---|
| Direktori | `/home/rachmanj/docker-apps/gs-app/` (`src/`, `docker-compose.yml`, `env`, `.env`, `mysql-data/`, `evidence/`) |
| Container | `gs-app` (PHP 8.4-apache, Laravel 13), `gs-mysql` (MySQL 8.0) |
| Port | **127.0.0.1:3011 → gs-app:80** (loopback saja; publik belum dibuka) |
| DB | MySQL `gs_appraisal`, user `gs_user`; sandi random dibuat di host (`docker-apps/gs-app/.env`) |
| Bukti | volume `./evidence` → `/var/www/html/storage/app/evidence` |
| Backup | `/home/rachmanj/backups/gs_appraisal_pre_<stamp>.sql` (dibuat sebelum redeploy bila DB sudah ada) |

## Perintah

```bash
bash deploy/deploy_gs_vps_iwan2.sh --precheck   # read-only: host, port 3011, disk, registry
bash deploy/deploy_gs_vps_iwan2.sh --go         # deploy penuh (rsync → build → up → migrate → import 2025 → copy 2026 → admin)
bash deploy/deploy_gs_vps_iwan2.sh --verify     # HTTP, container, angka DB
bash deploy/deploy_gs_vps_iwan2.sh --rollback   # stop gs-app (DB & bukti tetap)
```

`--go` idempoten: kalau DB sudah berisi KPI 2025 / tahun 2026 / user admin, langkah itu dilewati (tidak menimpa data).

Direktori `evidence` di host (`/home/rachmanj/docker-apps/gs-app/evidence`) harus bisa ditulis oleh uid 33 (www-data) di dalam container. Skrip deploy sudah mengatur kepemilikan/izin `storage/` dan `bootstrap/cache` secara idempoten pada tiap `--go`, sehingga bukti unggahan bisa disimpan tanpa campur tangan manual.

## Rahasia

- `.env` (compose): `GS_DB_PASSWORD`, `GS_DB_ROOT_PASSWORD` — dibuat acak saat deploy pertama, mode 600.
- `env` (Laravel): `APP_KEY` acak, `DB_PASSWORD` = `GS_DB_PASSWORD`, **`GS_ADMIN_PASSWORD`** = sandi admin awal user `rachmanj` (dibaca admin pertama kali lewat `docker exec gs-app grep GS_ADMIN_PASSWORD env` — minta ganti setelah login).
- Jangan mencetak nilai dari kedua berkas itu di chat/laporan.

## Setelah deploy (publikasi)

Saat ini **hanya loopback** `http://127.0.0.1:3011`. Untuk publik:
- Tunnel Cloudflare di host ini (`cloudflared` systemd, token di `/etc/cloudflared/token`) dikonfigurasi **remote di dashboard** — menambah hostname butuh akses dashboard/API token (`~/.cloudflared/api-token` ada di host, `~/.cloudflared/kopmaju-token` di dea-gekom).
- Usulan hostname: **`gs.koperasimaju.online`** (zona yang sudah dipakai tunnel ini) atau hostname `*.arka-apps.com` bila Iwan menghendaki — keputusan Iwan.
- Setelah hostname ditetapkan: tambahkan ingress → `http://127.0.0.1:3011`, lalu ubah `APP_URL` di `env` menjadi `https://<hostname>` dan `docker compose up -d gs-app`.

## Rollback / hapus

```bash
ssh rachmanj@10.10.110.67 'cd /home/rachmanj/docker-apps/gs-app && docker compose stop gs-app'   # hentikan app
ssh rachmanj@10.10.110.67 'cd /home/rachmanj/docker-apps/gs-app && docker compose down'           # hapus container (data tetap)
```

Data (`mysql-data/`, `evidence/`) hanya hilang bila direktorinya dihapus manual.
