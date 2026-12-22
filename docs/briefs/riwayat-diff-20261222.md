# Brief — /riwayat: tampilkan "Nilai Lama → Baru" dengan rapi (diff master KPI, bukan JSON mentah)

Iwan menyetujui usul Lead: baris riwayat ber-`field = master` (dibuat `YearController::update` saat admin mengedit master KPI) sekarang menampilkan snapshot JSON mentah di kolom **Nilai Lama → Baru**, contoh:

`{"plan_activity":"Aplikasi Fleet Management System (FMS, sinkronisasi dgn car track)","satuan":"Month","indikator":"A(-)","target_number":null,"target_month":7,"sort":18} → {"plan_activity":"Pembuatan Aplikasi Pratasaba ERP", ...}`

Target: kolom itu menampilkan **hanya field yang berubah** dalam bahasa manusia, dan tampilan tetap rapi di HP.

## Perubahan yang diminta

1. **Presentasi** — tambahkan helper kecil, mis. `app/Support/ChangeLogPresenter.php` (nama bebas, tapi jangan taruh logika di Blade), dengan API kira-kira:
   `ChangeLogPresenter::rows(ChangeLog $log): array` → daftar `['label' => string, 'from' => string, 'to' => string]`,
   dan `ChangeLogPresenter::isRaw(ChangeLog $log): bool` (true bila data bukan snapshot yang dikenali sehingga view jatuh ke tampilan lama).
   Aturan untuk `field === 'master'`:
   - `old_value`/`new_value` adalah JSON snapshot KPI (bisa `null`). `json_decode`; kalau gagal/atau bentuknya bukan array → `isRaw = true`, tampilkan seperti sekarang (tetap di-wrap, jangan `white-space: nowrap`).
   - Bandingkan kunci: `plan_activity`, `satuan`, `indikator`, `target_number`, `target_month`, `sort`.
   - Label manusiawi: `Plan Activity`, `Satuan`, `Indikator`, `Target`, `Urutan`.
   - **Target** digabung dari `target_number` + `target_month`: bila `target_month` terisi → nama bulan Indonesia (pakai `App\Support\IndonesianMonth` yang sudah ada; mis. 7 → `Juli`), selain itu `target_number` bila tidak null, dan kosong → `—`.
   - Nilai kosong ditulis `—`. **Hanya field yang berbeda** yang dikeluarkan. Bila tidak ada perbedaan apa pun → satu baris `Tanpa perubahan`.
   - Nilai teks panjang tidak dipotong paksa, tapi harus membungkus (CSS `overflow-wrap: anywhere`) supaya tidak melebar di 390 px.
2. **View `resources/views/history/index.blade.php`** — sel "Nilai Lama → Baru" memakai presenter: untuk setiap baris diff tulis `Label: <lama> → <baru>`; jangan lagi memakai `<code>` untuk kasus master. Untuk field lain (`realisasi`, `realisasi_month`, `remarks`, `evidence`, `year`, `signatory`) tetap seperti sekarang (nilai kosong → `∅` seperti kini), tapi beri pembungkus yang bisa membungkus teks panjang. Tampilan tabel, filter, pagination, dan kolom lain **jangan** diubah.
3. **Tes** (`tests/Feature/GsHistoryTest.php`): tambahkan/k sesuaikan minimal:
   - log `master` dengan plan_activity + target berubah → halaman memuat `Plan Activity` dan teks `Aplikasi Fleet Management System` → `Pembuatan Aplikasi Pratasaba ERP`, memuat `Target`, dan **tidak** memuat potongan JSON mentah seperti `{"plan_activity"`;
   - log `master` tanpa perubahan → memuat `Tanpa perubahan`;
   - log `realisasi` tetap menampilkan nilai lama → baru seperti sekarang (tes lama tetap hijau).

## Verifikasi yang wajib dilaporkan
- `php -d memory_limit=768M artisan test` → jumlah tes / assertion (sebelum: 87 passed / 570 assertions, semua hijau).
- Jalankan server lokal dan ukur di Playwright (`~/.hermes/hermes-agent/venv/bin/python`, login `rachmanj` / `password`) pada **390×844** dan **1440×900** di `/riwayat`: tidak ada `{"plan_activity"` di halaman; baris master menampilkan label + tanda panah; `document.documentElement.scrollWidth - clientWidth` = 0 (tidak ada overflow horizontal).

## Larangan
JANGAN membaca `.env`; jangan mengubah skema, controller yang menulis `change_logs`, atau data; jangan mengubah halaman lain; jangan commit, push, deploy; jangan menambah dependensi.
