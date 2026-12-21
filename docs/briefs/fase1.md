# Brief Fase 1 — GS Appraisal (repo ~/gs-appraisal)

Kerjakan **Fase 1** dari spec `docs/spec-gs-appraisal.md` (baca dulu). Jangan mengerjakan Fase 2+ (isian bulanan, upload bukti, mesin skor, PDF) — hanya kerangka yang disebut di bawah. **Jangan push/deploy.**

## Keadaan repo sekarang
- Laravel 12 (PHP 8.5, MySQL), sudah `composer install`, DB lokal `gs_appraisal` aktif, `.env` sudah terisi, migrasi default sudah jalan.
- `docs/spec-gs-appraisal.md` = spec lengkap (keputusan K1–K15).
- **Catatan izin:** JANGAN membaca berkas `.env` (opencode menolak baca `.env` dan tugas gagal). `GS_ADMIN_PASSWORD` sudah ada di `.env` dan `.env.example` (ditambahkan Lead); seeder cukup membaca `env('GS_ADMIN_PASSWORD', 'gs-admin-2026')`.
- **Catatan DB lokal:** MySQL `gs_appraisal` boleh dimigrasi/diisi dari perintah artisan; tes memakai SQLite `:memory:` (phpunit.xml).
- `docs/data/kpi_2025.json` (juga disalin ke `database/data/kpi_2025.json`) = hasil ekstraksi xlsb: 56 KPI, tiap KPI: `excel_row, category, plan_activity, satuan, indikator, target, realisasi_2025, score, months{Jan..Des:{realisasi, evidence, remarks}}`. Nilai `realisasi` bisa angka, `""`, `"na"/"NA"`, tanggal teks (`15/1/2025`), atau nama bulan (`Januari`) untuk satuan Month.

## Yang harus dibuat

### 1. Skema (migrasi baru, kompatibel SQLite untuk tes)
- `divisions`: id, code unique, name.
- `appraisal_years`: id, division_id FK, year, status (`open`|`archived`), manager_name, finance_director_name, operation_director_name, gm_operation_name, bobot_dept decimal(5,4) default 0.9, bobot_audit decimal(5,4) default 0.1, archived_at nullable, archived_by nullable FK users.
- `kpi_categories`: id, year_id FK, name, sort.
- `kpis`: id, year_id FK, category_id FK, sort, plan_activity text, satuan string, indikator string, target_number decimal nullable, target_month tinyint nullable, is_active bool default 1.
- `kpi_month_values`: id, kpi_id FK, month tinyint (1–12), realisasi decimal nullable, realisasi_month tinyint nullable, raw_value string nullable, remarks text nullable, legacy_evidence_text text nullable, updated_by nullable FK users, updated_at — unique(kpi_id, month).
- `evidence_files`: id, kpi_id, month, original_name, stored_path, mime, size, uploaded_by, uploaded_at, deleted_at nullable, deleted_by nullable.
- `change_logs`: id, year_id, kpi_id nullable, month nullable, field, old_value text nullable, new_value text nullable, user_id nullable, created_at.
- `users`: tambah `username` unique, `role` string default `staff` (`admin`|`staff`), jadikan `email` nullable.

### 2. Autentikasi username
- Login pakai **username**, bukan email (route `GET /login`, `POST /login`, `POST /logout`, session guard). Halaman `/` butuh login.
- Seeder `AdminUserSeeder` membuat user `rachmanj` role `admin` dengan sandi dari env `GS_ADMIN_PASSWORD` (default `gs-admin-2026`). Sediakan juga sandi env di `.env` dan `.env.example`.
- Role `admin`: edit master KPI, tahun, arsip, akun. Role `staff`: isi data (Fase 2) saja — di Fase 1 cukup: staf **tidak boleh** membuka/menyimpan halaman master (403).

### 3. Perintah artisan
- `php artisan gs:import-2025 {--file=} {--fresh}` — baca `database/data/kpi_2025.json` (default; `--file` menimpa), buat division `ACC_IT` "ACCOUNTING & IT", tahun 2025 berstatus **archived** (manager RACHMAN YULIKISWANTO, finance director M. REZA, operation director AGUS TRIYANTO, gm operation ACHMAD FAONIZAN), 5 kategori, 56 KPI, dan 12 baris bulan per KPI. **Idempoten** (jalankan ulang tidak menggandakan; `--fresh` menghapus tahun 2025 dulu). Cetak ringkasan hitungan.
  - Mapping bulan: `Jan,Feb,Mar,Apr,Mei,Jun,Jul,Agu,Sep,Okt,Nov,Des` → 1..12.
  - `realisasi`: angka → `realisasi`; nama bulan Indonesia (`Januari`…`Desember`) → `realisasi_month` (1–12) dan `realisasi` null; teks lain (NA/tanggal) → `realisasi` null; **selalu** simpan nilai asli di `raw_value`.
  - `evidence` → `legacy_evidence_text`; `remarks` → `remarks`.
  - `target`: angka → `target_number`; nama bulan → `target_month` (1–12, Indonesia); teks lain → simpan null (tidak ada kasus).
- `php artisan gs:copy-year {from} {to}` — salin kategori + KPI (master saja, tanpa nilai bulan) ke tahun baru berstatus `open`, boleh `--force` menghapus target tahun dulu.

### 4. Halaman (Blade sederhana, tanpa build Vite; CSS minimal)
- `/` → setelah login: daftar tahun (2025 arsip, 2026 berjalan) dengan jumlah KPI; link ke master.
- `GET /years/{year}` → tabel master KPI dikelompokkan per kategori (Plan Activity, Satuan, Indikator, Target); menampilkan target_number/target_month dengan nama bulan. Tahun `archived` menampilkan label "Arsip" dan tidak menampilkan tombol edit.
- `GET /years/{year}/kpi/{kpi}/edit` + `PUT` — hanya admin; ubah plan_activity, satuan, indikator, target, sort; tolak bila tahun archived.
- `POST /years/{year}/archive/open` dan `/archive/close` — admin; ubah status + catat `change_logs` (field `year`, old/new, user).
- Semua aksi tulis mencatat baris `change_logs` yang relevan (field `master`/`year`).

### 5. Tes (PHPUnit)
- `tests/Feature/GsImportTest.php`: jalankan `php artisan gs:import-2025 --fresh` di DB tes → assert `kpis` = 56, `kpi_categories` = 5 dengan distribusi 27/18/7/1/3, `kpi_month_values` dengan `realisasi` terisi = **271**, `legacy_evidence_text` non-empty = **210**, `remarks` non-empty = **4**; jalankan ulang → jumlah sama (idempoten).
- `tests/Feature/GsAuthTest.php`: login `rachmanj` pakai username berhasil (redirect ke `/`), password salah gagal; staf ditolak 403 di halaman master.
- `tests/Feature/GsYearTest.php`: `gs:copy-year 2025 2026` → tahun 2026 `open` dengan 56 KPI; tahun 2025 `archived` menolak edit (403/422 tertulis di tes).
- Jalankan `php -d memory_limit=768M artisan test` → semua lulus.

## Larangan
- Jangan menyentuh Fase 2+ (upload, skor, PDF), jangan deploy/push, jangan ubah `docs/spec-gs-appraisal.md`.
- Jangan menulis path di luar repo di kode/tes.
- Setelah selesai: `git status` harus menunjukkan perubahan yang wajar saja (tidak ada dump/temp).
