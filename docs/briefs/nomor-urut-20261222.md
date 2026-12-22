# Brief — kolom nomor urut pada semua tabel di tab /years/{tahun}/matriks

Iwan: "tambahkan kolom nomor urut pada semua table di tabs /years/2026/matrix".

## Kondisi sekarang
`resources/views/matrix/index.blade.php` merender satu `<div class="tab-panel">` per kategori, masing-masing berisi `<table class="matrix">` sendiri. `thead` = `Plan Activity` (`th.plan`) · `Satuan` (`th.sat`) · `Indikator` (`th.ind`) · `Target` (`th.tgt`) · lalu 12 kolom bulan `th.m` (atau satu `th.m.ytd` untuk tab tahunan Audit Rating / Cost Performance). Kolom kiri menempel (sticky): `.plan{left:0}` `.sat{left:300px}` `.ind{left:380px}` `.tgt{left:460px}` di `public/css/app.css` ±baris 365–372, dan aturan reset `.cat, .plan, .sat, .ind, .tgt { position: static; … }` di dalam `@media (max-width: 860px)`.

## Perubahan yang diminta
1. `resources/views/matrix/index.blade.php` — tambahkan **kolom pertama `No`** pada `thead` dan `td class="no"` pada tiap baris `tbody` di **semua** panel kategori (termasuk panel tahunan): nomor urut **per tabel**, mulai 1 untuk tiap kategori (pakai `$loop->iteration` dari `@foreach ($category->kpis as $kpi)`), rata kanan. Jangan mengubah `resources/views/matrix/_annual_body.blade.php` (itu modal Nilai Tahunan / halaman annual, bukan tab matriks) dan jangan mengubah `matrix/annual.blade.php`.
2. `public/css/app.css` — kolom baru ikut menempel di kiri dan menggeser kolom sticky lain:
   - `.no { position: sticky; left: 0; width: 44px; min-width: 44px; max-width: 44px; background: var(--surface) !important; z-index: 4; text-align: right; }`
   - `.plan { left: 44px }` (sebelumnya 0) · `.sat { left: 344px }` (sebelumnya 300) · `.ind { left: 424px }` (sebelumnya 380) · `.tgt { left: 504px }` (sebelumnya 460); lebar `.plan/.sat/.ind/.tgt` tidak berubah (300/80/80/80).
   - tambahkan `table.matrix thead th.no` ke aturan kepala tabel yang sudah ada (`background: var(--surface-alt) !important; z-index: 8;`) supaya tidak transparan saat digulir.
   - di dalam `@media (max-width: 860px)` tambahkan `.no` ke daftar reset `position: static` (jangan menghapus `.cat` dari aturan itu — ada tes yang membaca teks `.cat, .plan`).
   Jangan menghapus atau mengganti nama aturan `.cat` yang masih ada.
3. `tests/Feature/GsUiTest.php` — sesuaikan tes yang mengunci posisi sticky: regex `\.plan\s*\{[^}]*left:\s*0\s*;` sekarang harus memeriksa `.no ... left: 0;` dan `.plan ... left: 44px;`. Tambahkan satu tes baru: halaman `/years/{tahun}/matriks` dengan 2 kategori (masing-masing 2 KPI) memuat `>No</th>`, dan tiap tabel punya nomor urut yang **mulai ulang dari 1** — assert isi `<td class="no">1</td>` muncul 2 kali dan `<td class="no">2</td>` 2 kali.

## Verifikasi wajib (laporkan angkanya)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: **106 passed / 631 assertions**), semua hijau.
- Sebut berkas yang diubah + ringkasan diff.

## Larangan
JANGAN membaca `.env`; jangan mengubah berkas data (`docs/data/*.json`, `database/data/*.json`); jangan menyentuh controller/route/migration; jangan commit, push, deploy; jangan menambah dependensi; jangan mengubah `.cat` selain menambah `.no,` di daftar yang sama.
