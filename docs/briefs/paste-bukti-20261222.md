# Brief — modal "Isian KPI" tab **Bukti**: bisa tempel (paste) langsung dari clipboard

Iwan: "tambahkan fitur dimana aku bisa juga melakukan copy paste langsung ke modal form Isian KPI tab bukti pada /years/2026/matriks".

Sekarang tab **Bukti** di modal sel (`resources/views/matrix/_cell_body.blade.php`, panel `#panel-bukti`) hanya punya `<input type="file" name="bukti[]" multiple>` + tombol **Unggah** (form `data-evidence-form` → `POST /kpi/{kpi}/bukti/{month}`, `EvidenceController::store`, mimes `jpg,jpeg,png,pdf,xls,xlsx`, maks 10 MB per file). Tidak ada cara menempelkan screenshot/langsung dari clipboard.

## Yang dikerjakan

1. **Tempel dari clipboard** (JavaScript di `public/js/app.js`, jangan file baru; ikuti pola yang sudah ada dan `initTabs()`):
   - Saat dialog modal terbuka dan tab **Bukti** aktif, `paste` (Ctrl+V / Cmd+V) menangkap `e.clipboardData`:
     - `items`/`files` berisi file (mis. screenshot `image/png` tanpa nama) → buat objek `File`; bila `file.name` kosong pakai nama `tempel-YYYYMMDD-HHmmss.png` (berdasarkan `file.type`, jam lokal; kalau bentrok dalam detik yang sama tambahkan `-2`, `-3`, …).
     - Gabungkan file hasil tempel ke `input[type=file][name="bukti[]"]` memakai `DataTransfer` (`input.files = dt.files`), sehingga file yang sudah dipilih sebelumnya tidak hilang.
     - Tampilkan daftar kecil **"Siap diunggah"** di bawah input: nama + ukuran, tiap baris punya tombol **Hapus** (ikon/teks) yang mengeluarkan file itu dari daftar & dari `input.files`.
     - Bila clipboard hanya berisi teks (tidak ada file/file image), **jangan** mencegah perilaku default dan tampilkan pesan `Tempel gambar atau screenshot bukti (Ctrl+V), bukan teks.` di area pesan (`role="status"`/`.muted`) — tidak boleh membuka dialog apa pun.
     - File dengan mime di luar daftar yang diizinkan (`jpg,jpeg,png,pdf,xls,xlsx`) atau >10 MB → tidak dimasukkan, tampilkan pesan penolakan yang menyebut alasan (jenis/ukuran).
   - Tambahkan teks bantuan di panel Bukti: `Pilih file, atau tempel (Ctrl+V) gambar/screenshot di sini.` dan sebuah area fokus (`tabindex="0"`) supaya panel bisa menerima paste walau user tidak mengklik input.
   - Fokus/edit di dalam field lain (mis. textarea remarks tab lain) **tidak boleh** ikut menangkap paste saat tab Bukti tidak aktif.
   - Setelah tombol **Unggah** ditekan, perilaku lama tetap: form multipart biasa submit (tidak perlu fetch/AJAX), halaman/isi modal dimuat ulang seperti sekarang.
2. **Server**: tidak perlu diubah bila jenis/nama file sudah lolos validasi `EvidenceController::store`. Kalau nama `tempel-*.png` perlu, tidak masalah (validasi memakai ekstensi/mime). Jangan mengubah controller, route, migrasi, atau data.
3. **Tes** (`tests/Feature/GsEvidenceTest.php` atau `GsUiTest.php`): kunci minimal (a) markup panel Bukti memuat teks bantuan tempel dan wadah daftar "Siap diunggah", (b) `public/js/app.js` memuat penanganan `paste` untuk `[data-evidence-form]`/`#panel-bukti`, (c) `js` yang sama menetapkan nama `tempel-` untuk file tanpa nama. (Tes PHPUnit tidak menjalankan browser; perilaku JS diverifikasi lewat Playwright di bawah.)

## Verifikasi wajib (laporkan angkanya)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: 89 passed / 581 assertions, semua hijau).
- Jalankan server lokal, lalu dengan Playwright (`~/.hermes/hermes-agent/venv/bin/python`, login `rachmanj` / `password`) di `/years/2026/matriks`:
  1. buka sel (modal) → klik tab **Bukti**;
  2. di dalam page, buat `File` PNG kecil (`new File([bytes], '', {type:'image/png'})`) dan kirim event `paste` sintetis dengan `clipboardData` (DataTransfer) ke `#panel-bukti`;
  3. laporkan: isi daftar "Siap diunggah" (nama & ukuran), jumlah `input[name="bukti[]"].files.length`, dan nama file yang dihasilkan (`tempel-….png`);
  4. klik **Unggah** → pastikan muncul bukti baru di daftar bukti (nama `tempel-….png`), lalu **hapus lagi bukti uji itu** dan pastikan daftar bersih serta data dev kembali seperti semula (sebutkan jumlah bukti sebelum/sesudah);
  5. uji juga paste yang berisi `text/plain` saja → tidak ada file masuk dan muncul pesan penolakan.
- Ukur juga `document.documentElement.scrollWidth - clientWidth` di 390×844 setelah daftar "Siap diunggah" berisi 2 file → harus **0**.

## Larangan
JANGAN membaca `.env`; jangan mengubah controller/route/migrasi/data; jangan mengubah halaman lain; jangan commit, push, deploy; jangan menambah dependensi atau library baru.
