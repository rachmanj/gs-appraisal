# Brief kecil — tab Audit Rating & Cost Performance: satu kolom **YTD**, kolom bulan dihapus

Iwan: "bikin supaya tab audit rating dan cost performance hanya menampilkan 1 kolom value saja dengan label **YTD** (bulanannya dihapus saja)".

Keadaan sekarang (`resources/views/matrix/index.blade.php`): header tabel selalu 12 kolom bulan (Jan–Des) untuk semua tab; baris KPI tahunan (`$kpi->is_annual`) memakai satu sel `<td class="m annual" colspan="12">` sehingga masih ada 12 judul bulan di atasnya.

## Yang dikerjakan

1. `resources/views/matrix/index.blade.php` — di dalam loop kategori, hitung:
   `$isAnnualCategory = $category->kpis->isNotEmpty() && $category->kpis->every(fn ($k) => (bool) $k->is_annual);`
   - **Bila `$isAnnualCategory`**: `thead` merender **satu** kolom nilai sesudah `Target`, dengan judul **`YTD`** (`<th class="m ytd">YTD</th>`) — **tanpa** 12 kolom bulan. Di `tbody`, tiap KPI merender **satu** sel `<td class="m ytd">` (boleh tetap `annual` untuk kelas pewarnanya, tapi **tanpa `colspan`**): isi `annual_realisasi` ([NumberFormat](NumberFormat::trim), `—` bila kosong), tautan `data-cell-modal` ke `route('matrix.annual', $kpi)` untuk tahun berjalan; untuk tahun arsip cukup teks (tanpa tautan).
   - **Kategori lain** (KPI bulanan): tepat seperti sekarang — 12 kolom bulan + 12 sel per baris. Jangan mengubah apa pun di situ.
   - Kategori campuran (ada KPI tahunan dan bulanan) tetap memakai jalur lama (12 kolom bulan + sel tahunan `colspan="12"`), supaya aman.
2. `public/css/app.css` — tambahkan gaya kolom YTD, mis. `table.matrix th.ytd, table.matrix td.ytd { min-width: 140px; text-align: right; }` (jangan pakai `!important`, jangan merusak `.m` yang sudah ada). Bila perlu, atur `table.matrix td.ytd a` agar tampilannya sama dengan sel biasa.
3. **Tes**:
   - `tests/Feature/GsAnnualKpiTest.php` — sesuaikan tes yang mengunci `colspan="12"` untuk kategori tahunan menjadi: panel kategori tahunan memuat `<th class="m ytd">YTD</th>`, **tidak** memuat judul bulan di tabel kategori itu (mis. `Januari`/`Desember` pada panel), dan tiap baris tahunan hanya punya **1** sel nilai.
   - `tests/Feature/GsUiTest.php` — kalau ada tes yang mengharap 12 kolom bulan untuk kategori Audit Rating/Cost Performance, sesuaikan; jangan melemahkan tes kategori lain (tab Dept/Div, Project Support, Compliance tetap 12 kolom bulan).
   - Seluruh suite harus hijau (sebelum: 85 tes / 378 assertion).

## Verifikasi (laporkan angkanya)
- `php -d memory_limit=768M artisan test` → hijau, jumlah tes/assertion.
- Jalankan server lokal (port bebas, mis. 8022) lalu ukur dengan Playwright (`~/.hermes/hermes-agent/venv/bin/python`) pada 1440×900, login admin (`rachmanj` / `password`):
  - buka tab **Cost Performance** → jumlah `th` di panel itu = 5 (Plan Activity, Satuan, Indikator, Target, YTD), judul `YTD` ada, tidak ada teks bulan; jumlah `td.m` per baris = **1**;
  - buka tab **Audit Rating** → sama (1 sel);
  - buka tab **Dept / Div Performance** → 12 kolom bulan tetap ada (judul `Januari`…`Desember`) dan 12 sel per baris;
  - klik sel YTD di Cost Performance → modal **Nilai Tahunan** terbuka.

## Larangan
JANGAN membaca `.env`; jangan mengubah skoring, route, controller, modal, atau data; jangan commit/push/deploy; jangan menambah dependensi.
