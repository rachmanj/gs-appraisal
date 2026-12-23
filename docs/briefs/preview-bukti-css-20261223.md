# Brief — perbaiki warna & tata letak `.evidence-btn` (kalah oleh `table.matrix td a`)

Hasil CLK-290 sudah benar secara fungsi (modal "Bukti — Maret 2026" terbuka, gambar tampil, link `/bukti/{id}/lihat` jalan, 115 tes/658 assertion hijau). Satu cacat tampilan terukur Lead di dev:

- `public/css/app.css` baris 362 `table.matrix td a { display: block; color: inherit; text-decoration: none; … }` punya spesifisitas (0,1,3) — **menang** atas `.evidence-btn` (0,1,0) baris 383.
- Akibatnya tombol `Lihat` di sel: `color` jadi `rgb(86,102,121)` (ikut `--ink-muted` milik `.cell-meta`, bukan aksen) dan `display` jadi `block` (turun baris sendiri, bukan `inline-block`). Diukur: `w=70 h=21`.

## Yang diminta (hanya CSS)
Di `public/css/app.css`, ganti blok `.evidence-btn` (baris ~383) sehingga selektornya cukup kuat dan mengembalikan tampilan pill:

```css
table.matrix td a.evidence-btn {
    display: inline-block;
    margin-left: 4px;
    padding: 2px 7px;
    border: 1px solid var(--accent);
    border-radius: 999px;
    font-size: 11px;
    line-height: 1.5;
    color: var(--accent);
    text-decoration: none;
}

table.matrix td a.evidence-btn:hover { background: var(--surface-alt); }
```

- Jangan mengubah baris 362 (`table.matrix td a`), aturan `.no/.plan/.sat/.ind/.tgt`, atau aturan `:focus-visible` (baris 516–517).
- Jangan menyentuh view, controller, route, atau tes lain.

## Tes pengunci
Tambahkan **satu** tes di `tests/Feature/GsUiTest.php` (pola file_get_contents yang sudah ada): `public/css/app.css` memuat selektor `table.matrix td a.evidence-btn` dan memuat `color: var(--accent)` di blok itu.

## Verifikasi wajib (laporkan)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: **115 passed / 658 assertions**), semua hijau.

## Larangan
JANGAN membaca `.env`; jangan commit, push, deploy; jangan menambah dependensi; jangan mengubah perilaku JS/modal.
