# CLK-305 Pass A — pagar keras operasi destruktif (inti: gerbang konfirmasi, approval direktur, snapshot, restore, CLI)

Repo: `~/gs-appraisal` (Laravel 13, PHP 8.5; tes SQLite `:memory:` lewat `php artisan test`). Keadaan awal: `main` di `7c4d984`, **163 tes / 954 assertion hijau**, angka emas 2025 `dept_score` 0.9929024064 + distribusi 21/8/0/0/5, 2026 impor 62 KPI / 744 nilai (`dept_score` 1.0166856060606053). Semua angka itu harus tetap hijau setelah pekerjaan ini.

## Latar (insiden 24 Des 2026)

Admin menekan tombol **"Salin master dari tahun"** di `/divisi` → `DivisionController::copyYear()` memanggil `gs:copy-year 2025 2026 --division=ACC_IT --force`; `GsCopyYear` menjalankan `AppraisalYear::where('year',$to)->where('division_id',...)->delete()` → **cascade** menghapus `kpi_categories`, `kpis`, `kpi_month_values`, `evidence_files`, `change_logs` tahun itu. Tidak ada konfirmasi, sandi ulang, approval, snapshot, undo. Akibatnya tahun 2026 (62 KPI, 744 nilai) dan arsip 2025 rusak; dipulihkan manual dari dump.

## Tujuan Pass A (backend + gerbang; UI final di Pass B)

Operasi **salin master ke tahun yang sudah ada** (`POST /divisi/{division}/tahun/{year}/salin`) wajib melewati gerbang 3 lapis di server:
1. **Role** `admin` (yang sudah ada).
2. **Halaman konfirmasi 2 langkah** `GET /divisi/{division}/tahun/{year}/salin/konfirmasi` (name `divisions.year.copy.confirm`) yang menampilkan dampak nyata hasil hitungan server, lalu **POST** harus membawa:
   - `confirm` = teks **`SALIN {tahun_tujuan}`** persis, **case-sensitive** (mis. `SALIN 2026`; `salin 2026` / `SALIN 2025` ditolak);
   - `password` = sandi ulang user yang login (aturan `current_password`; salah → 422);
   - `ack` = checkbox "Saya paham data tahun tujuan dihapus permanen" (wajib `accepted`);
   - `confirm_token` = UUID sekali pakai dari halaman konfirmasi, disimpan di cache **10 menit** (`Cache::put("gs:confirm:{$token}", ['user_id'=>…, 'division_id'=>…, 'year'=>…, 'from'=>…, 'op'=>'year_copy'], now()->addMinutes(10))`; **sekali pakai** — `Cache::pull()` di POST; token tidak ada/kedaluwarsa/terpakai ulang → 422, tidak ada data berubah); token terikat ke user + divisi + tahun (token milik orang lain / tahun lain → 422);
   - `from` = tahun sumber (harus ada di divisi itu), `reason` = alasan singkat wajib (min 3, maks 2000).
   Tanpa semua itu → **422**, nol baris terhapus.
3. **Approval direktur (four-eyes)**:
   - Bila divisi punya user `role='director'`, `division_id` = divisi itu, `is_active` = true → POST yang sah **tidak langsung menyalin**; ia membuat `master_change_requests` (`type='year_copy'`, `division_id`, `year_id` = tahun tujuan, `kpi_id` null, `payload` = `['from'=>…, 'to'=>…, 'counts'=>…, 'snapshot_id'=>null]`, `reason`, `status='pending'`, `requested_by` = admin) dan redirect dengan pesan "menunggu persetujuan direktur". Tahun tujuan **utuh**.
   - `director` divisi itu (atau admin lain, bukan pengaju) menyetujui di `POST /persetujuan/{mcr}/setujui` → di dalam transaksi yang sama: **snapshot** tahun tujuan ditulis dulu, lalu penyalinan master dijalankan, `applied_at` + `reviewed_by/at` diisi, satu baris `change_logs` (`year_id` = tahun tujuan, `kpi_id` null, `month` null, `field` = `'year_copy'`, `old_value` = JSON ringkasan dampak, `new_value` = JSON hasil termasuk `snapshot_id` dan `approved_by`). `reject` sudah ada (wajib alasan) → tidak ada perubahan.
   - **Pengaju tidak boleh menyetujui/menolak permintaannya sendiri** (berlaku untuk admin maupun director → 403) — tambahkan ke `authorizeReviewer`.
   - Bila **tidak ada** director di divisi itu → admin boleh menjalankan langsung (sesudah gerbang 2 lengkap) dan **snapshot wajib**; `new_value` log memuat `"tanpa_direktur": true`.
   - `staff`, `manager`, `submitter` → **403** di GET konfirmasi, POST salin, dan tetap 403 di seluruh aksi `/divisi` yang sudah ada.
