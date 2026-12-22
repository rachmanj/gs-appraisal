# Brief kecil — hilangkan "kotak" pada tab terpilih

Iwan: tab terpilih di `/years/2026/matriks` dan di modal **Isian KPI** menampilkan kotak pada nama tab; minta **kotak itu dihilangkan**.

Sebabnya sudah diukur Lead: bukan border tab, melainkan **focus ring bawaan aplikasi** — `.tab:focus { outline: 2px solid var(--accent); outline-offset: 2px; }` di `public/css/app.css` baris ~481. Saat tab diklik, `document.activeElement` tetap tombol tab sehingga outline itu menempel pada tab terpilih. Terukur di Playwright: `outline: rgb(15, 118, 110) solid 2px`, `outlineOffset: 2px` pada tombol `Project Support (24)` (halaman) dan `Bukti (0)` (modal). Garis bawah 2 px dan warna aksen tab terpilih (`.tab[aria-selected="true"]`) **bukan** masalah — pertahankan.

## Perubahan
1. `public/css/app.css`: ubah focus ring tab menjadi hanya untuk navigasi **keyboard**, yaitu ganti `.tab:focus { … }` menjadi `.tab:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }` — dan pastikan di klik mouse tidak ada outline (`:focus:not(:focus-visible) { outline: none; }` boleh ditambahkan bila perlu). Jangan memakai `!important`, jangan menghapus indikator aksesibilitas keyboard (panah kiri/kanan, Home/End masih memindah fokus — saat itu ring harus tetap tampil).
2. Jangan ubah `outline` untuk elemen lain (input, tombol `.btn`, `.paste-zone`) dan jangan ubah `public/js/app.js` kecuali benar-benar perlu.
3. Tes (`tests/Feature/GsUiTest.php`): tambahkan pengunci agar `public/css/app.css` memakai `.tab:focus-visible` (bukan `.tab:focus {`), dan tidak ada lagi aturan `.tab:focus {` yang memberi outline pada klik mouse.

## Verifikasi wajib (laporkan angkanya)
- `php -d memory_limit=768M artisan test` → jumlah tes / assertion (sebelum: 92 passed / 595 assertions).
- Playwright lokal (`~/.hermes/hermes-agent/venv/bin/python`, login `rachmanj` / `password`), viewport 1440×900:
  1. `/years/2026/matriks`: klik tab kedua → laporkan `getComputedStyle(document.activeElement).outlineStyle` dan `outlineWidth` (harus `none` / `0px`), sementara `aria-selected="true"` tetap di tab itu dan `borderBottomWidth` tetap `2px`.
  2. Buka modal sel → klik tab **Bukti** → sama: outline `none`, tab aktif berpindah, panel berganti.
  3. Uji keyboard: fokuskan tab pertama lalu tekan `ArrowRight` (atau `Tab`) → laporkan bahwa ring fokus **muncul** (`outlineWidth` 2px) saat navigasi keyboard.

## Larangan
JANGAN membaca `.env`; jangan mengubah controller/route/migrasi/data/view; jangan commit, push, deploy; jangan menambah dependensi.
