# Brief CLK-302 Pass B — alur permintaan perubahan master: submitter mengajukan, director menyetujui

Kerjakan **Pass B** dari CLK-302. Pass A sudah selesai (commit `708c24f`): `users.division_id`, `App\Support\DivisionScope` (`resolveYear`, `authorizeYear`, `authorizeKpi`, `visibleYears`, `visibleKpis`, `yearUrlParams`), sudah ada tabel **`master_change_requests`** + model `App\Models\MasterChangeRequest` (kolom: `division_id`, `year_id`, `kpi_id` nullable, `type`, `payload` json/cast array, `reason`, `status` default `pending`, `requested_by`, `reviewed_by`, `reviewed_at`, `review_note`, `applied_at`, timestamps) yang **belum dipakai**. Repo kini di `2aa97b0` (153 tes / 867 assertion hijau; sudah ada `/tim` role manager dari CLK-303 dan `/divisi` admin dari CLK-304). **JANGAN push/deploy.**

> **PENTING:** JANGAN membaca/menyentuh `.env`. **JANGAN menjalankan `migrate:fresh`, `migrate:reset`, `db:wipe`, atau sejenisnya terhadap DB MySQL dev `gs_appraisal`** — pernah menghapus seluruh data dev. Semua tes memakai SQLite `:memory:` (phpunit.xml). Jangan ubah `docs/data/*.json` / `database/data/*.json`; jangan hapus CSS `.cat`.

## 1. Ruang lingkup Pass B

Hanya alur **perubahan master KPI yang sudah ada** (`type = 'kpi_update'`): field yang boleh diajukan `plan_activity`, `satuan`, `indikator`, `target_number`, `target_month`, `sort`. Tipe lain (`kpi_create`, `kpi_delete`, `category_*`) belum dikerjakan di pass ini — jangan buat UI-nya.

## 2. Route & hak akses

Ubah `routes/web.php` (semua tetap di dalam `auth`):
- `GET /years/{year}` (`years.show`) **keluar dari grup `admin`**; masuk ke grup publik auth. Di `YearController::show` tambahkan guard: `abort_unless($user->isAdmin() || $user->isSubmitter(), 403);` setelah `DivisionScope::resolveYear` (jadi staff/director/manager → 403; submitter hanya tahun divisinya sendiri).
- Tetap di grup `admin`: `kpi.edit`, `kpi.update`, archive open/close, `summary.signatories` (submitter tidak boleh mengubah langsung).
- Baru (di grup auth biasa, guard di controller):
  - `GET /years/{year}/kpi/{kpi}/ajukan` → `ApprovalController@createRequest` (`approval.request.create`)
  - `POST /years/{year}/kpi/{kpi}/ajukan` → `ApprovalController@storeRequest` (`approval.request.store`)
  - `GET /persetujuan` → `ApprovalController@index` (`approval.index`)
  - `POST /persetujuan/{masterChangeRequest}/setujui` → `ApprovalController@approve` (`approval.approve`)
  - `POST /persetujuan/{masterChangeRequest}/tolak` → `ApprovalController@reject` (`approval.reject`)

Guard di `ApprovalController`:
- `createRequest`/`storeRequest`: hanya `isSubmitter()` (admin pun boleh mengajukan; `staff`, `manager`, `director` → 403). Tahun/KPI harus milik divisi user (`DivisionScope::authorizeYear($user, $year)`; untuk admin semua). Tahun `archived` → **403** (permintaan master pada tahun arsip ditolak dengan pesan; archive tidak boleh diubah). `kpi` harus milik tahun itu (`Kpi::where('year_id', $year->id)->findOrFail($kpi)`).
- `index`: hanya `isDirector()` atau `isAdmin()`. Director melihat permintaan `division_id` = divisi sendiri; admin semua. Kirim: daftar `pending` (terbaru dulu, eager `year`, `kpi`, `requestedBy`) + riwayat `approved`/`rejected` (50 terakhir).
- `approve`/`reject`: hanya `isDirector()` (hanya untuk `division_id` = divisinya → selain itu **403**) atau `isAdmin()` (semua divisi). Selain itu 403.

