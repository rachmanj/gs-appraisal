# CLK-305 Pass B — pagar keras operasi destruktif (UI: Zona berbahaya, daftar snapshot + Pulihkan, gate hapus divisi, polish)

Repo: `~/gs-appraisal`, `main` di `b955512`, **186 tes / 1169 assertion hijau**. Pass A sudah ada (baca kodenya dulu, jangan diubah perilakunya):

- `app/Http/Controllers/YearOperationController.php` — `confirmForm` (GET `/divisi/{division}/tahun/{year}/salin/konfirmasi`, name `divisions.year.copy.confirm`) + `confirmCopy` (POST `/divisi/{division}/tahun/{year}/salin`, name `divisions.year.copy`): validasi `confirm` = `SALIN {tahun}` (case-sensitive), `password` (`current_password`), `ack` accepted, `confirm_token` dari cache `gs:confirm:{token}` (sekali pakai, 10 menit, terikat `user_id`/`division_id`/`year`/`from`/`op`), `reason`; divisi punya `director` → buat `master_change_requests type='year_copy'`, tanpa direktur → `YearCopyService::copy(..., tanpaDirektur: true)`. Token diterbitkan di `confirmForm`; helper `tokenValid()`.
- `app/Services/YearCopyService.php` (salin + snapshot + `change_logs` `year_copy`), `app/Services/YearSnapshotService.php` (`capture`, `restore`), `app/Support/YearImpact.php` (`counts`, `summary`, `hasData`), model `App\Models\YearSnapshot`, tabel `year_snapshots` (kolom: `division_id`, `year`, `source_year_id`, `from_year`, `payload`, `row_counts`, `created_by`, `restored_at`, `restored_by`), command `gs:restore-year {snapshot} {--yes}`, `resources/views/divisions/copy_confirm.blade.php`.
- `resources/views/divisions/index.blade.php` **masih** memuat form POST langsung ke `divisions.year.copy` (baris ±58) tanpa halaman konfirmasi → sekarang selalu 422; dan form hapus divisi masih `onsubmit="return confirm(...)"`. Itulah yang dibereskan Pass B.

## Yang dikerjakan

### 1. `/divisi` — blok "Zona berbahaya" + tautan ke halaman konfirmasi
- Blok terpisah bergaya merah/peringatan (pakai token CSS yang sudah ada: `--danger` / kelas yang ada di `public/css/app.css`; jangan tambah dependensi, jangan pakai Tailwind, tanpa langkah build) berjudul **"Zona berbahaya"** berisi aksi yang menghapus data permanen, dengan teks tegas: "Menghapus semua data tahun tujuan secara permanen. Tindakan ini tercatat dan tidak bisa dibatalkan tanpa snapshot."
- Tombol **"Salin master dari tahun …"** tiap tahun yang sudah ada → **tautan GET** ke `divisions.year.copy.confirm` (`?from=<tahun sumber>`, default tahun terdekat yang lebih kecil yang ada, mis. 2026 → from=2025; kalau tidak ada tahun sumber, tetap tampilkan pesan galat). **Bukan** form POST lagi. Aksi non-destruktif (tambah tahun baru, edit, tambah divisi) tetap di luar blok ini dan tidak berubah.
- Tombol **Hapus divisi** → tautan GET ke halaman konfirmasi hapus divisi (butir 2), bukan `onsubmit="return confirm(...)"`.