4. **Snapshot otomatis + restore**:
   - Tabel baru **`year_snapshots`** (migrasi `2026_12_24_000007_create_year_snapshots_table.php`): `id`, `division_id` (FK cascade ke divisions), `year` (unsignedSmallInteger), `source_year_id` (unsignedBigInteger nullable — **JANGAN diberi FK ke `appraisal_years`**, supaya snapshot tidak ikut terhapus cascade), `from_year` (unsignedSmallInteger), `payload` (LONGTEXT — JSON), `row_counts` (JSON), `created_by` (FK users), `restored_at` (timestamp nullable), `restored_by` (FK users nullable), timestamps. Model `App\Models\YearSnapshot` (cast `payload`/`row_counts` => `array`, relasi `division`, `createdBy`).
   - Snapshot menangkap **semua baris** tahun tujuan: `appraisal_years` (1 baris), `kpi_categories`, `kpis`, `kpi_month_values` (lewat kpi tahun itu), `evidence_files` (lewat kpi tahun itu; **termasuk yang soft-deleted**), `change_logs` (year_id tahun itu), `master_change_requests` (year_id tahun itu). `row_counts` menyimpan jumlah per tabel. Simpan `id` asli tiap baris.
   - **Snapshot ditulis di dalam transaksi yang sama** dengan operasi salin (`DB::transaction`), sehingga gagal di tengah → rollback total (tidak ada snapshot yatim, tahun tujuan tetap seperti semula).
   - Command baru **`php artisan gs:restore-year {snapshot} {--yes}`**: tanpa `--yes` → tolak (exit ≠ 0, cetak "Gunakan --yes"); dengan `--yes` dalam satu transaksi: hapus baris tahun (division_id, year) yang sekarang (urutan anak→induk: change_logs, evidence_files, kpi_month_values, kpis, kpi_categories, master_change_requests, appraisal_years), lalu insert ulang semua baris dari `payload` **dengan id asli** (induk→anak), set `restored_at`/`restored_by` (null untuk CLI). File bukti di disk tidak tersentuh. Idempoten bila dijalankan dua kali.
   - Snapshot tidak boleh menyimpan sandi/rahasia apa pun; payload hanya kolom tabel di atas.
5. **CLI destruktif**:
   - `gs:copy-year {from} {to} {--force} {--division=ACC_IT} {--confirm=} {--dry-run}`: bila tahun tujuan **sudah ada** (berisi baris) dan tanpa `--force` → tetap tolak seperti sekarang. Dengan `--force`: wajib `--confirm={to}` (mis. `--confirm=2026`) — tanpa itu **exit 1**, cetak ringkasan dampak, tahun tujuan utuh. `--dry-run` → cetak ringkasan dampak (jumlah KPI/kategori/nilai/bukti/riwayat) lalu exit 0 tanpa mengubah apa pun. Bila tahun tujuan **belum ada** → tidak perlu `--confirm` (jalur pembuatan baru, dipakai tes lama & deploy).
   - `gs:import-year {year} {--file=} {--force} {--division=ACC_IT} {--confirm=} {--dry-run}`: `--force` hanya wajib `--confirm={year}` bila tahun itu **sudah punya data** (KPI/nilai terisi); tanpa itu exit 1. `--dry-run` cetak dampak lalu exit 0.
   - `gs:import-2025 {--file=} {--fresh} {--confirm=} {--dry-run}`: `--fresh` wajib `--confirm=2025` hanya bila 2025 **sudah punya KPI**; DB kosong → jalan seperti biasa (tes lama & deploy tetap jalan).
   - Ringkasan dampak dicetak dalam Bahasa Indonesia, mis. `Akan MENGHAPUS tahun 2026: 62 KPI, 5 kategori, 744 nilai bulan, 355 bukti, 559 riwayat perubahan, lalu menyalin master 2025 (56 KPI).`

## Struktur kode yang diminta