## 3. Perilaku

- `createRequest`: tampilkan form `resources/views/approvals/request.blade.php` — field `plan_activity` (text), `satuan`, `indikator` (text max 50), `target` (text; boleh angka atau nama bulan Indonesia; di-parse dengan `App\Support\KpiValueParser::parseTarget()`), `sort` (integer), `reason` (textarea, wajib min 3). Prefill dari nilai KPI sekarang. Tampilkan nama tahun/divisi/KPI.
- `storeRequest`: validasi `reason` required|string|min:3|max:2000; field master lain `nullable` (plan_activity wajib bila diisi; satuan/indikator max 50; sort integer nullable min 0). Susun `before` = snapshot KPI sekarang (`plan_activity`, `satuan`, `indikator`, `target_number` (float|null), `target_month` (int|null), `sort`), `after` = nilai baru (target dari `KpiValueParser::parseTarget`). Bila `before == after` (tidak ada yang berubah) → validation error `reason`/form "Tidak ada perubahan untuk diajukan." (redirect back withErrors, jangan buat baris). Simpan `MasterChangeRequest::create([... 'type' => 'kpi_update', 'payload' => ['before' => $before, 'after' => $after], 'status' => 'pending', 'requested_by' => $user->id])` dengan `division_id` = `$year->division_id`, `year_id` = `$year->id`, `kpi_id` = `$kpi->id`. **KPI tidak diubah.** Redirect ke `years.show` (bawa `division` utk admin) dengan status "Permintaan perubahan terkirim dan menunggu persetujuan direktur."
- `approve`: bila `$mcr->status !== 'pending'` → redirect kembali dengan pesan galat "Permintaan sudah diproses." (**tidak** menerapkan ulang; idempoten — `applied_at` tetap, tidak ada `change_logs` tambahan). Dalam `DB::transaction`: muat ulang `$mcr` `lockForUpdate`, cek `status === 'pending'` lagi; ambil `$kpi = $mcr->kpi` (bila null → tolak dengan pesan, set `status='rejected'`? **jangan** — cukup error dan biarkan pending); `$before = snapshot($kpi)`; terapkan `after` ke KPI (`plan_activity`, `satuan`, `indikator`, `target_number`, `target_month`, `sort`); tulis `change_logs`: `year_id` = `$mcr->year_id`, `kpi_id` = `$kpi->id`, `month` null, `field` = `'master'`, `old_value` = `json_encode($before)`, `new_value` = `json_encode(snapshot($kpi->fresh()))`, `user_id` = approver id (pola sama dengan `YearController::update`); update `$mcr`: `status='approved'`, `reviewed_by`, `reviewed_at` = now(), `applied_at` = now(). Redirect ke `approval.index` dengan status sukses.
- `reject`: validasi `review_note` required|string|min:3|max:2000 (pesan galat Indonesia "Alasan penolakan wajib diisi."); bila status bukan pending → pesan "Permintaan sudah diproses." tanpa mengubah. Set `status='rejected'`, `reviewed_by`, `reviewed_at`, `review_note`; master tidak berubah, tanpa `change_logs`. Redirect ke `approval.index`.
- Semua pesan galat validasi/status ditampilkan di view (pola halaman lain).

## 4. Tampilan

- `resources/views/years/show.blade.php`: untuk `isSubmitter()` (dan admin bila mau) tambahkan tombol **"Ajukan perubahan"** per KPI (link ke `approval.request.create`) — tampil hanya bila tahun `open` (bukan arsip), dan (untuk non-admin) hanya di tahun divisinya sendiri.
- `resources/views/approvals/request.blade.php` (@extends layouts.app): ringkasan KPI + form.
- `resources/views/approvals/index.blade.php`: tabel permintaan `pending` (KPI/plan_activity, tahun, perubahan `before → after` ringkas per field yang berbeda, alasan, pengaju, waktu WITA `\App\Support\Waktu`), tombol Setujui (POST) dan form Tolak (textarea `review_note` + tombol) per baris; di bawahnya tabel riwayat approved/rejected (status, oleh, waktu, catatan).
- Nav `resources/views/layouts/app.blade.php` (desktop + mobile): tautan **"Persetujuan"** (plus badge jumlah pending divisi untuk director; admin = semua pending) hanya untuk `isDirector() || $isAdmin()`; tautan **"Master"** kini juga untuk `isSubmitter()` (bukan hanya admin) — gunakan `$navYear` yang sudah ada; pastikan `$navYear` untuk non-admin diambil dari tahun divisinya (bila `$appraisalYear` tidak diset, pakai tahun `open` yang bisa diakses user via `DivisionScope::visibleYears(auth()->user())`, jangan bocor lintas divisi).
- Gaya pakai kelas CSS yang ada; form jalan tanpa JS.

