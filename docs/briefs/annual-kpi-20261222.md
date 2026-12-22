# Brief — KPI tahunan (Audit Rating & Cost Performance): satu nilai, bukan bulanan

Permintaan Iwan: "khusus untuk **Audit Rating** dan **Cost Performance** hanya diambil 1 nilai saja (tidak bulanan). perbaiki".

Fakta data (dicek Lead di `docs/data/kpi_2025.json`): 4 KPI pada dua kategori itu — baris 62 `Audit rating by IAS` (skor, S(+), target 94), 63 `BOTO` (%, A(-), 100), 64 `NPI` (Indeks, A(-), 0.98, **F=1 override manual**), 65 `FF` (Indeks, A(-)) — **tidak punya nilai bulanan sama sekali**; hanya kolom F (tahunan). Di aplikasi sekarang `kpis.annual_realisasi` sudah ada dan dipakai lebih dulu oleh `KpiScoreCalculator::annualRealization()`, tetapi matriks masih menampilkan 12 sel bulanan untuk keempat KPI ini.

Keputusan Dea (Iwan belum menjawab pertanyaan; dipilih yang paling ringan dan tidak menambah tabel):
- Tampilan matriks: baris KPI tahunan menampilkan **satu sel lebar menggantikan 12 kolom bulan** (`colspan="12"`), isinya nilai tahunan; klik sel → modal **Nilai Tahunan** berisi satu kolom **Realisasi** + Simpan/Batal (+ tab Riwayat). **Tanpa tab Bukti** (tidak ada bukti bulanan untuk KPI tahunan).
- Penyimpanan: kolom `kpis.annual_realisasi` (sudah ada, `double`, cast `float`). Riwayat perubahan memakai `change_logs` dengan `field = 'realisasi_tahunan'` dan `month = null`.
- Penanda tahunan: kolom baru **`kpis.is_annual`** (boolean, default false).

## Yang dikerjakan

1. **Migrasi baru** `database/migrations/…_add_is_annual_to_kpis_table.php`: tambah `is_annual` boolean default false; lalu **backfill**: `true` untuk KPI yang kategorinya bernama `Audit Rating` atau `Cost Performance` (nama kategori ada di `kpi_categories.name`, relasi `category_id`). Sediakan juga `down()`.
2. **Model `App\Models\Kpi`**: tambahkan `is_annual` ke `$fillable`/cast bool (ikuti gaya model yang ada).
3. **Importer**: `gs:import-2025`, `gs:import-year`, dan `gs:copy-year` — set `is_annual = true` bila nama kategori ∈ `['Audit Rating', 'Cost Performance']`, selain itu false. (`gs:copy-year` harus ikut menyalin penanda ini; `annual_realisasi` tetap disalin NULL seperti sekarang.)
4. **Route** (`routes/web.php`) dalam grup `auth`, sertakan nama yang konsisten:
   - `GET  /kpi/{kpi}/tahunan` → `MatrixController@editAnnual`, name `matrix.annual`
   - `PUT  /kpi/{kpi}/tahunan` → `MatrixController@updateAnnual`, name `matrix.annual.update`
5. **`MatrixController`**:
   - `editAnnual(Request $request, Kpi $kpi)`: `abort_unless($kpi->is_annual, 404)`; ambil `$year = $kpi->year`, `$history` (ChangeLog 10 terakhir), nilai sekarang dari `$kpi->annual_realisasi`; kirim ke view `matrix._annual_body` (fragmen modal, `['modal' => true]`) bila `modal=1`/XHR, else halaman penuh `matrix.annual`.
   - `updateAnnual(Request $request, Kpi $kpi)`: `abort_unless($kpi->is_annual, 404)`; `abort_if($kpi->year->isArchived(), 423)`; validasi `realisasi` => `['nullable','numeric']` (nilai kosong = hapus nilai → null); simpan ke `kpis.annual_realisasi`; tulis `ChangeLog` (`kpi_id`, `month` null, `field` `realisasi_tahunan`, `old_value`/`new_value` string/format rapi, `user_id`); redirect kembali ke `/years/{year}/matriks` (atau ke `?bulan` yang sama bila ada) dengan pesan status.
   - **Blokir bulanan untuk KPI tahunan**: di `update()` (dan `edit()` boleh 404) → bila `$kpi->is_annual` → `abort(422)` atau redirect dengan galat yang jelas; jangan biarkan nilai bulanan ditulis untuk KPI tahunan. Jangan mengubah perilaku KPI biasa.