- `app/Support/YearImpact.php` (baru): `counts(Division $d, int $year): array` (kunci: `kpis, kategori, nilai, bukti, riwayat, mcr`), `summary(array $counts, int $from, int $to): string`, `hasData(Division $d, int $year): bool`.
- `app/Models/YearSnapshot.php` (baru).
- `app/Services/YearSnapshotService.php` (baru): `capture(Division $d, AppraisalYear $year, ?int $userId, int $fromYear): YearSnapshot`, `restore(YearSnapshot $s, ?int $userId): array` (kembalikan counts baris yang dipulihkan).
- `app/Services/YearCopyService.php` (baru): `copy(Division $d, int $from, int $to, ?User $by, bool $tanpaDirektur): array` — satu-satunya tempat logika "hapus tahun tujuan + salin master": pindahkan isi `GsCopyYear::handle()` ke sini (baca ulang command-nya; perilaku salin harus **identik** dengan sekarang: salin master + 4 nama penandatangan, tanggal ttd NULL, `annual_realisasi` NULL, nilai bulan kosong 12 per KPI, `is_annual` ikut, urutan sort/kategori sama). Di dalam transaksi: (1) `YearSnapshotService::capture(...)` bila tahun tujuan sudah ada, (2) hapus + salin, (3) tulis `change_logs.field='year_copy'`. Kembalikan `['snapshot_id'=>…, 'counts'=>[…]]`.
- `app/Console/Commands/GsCopyYear.php` — tetap ada, sekarang mendelegasikan ke `YearCopyService`; tambah `--confirm=`, `--dry-run`, ringkasan dampak.
- `app/Console/Commands/GsRestoreYear.php` (baru).
- `GsImportYear.php`, `GsImport2025.php` — tambah `--confirm=` dan `--dry-run` dengan aturan di atas; jangan ubah logika impor.
- `app/Http/Controllers/YearOperationController.php` (baru): `confirmForm` (GET) + `confirmCopy` (POST) — atau taruh di `DivisionController` bila lebih rapi; yang penting route name di bawah.
- `app/Http/Controllers/ApprovalController.php` — cabang `type === 'year_copy'` di `approve()` (jalankan `YearCopyService`); `authorizeReviewer` tolak pengaju sendiri; jangan ubah alur `kpi_update`.
- `resources/views/divisions/copy_confirm.blade.php` (baru, tampilan sederhana sudah cukup untuk Pass A: ringkasan dampak, checkbox `ack`, input `confirm` (placeholder `SALIN 2026`), input `password`, textarea `reason`, hidden `from` + `confirm_token`, tombol submit "Hapus & salin", tautan Batal ke `/divisi`). Tampilan final "Zona berbahaya" + daftar snapshot dikerjakan Pass B — jangan kerjakan Pass B di sini.
- `resources/views/approvals/index.blade.php` — tampilkan `type='year_copy'` dengan label jelas (mis. "Salin master 2025 → 2026 (62 KPI akan diganti)") di daftar pending & riwayat; tombol Setujui/Tolak yang sudah ada tetap dipakai.
- `routes/web.php` — di grup `admin` yang sudah ada: `Route::get('/divisi/{division}/tahun/{year}/salin/konfirmasi', …)->name('divisions.year.copy.confirm')`; `POST /divisi/{division}/tahun/{year}/salin` (name `divisions.year.copy`, sudah ada) sekarang = endpoint bergerbang; `GET /divisi/{division}/tahun/{year}/salin` (bila ada route lama) arahkan ke halaman konfirmasi atau hapus.
- `docs/spec-gs-appraisal.md` — tambah baris keputusan **K19** (operasi destruktif: konfirmasi ketik case-sensitive + sandi ulang + token sekali pakai 10 menit + approval direktur bila ada direktur + snapshot wajib + restore CLI) dan perbarui baris **Status** (sebut commit & angka tes setelah hijau).

## Tes pengunci (tulis dulu, merah, lalu hijau) — `tests/Feature/GsDestructiveGateTest.php` + `tests/Feature/GsYearSnapshotTest.php`

Pakai `RefreshDatabase` (SQLite `:memory:`), pola `setUp` seperti `tests/Feature/GsApprovalTest.php` (`gs:import-2025 --fresh`, `gs:copy-year 2025 2026`, `Division::create([...])`, `makeUser(role, divisionId)`), dan `Http` lewat `actingAs($admin)->post(...)`. Token sah diambil dengan `GET` halaman konfirmasi lalu `preg_match` nilai `confirm_token`, atau langsung `Cache::put` — pilih yang membuat tes jujur.