### 2. Gate hapus divisi (ketik + sandi ulang + token sekali pakai)
- `GET /divisi/{division}/hapus/konfirmasi` (name `divisions.destroy.confirm`) — admin saja (403 untuk peran lain); tampilkan nama/kode divisi + jumlah tahun/KPI/nilai yang akan ikut terhapus (hitung lewat `YearImpact`/query; halaman tetap menampilkan pesan "divisi masih punya tahun → tidak bisa dihapus" bila ada tahun — aturan lama tetap: `destroy` menolak divisi yang masih punya tahun, jangan dilonggarkan).
- `DELETE /divisi/{division}` (name `divisions.destroy`, sudah ada) wajib: `confirm` = teks **`HAPUS {CODE}`** case-sensitive (mis. `HAPUS FIN`), `password` (`current_password`), `ack` accepted, `confirm_token` (pola cache sama seperti salin; pakai `op='division_delete'`, TTL 10 menit, sekali pakai, terikat user + division). Kurang satu → **422**, divisi utuh. `admin` saja; `staff`/`manager`/`submitter`/`director` → 403.
- Setelah sukses: redirect `/divisi` + status, dan tulis `Log::info('division.deleted', [...])` (seperti yang sudah ada; `change_logs` tidak dipakai karena barisnya ikut hilang).
- View `resources/views/divisions/delete_confirm.blade.php` (baru, pola sama dengan `copy_confirm.blade.php`: ringkasan dampak, checkbox `ack`, input `confirm` placeholder `HAPUS {CODE}`, input `password`, hidden `confirm_token`, tombol bahaya "Hapus divisi", tautan Batal).

### 3. Snapshot: daftar + tombol Pulihkan bergerbang
- Di `/divisi` (per divisi, di dalam blok Zona berbahaya / bagian "Riwayat snapshot"), tampilkan **10 snapshot terakhir** milik divisi itu (urut `created_at` desc): waktu (WITA lewat `App\Support\Waktu::wita()`), tahun tujuan, `from_year` → `year`, ringkasan `row_counts` (mis. "62 KPI · 744 nilai · 355 bukti"), oleh siapa (`createdBy->username`), status **Sudah dipulihkan** (`restored_at` terisi) atau belum; tombol **"Pulihkan"** berupa tautan GET `GET /divisi/{division}/snapshot/{snapshot}/pulihkan/konfirmasi` (name `divisions.snapshot.restore.confirm`) — **hanya** untuk snapshot milik divisi itu (snapshot divisi lain → 404).
- Halaman konfirmasi restore (pakai view terpisah `resources/views/divisions/restore_confirm.blade.php`): ringkasan "Tahun {year} akan DIKEMBALIKAN ke isi snapshot {waktu}: {jumlah} KPI, … ; baris tahun {year} yang sekarang dihapus lebih dulu." Wajib: `confirm` = teks **`PULIHKAN {tahun}`** case-sensitive, `password` (`current_password`), `ack` accepted, `confirm_token` (`op='year_restore'`, terikat user + division + snapshot id, 10 menit, sekali pakai).
- `POST /divisi/{division}/snapshot/{snapshot}/pulihkan` (name `divisions.snapshot.restore`) → `YearSnapshotService::restore($snapshot, $user->id)` (transaksi, semua atau tidak sama sekali); setelah sukses: redirect `/divisi` + status "Tahun {year} dipulihkan dari snapshot #{id}." dan `Log::info('year.restored', [...])`. Snapshot tidak ditemukan / bukan milik divisi → 404. Peran selain admin → 403.

### 4. `/persetujuan` — polish tampilan `year_copy`
- Sudah ada label dasar dari Pass A; rapikan agar `year_copy` menampilkan: "Salin master {from} → {to}", ringkasan dampak dari `payload.counts` ("62 KPI, 5 kategori, 744 nilai bulan, 0 bukti, 0 riwayat perubahan akan diganti"), alasan pengaju, dan setelah approved tampilkan `payload.snapshot_id` ("snapshot #{id}"). Tombol Setujui/Tolak tetap; jangan ubah controller selain yang perlu.

### 5. Spec, halaman, dan status
- `docs/spec-gs-appraisal.md`: baris keputusan **K19** sudah ditambah Pass A — lengkapi bila belum menyebut: gate hapus divisi (`HAPUS {CODE}`), restore via halaman `/divisi` (`PULIHKAN {tahun}`), dan bahwa `gs:restore-year` tetap tersedia untuk CLI. Perbarui baris **Status** (commit & angka tes; sebut **belum di-deploy**).
- Jangan mengubah `YearCopyService`/`YearSnapshotService`/`YearImpact` kecuali bug nyata; jangan mengubah alur `kpi_update`; jangan menyentuh `docs/data`/`database/data`.

