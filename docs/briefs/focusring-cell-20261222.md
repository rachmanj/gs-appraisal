# Brief — focus ring masih muncul di sel tab Cost Performance sesudah modal ditutup

Keluhan Iwan: "Di tab Cost Performance kok masih muncul focus ring, seharusnya tidak muncul".

## Akar masalah (diukur Lead di produksi, Chromium 1440)
Bukan pada tombol tab (itu sudah benar: klik tab `outline: none 0px`). Ring muncul pada **tautan sel** (`td.m a` / `td.ytd a`) saat modal ditutup dengan **Escape**:

- `public/js/app.js` `openModal(url, trigger)` menyimpan `lastTrigger = trigger`, lalu listener `dialog.addEventListener('close', …)` selalu memanggil `lastTrigger.focus()`.
- Karena penutupan memakai keyboard (Escape), Chrome menganggap fokus itu `:focus-visible` → outline bawaan browser (`auto 1px`, hitam) tampil sebagai kotak di sekeliling sel YTD (di tab Cost Performance sel YTD lebar 140 px sehingga paling kelihatan). Diukur: `document.activeElement` = `<a>` isi `—`, `outline auto 1px rgb(16,16,16)`, `matches(':focus-visible') = true`.
- Kalau modal ditutup dengan klik tombol × (mouse), tidak ada ring (`outline none`). Di tab lain gejalanya sama (sel bulanan), hanya kurang mencolok.

## Yang diminta
1. `public/js/app.js`
   - Tambahkan penanda interaksi: `var lastPointerAt = 0;` dan di `document.addEventListener('pointerdown', …)` (capture) set `lastPointerAt = Date.now();`. (Boleh nama lain, yang penting perilakunya benar.)
   - Di handler klik `[data-cell-modal]` (sekitar baris 358): teruskan apakah dibuka dari keyboard — klik mouse punya `e.detail > 0`, Enter/Space di tautan memberi `e.detail === 0`. Panggil `openModal(url, link, e.detail === 0)`.
   - `openModal(url, trigger, viaKeyboard)`: simpan `lastTrigger`, dan hanya set `restoreFocus = !!viaKeyboard` (default `false` bila argumen tidak dikirim).
   - Listener `close`: bila `restoreFocus` dan ada `lastTrigger` → `lastTrigger.focus()`; **selain itu jangan memindahkan fokus ke trigger** dan bereskan fokus yang ditinggalkan browser: `if (document.activeElement && document.activeElement.blur) document.activeElement.blur();` supaya outline bawaan tidak tampil. (Kode harus tahan bila `document.activeElement` null.)
   - Jangan mengubah perilaku lain: `submitCellForm` tetap `location.reload()` sesudah 302, fetch modal tetap memakai `X-Requested-With`, `initTabs`/`initEvidencePaste` tetap dipanggil.
2. `public/css/app.css` — tambahkan satu aturan pengaman sejajar pola tab (baris ~482): `table.matrix td a:focus:not(:focus-visible) { outline: 0; }` **dan** `table.matrix td a:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }` supaya pengguna keyboard tetap punya penanda yang rapi dan tidak bertabrakan dengan `outline-offset` sel. Jangan menghapus atau menggeser aturan `.tab:focus-visible` / `.tab:focus:not(:focus-visible)`.
3. `tests/Feature/GsUiTest.php` — tes pengunci: pastikan `public/js/app.js` memuat `document.addEventListener('pointerdown'` **atau** `'pointerdown'`, memuat `e.detail === 0`, dan tidak lagi memanggil `lastTrigger.focus()` tanpa syarat (assert ada `restoreFocus`); pastikan `public/css/app.css` memuat `table.matrix td a:focus:not(:focus-visible)`.

## Verifikasi wajib (laporkan)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: **107 passed / 636 assertions**), semuanya hijau.
- Daftar berkas yang diubah + ringkasan diff.

## Larangan
JANGAN membaca `.env`; jangan mengubah berkas data atau controller/route; jangan commit, push, deploy; jangan menambah dependensi; jangan menyentuh aturan `.tab:focus-visible` selain menambah baris baru.