1. `POST /divisi/{d}/tahun/2026/salin` tanpa lewat konfirmasi/token → **422**; tahun 2026 utuh (62 KPI, 744 nilai).
2. Token sah + sandi benar tetapi `confirm` salah (`salin 2026`, `SALIN 2025`) → 422; data utuh. `SALIN 2026` benar → lolos gerbang (lanjut ke 5/7).
3. Token kedaluwarsa (lebih dari 10 menit) atau dipakai dua kali → 422; data utuh.
4. `password` salah / `ack` tidak dicentang → 422; data utuh.
5. Divisi **punya director**: POST sah dari admin → 2026 **utuh**, muncul `master_change_requests type='year_copy' status='pending'`; `director` (divisi itu) `POST /persetujuan/{id}/setujui` → penyalinan jalan (2026 = master 2025, 56 KPI), `applied_at` terisi, snapshot ada + `row_counts` cocok, `change_logs field='year_copy'` ada.
6. Divisi punya director: `director` menolak (dengan alasan; tanpa alasan 422) → tidak ada perubahan; `status='rejected'`. Admin **tidak boleh** menyetujui permintaannya sendiri (403).
7. Divisi **tanpa director**: admin + token + `SALIN {tahun}` + sandi → langsung jalan; snapshot ada; `change_logs` `year_copy` dengan `tanpa_direktur: true`.
8. `staff`, `manager`, `submitter` → 403 di GET konfirmasi dan POST salin.
9. Snapshot berisi semua baris tahun tujuan (jumlah per tabel sama dengan sebelum operasi: KPI, kategori, nilai, bukti, riwayat, mcr); `gs:restore-year {id} --yes` memulihkan persis (KPI 62, nilai 744, bukti, riwayat, id asli) dan `restored_at` terisi; tanpa `--yes` → exit ≠ 0.
10. Gagal di tengah operasi (mis. buat kondisi yang melempar exception saat menyalin — misalnya `Kpi::creating(fn () => throw new RuntimeException('boom'))` atau memaksa error lewat hook yang sudah ada) → rollback: tahun tujuan tetap 62 KPI / 744 nilai dan **tidak ada** snapshot yatim.
11. `Artisan::call('gs:copy-year', ['from'=>2025,'to'=>2026,'--force'=>true,'--division'=>'ACC_IT'])` tanpa `--confirm` → exit ≠ 0, 2026 utuh; dengan `--confirm=2026` → berhasil. `--dry-run` → exit 0, tidak ada perubahan, output memuat "MENGHAPUS".
12. Regresi: seluruh suite hijau; golden 2025/2026 tidak berubah. Perbarui tes lama yang memanggil `gs:import-year … --force` pada tahun yang **sudah berisi data** agar menyertakan `--confirm=<tahun>` (cek `tests/Feature/GsImportYearTest.php` dan `tests/Feature/GsScoreCalculatorTest.php`), tanpa mengubah angka yang diuji.

## Larangan

- **JANGAN membaca `.env`** (opencode auto-reject). Untuk kredensial/akun uji pakai `database/seeders/AdminUserSeeder.php` dan helper di `tests/Feature/GsAuthTest.php`, `GsApprovalTest.php`.
- **JANGAN menjalankan `migrate:fresh`, `migrate:reset`, `db:wipe`** ke DB MySQL dev `gs_appraisal`; tes hanya SQLite `:memory:`. Jangan menyentuh DB produksi.
- **JANGAN mengubah** `docs/data/*.json` / `database/data/*.json`, rumus skor (`KpiScoreCalculator`), alur `kpi_update`, `DivisionScope`, dan jangan mengerjakan Pass B (Zona berbahaya, daftar snapshot di `/divisi`, gate hapus divisi).
- Jangan menambah dependensi composer/npm, jangan ada langkah build. Jangan deploy. Jangan push.
- Jangan mencetak sandi/token di kode atau log.
- Bila selesai: commit semua perubahan di `main` (pesan: `CLK-305 Pass A: gerbang konfirmasi salin master (ketik + sandi ulang + token sekali pakai), approval direktur, snapshot tahun + gs:restore-year, pagar CLI --confirm/--dry-run — N tes/M assertion`), lalu laporkan: hash commit, daftar migrasi baru, hasil `php artisan test` (passed/assertions), berkas baru/berubah, dan pernyataan **belum di-deploy**.
