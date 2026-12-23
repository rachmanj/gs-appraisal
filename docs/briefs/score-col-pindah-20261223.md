# Brief — pindahkan kolom Score ke antara Target dan bulan Januari (CLK-291)

Permintaan Iwan: "tempatkan score tersebut #CLK291 di sebelah kanan kolom target (diantara kolom target dan kolom bulan Januari)".

Keadaan sekarang (commit `33299e1`): kolom `Score` ada di **paling kanan** setiap tabel tab di `resources/views/matrix/index.blade.php` — `<th class="score">Score</th>` sesudah blok `@if ($isAnnualCategory) … YTD … @else … 12 bulan … @endif` di `<thead>`, dan `<td class="score">…</td>` sesudah blok sel bulanan/tahunan di `<tbody>`.

## Yang diminta (hanya urutan kolom; nilai & format TIDAK berubah)
Di `resources/views/matrix/index.blade.php`, pindahkan kolom Score ke **tepat sesudah `<th class="tgt">Target</th>` / `</td>` kolom Target**, sebelum blok bulan/YTD:

- `<thead>`: urutan akhir harus `No · Plan Activity · Satuan · Indikator · Target · Score · (Januari…Desember ATAU YTD)`.
- `<tbody>`: urutan sel per baris harus sama — `td.no, td.plan, td.sat, td.ind, td.tgt`, lalu `td.score`, baru sel bulanan/tahunan (`@if ($kpi->is_annual) … @else @for … @endfor @endif`).
- Isi sel tetap sama persis: `@php $score = $scoresByKpi[$kpi->id] ?? null; @endphp` lalu angka `%` (mis. `105%`) atau `<span class="muted">-</span>`.
- Pastikan hanya ada **satu** `<th class="score">` dan **satu** `<td class="score">` per tabel/baris (hapus yang lama, jangan digandakan).

## CSS — jangan buat kolom Score menempel (sticky)
- `public/css/app.css` saat ini: `table.matrix th.score, table.matrix td.score { min-width: 84px; text-align: right; white-space: nowrap; }` dan `table.matrix td.score { font-variant-numeric: tabular-nums; font-weight: 600; }`. **Biarkan apa adanya** (tanpa `position: sticky`, tanpa `left`) — kolom sticky kiri tetap hanya `.no/.plan/.sat/.ind/.tgt` di 0/44/344/424/504 px.
- Jangan mengubah aturan `.no/.plan/.sat/.ind/.tgt`, `.evidence-btn`, `:focus-visible`, atau aturan `.m/.ytd`.

## Tes
- Bila ada tes yang mengunci urutan kolom (cek `tests/Feature/GsMatrixTest.php`, `tests/Feature/GsUiTest.php`), sesuaikan; tambahkan satu assert pengunci bahwa di HTML halaman matriks, indeks `th.score` berada **di antara** `th.tgt` dan `th.m`/`th.ytd` (mis. substr/posisi string), bukan lagi paling akhir.

## Verifikasi wajib (laporkan)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: **117 passed / 665 assertions**), semua hijau.

## Larangan
JANGAN membaca `.env`; jangan mengubah rumus skor, controller, data JSON, atau migrasi; jangan commit, push, deploy; jangan menambah dependensi.