6. **Matriks** (`resources/views/matrix/index.blade.php`, tab kategori sudah ada): di dalam loop KPI, bila `$kpi->is_annual`:
   - setelah kolom Target, render **satu** `<td class="m annual" colspan="12">` berisi nilai `annual_realisasi` (pakai `\App\Support\NumberFormat::trim`, `—` bila null), tautan `<a href="{{ route('matrix.annual', $kpi) }}" data-cell-modal>` untuk tahun berjalan; untuk tahun arsip tampilkan nilai saja (`<span class="cell-value">`) — tanpa tautan, sama seperti sel arsip sekarang.
   - KPI biasa tetap 12 sel seperti sekarang. Header tabel tidak diubah.
7. **View baru**: `resources/views/matrix/_annual_body.blade.php` (isi modal: judul `[data-modal-title hidden] Nilai Tahunan — <plan_activity>`; form `PUT` ke `matrix.annual.update` dengan `@csrf @method('PUT')`, input `number step=any` name `realisasi` (value dari `annual_realisasi` via NumberFormat), tombol **Simpan** + **Batal** `data-modal-close` untuk modal; bila arsip → teks baca saja; sertakan daftar **Riwayat Perubahan (10 terakhir)** seperti di `_cell_body`). Plus `resources/views/matrix/annual.blade.php` (halaman penuh tanpa JS) — tiru `matrix/cell.blade.php`.
8. **JS**: dialog modal yang sudah ada (`public/js/app.js`) memuat fragmen lewat `fetch(url + '?modal=1')` lalu menyuntik HTML ke badan modal dan menamai judul dari `[data-modal-title]`; pastikan tautan `data-cell-modal` → `matrix.annual` bekerja tanpa perubahan besar (kalau JS meng-hardcode route sel bulanan, sesuaikan agar memakai `href` tautan). Form di modal dikirim dengan `fetch` lalu reload — pastikan form `PUT` di modal tahunan ikut ditangani (`data-cell-form` atau penanda sejenis).
9. **Tes** (baru `tests/Feature/GsAnnualKpiTest.php` + sesuaikan tes lama bila perlu):
   - KPI kategori Audit Rating/Cost Performance punya `is_annual` true setelah impor/flag; kategori lain false.
   - Halaman matriks: baris tahunan punya `colspan="12"` dan tautan `tahu.nan`; baris biasa tetap 12 `td.m`.
   - `PUT /kpi/{id}/tahunan` menyimpan `annual_realisasi` + menambah `change_logs` (`field` `realisasi_tahunan`), dan `GET /kpi/{id}/tahunan` mengembalikan 200 (fragmen tanpa `<html>` untuk `?modal=1`).
   - KPI tahunan di tahun arsip → `PUT` tahunan **423**; `PUT` tahunan untuk KPI non-tahunan → **404**; `PUT /kpi/{id}/bulan/1` untuk KPI tahunan ditolak (tidak menulis `kpi_month_values`).
   - Skor: KPI tahunan dengan `annual_realisasi` terisi memakai nilai itu sebagai F (assert lewat `KpiScoreCalculator` pada fixture kecil) — dan **tes golden 2025 harus tetap hijau tanpa perubahan angka** (NPI 1,018 dsb.).
   - Seluruh suite (75 tes) hijau.

## Verifikasi
- `php -d memory_limit=768M artisan test` → hijau; sebut jumlah tes/assertion.
- `php artisan migrate --force` di DB dev lalu `php artisan gs:import-year 2026 --force` (atau cukup `tinker` untuk set flag pada data dev) dan pastikan 4 KPI 2026 (Audit Rating + BOTO/NPI/FF) `is_annual = true`.
- Cek HTTP lokal: `/years/2026/matriks` tab Audit Rating & Cost Performance menampilkan satu sel lebar; klik → modal `Nilai Tahunan`.

## Larangan
JANGAN membaca `.env`; jangan mengubah data `kpi_2025.json`/`kpi_2026.json`; jangan menyentuh skor/print/export selain yang diperlukan; jangan commit/push/deploy; jangan menambah dependensi.