## Tes pengunci — `tests/Feature/GsDestructiveUiTest.php` (baru)

`RefreshDatabase` SQLite `:memory:`, pola `setUp` seperti `tests/Feature/GsDestructiveGateTest.php` (baca dulu; helper `makeUser`, `gs:import-2025 --fresh`, `gs:copy-year 2025 2026`). Token sah: ambil dari halaman konfirmasi (`preg_match('/name="confirm_token" value="([^"]+)"/', …)`) — lebih jujur daripada `Cache::put` manual.

1. `/divisi` (admin): tombol salin berupa **tautan** ke `divisions.year.copy.confirm` (assert lihat URL `/divisi/1/tahun/2026/salin/konfirmasi`), bukan form POST langsung; teks "Zona berbahaya" ada; tombol hapus divisi mengarah ke halaman konfirmasi.
2. `GET /divisi/{d}/tahun/2026/salin/konfirmasi` (admin) 200 memuat ringkasan dampak (jumlah KPI tahun 2026) + input `confirm`, `password`, `ack`, `confirm_token`; `staff`/`manager`/`submitter` → 403.
3. `GET /divisi/{d}/hapus/konfirmasi` (admin) 200; peran lain 403. `DELETE /divisi/{d}` tanpa ketik `HAPUS {CODE}` benar → 422 (mis. `hapus FIN`, kode salah), tanpa sandi → 422, token kedaluwarsa/terpakai ulang → 422; semuanya: divisi tetap ada. Dengan ketik + sandi + ack + token → terhapus (pakai divisi kosong tanpa tahun, mis. `DIV_X`), redirect `/divisi`.
4. Hapus divisi yang masih punya tahun → tetap ditolak (422/redirect galat) walau gerbang lengkap.
5. Snapshot: setelah satu `YearCopyService::copy(...)` (atau `gs:copy-year … --force --confirm=2026`) di DB tes, `/divisi` menampilkan snapshot (tahun, jumlah baris, username) + tautan `…/snapshot/{id}/pulihkan/konfirmasi`.
6. `GET …/snapshot/{id}/pulihkan/konfirmasi` (admin) 200; snapshot milik divisi lain → 404; peran lain → 403.
7. `POST …/snapshot/{id}/pulihkan` tanpa ketik `PULIHKAN 2026` / sandi salah / ack kosong / token salah → 422 dan tahun **tidak** berubah. Dengan gerbang lengkap → 200/redirect, isi tahun 2026 kembali persis seperti snapshot (62 KPI, 744 nilai), `restored_at` + `restored_by` terisi.
8. Token salah `op` (token salin dipakai di endpoint restore, atau sebaliknya) → 422.
9. Regresi: seluruh suite lama tetap hijau (angka tes naik; golden 2025 `dept_score` 0.9929024064 + distribusi 21/8/0/0/5, 2026 `dept_score` 1.0166856060606053 tetap).

## Larangan

- **JANGAN membaca `.env`** (opencode auto-reject); pakai `database/seeders/AdminUserSeeder.php` / helper di `tests/Feature/GsAuthTest.php`, `GsDestructiveGateTest.php`.
- **JANGAN `migrate:fresh` / `migrate:reset` / `db:wipe`** ke DB MySQL dev `gs_appraisal`; tes hanya SQLite `:memory:`. Jangan menyentuh produksi. Jangan deploy, jangan push.
- Tanpa dependensi composer/npm baru, tanpa langkah build; CSS baru masuk `public/css/app.css` (token yang ada).
- Selesai: commit di `main` (`CLK-305 Pass B: … — N tes/M assertion`), lapor hash commit, hasil `php artisan test` (passed/assertions), berkas berubah, dan pernyataan **belum di-deploy**.