## 5. Tes `tests/Feature/GsApprovalTest.php` (RefreshDatabase)

Helper: impor 2025 + copy-year 2026 (`ACC_IT`), divisi B (`DIV_B`) + tahun 2027 + 1 kategori + 1 KPI; user: `submitter` (divisi 1), `director` (divisi 1), `directorB` (divisi B), `admin` (division null), `staff` (divisi 1). Buat user dengan `role` masing-masing dan `division_id` sesuai.

1. `submitter` `GET /years/2026` → 200 (memuat "Ajukan perubahan" untuk KPI 2026); `staff` `GET /years/2026` → 403; `submitter` `PUT /years/2026/kpi/{kpi}` → **403** dan KPI tidak berubah.
2. `submitter` `POST /years/2026/kpi/{kpi}/ajukan` (ubah `target` 5 → 7 + `reason`) → 1 baris `master_change_requests` `status='pending'`, `type='kpi_update'`, `requested_by` = submitter, **KPI di DB belum berubah**; `GET /years/2026` masih menampilkan nilai lama.
3. `director` `GET /persetujuan` → 200 memuat permintaan itu; `staff` & `submitter` → 403.
4. `director` `POST /persetujuan/{id}/setujui` → `kpi->target_number == 7`, `status='approved'`, `reviewed_by` = director, `reviewed_at` dan `applied_at` tidak null, ada `change_logs` `field='master'` untuk `kpi_id` itu (new_value JSON memuat 7).
5. `reject` tanpa `review_note` → error validasi, status tetap `pending`; dengan `review_note` → `status='rejected'`, `review_note` tersimpan, KPI tetap 5, tidak ada `change_logs` baru.
6. `submitter` mengajukan untuk KPI divisi B (tahun 2027) → 403 dan tidak ada baris baru; `director` divisi 1 approve permintaan divisi B → 403; `admin` approve → sukses.
7. Approve dua kali permintaan yang sama → panggilan kedua tidak mengubah apa pun (jumlah `change_logs` `field='master'` untuk KPI itu tetap 1, `applied_at` tidak berubah).
8. Tahun arsip: `submitter` `POST /years/2025/kpi/{kpi2025}/ajukan` → 403, tidak ada baris.
9. Regresi: `php -d memory_limit=768M artisan test` hijau (153 tes lama + baru).

## 6. Dokumentasi

`docs/spec-gs-appraisal.md`: baris **Status** + tabel keputusan: alur persetujuan perubahan master (submitter mengajukan `kpi_update` lewat `/years/{year}/kpi/{kpi}/ajukan`; master tidak berubah sampai director `/persetujuan` menyetujui; tolak wajib alasan; approve idempoten, satu transaksi + `change_logs` field `master`; admin tetap bisa ubah langsung; director hanya divisinya; staff/manager/director tidak bisa mengajukan; tahun arsip tidak bisa diajukan).

## Larangan

- JANGAN baca `.env`; JANGAN `migrate:fresh`/`reset`/`db:wipe` DB dev; JANGAN push/deploy.
- JANGAN kerjakan tipe `kpi_create`/`kpi_delete`/`category_*`.
- Jangan ubah data JSON, rumus skor, PDF/ekspor; jangan taruh rahasia di log.
- Akhir: `git status` hanya perubahan wajar; laporkan angka tes + hash commit (jangan push).
