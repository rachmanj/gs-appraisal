# Brief — unggah bukti gagal tanpa pesan: batas PHP 2 MB + panel galat hilang

Laporan Iwan: Nabila gagal mengunggah bukti untuk KPI "Melakukan Perawatan Perangkat keras all project" (Project Support, KPI id 262 di produksi), kolom **Juli**.

## Temuan Lead (terukur di produksi)
- Log akses container `gs-app`: `POST /kpi/262/bulan/7/bukti` dijawab **422** berulang 01:54:44–01:56:02 UTC (09:54 WITA), ~1.313 byte; `storage/logs/laravel.log` **kosong** → bukan error server, murni validasi.
- Unggahan lain Nabila pada jam yang sama **sukses** (bukti #141–#150, 01:35–01:53 UTC: 8 KPI lain, PDF & PNG), semua ukurannya ≤ 1,7 MB.
- **Akar masalah 1 — batas PHP jauh di bawah yang dijanjikan UI.** `docker exec gs-app php -i`: `upload_max_filesize = 2M`, `post_max_size = 8M`, `max_file_uploads = 20`, `memory_limit = 128M`. UI menulis "maks 10 MB per file" (`resources/views/matrix/_cell_body.blade.php` baris 85) dan validasi Laravel `max:10240`. Berkas > 2 MB (atau total > 8 MB) ditolak PHP → Laravel menjawab 422 `"The bukti.0 failed to upload."` (diukur 98 byte) — jadi **semua berkas > 2 MB pasti gagal walau aturan aplikasi bilang 10 MB**.
- **Akar masalah 2 — pesan galat TIDAK PERNAH TAMPIL di modal.** `resources/views/layouts/app.blade.php` baris 93–95 menaruh `<div class="modal-errors" id="cell-modal-errors"></div>` **di dalam** `<div class="modal-body" id="cell-modal-body">`, sedangkan `public/js/app.js` `fetchModal()` melakukan `body.innerHTML = html` sehingga elemen itu terhapus dan variabel `errorsEl` (baris 7) menunjuk node yatim. Diukur di dev: setelah modal terbuka, `document.getElementById('cell-modal-errors')` = **null** → `renderErrors()` menulis ke elemen yang tidak ada di DOM. Akibatnya pengguna melihat **tidak ada pesan apa pun** (sebab "ga berhasil upload/simpan" tanpa keterangan). Cacat ini juga mematikan pesan galat simpan sel/remarks dan unggah bukti.
- **Akar masalah 3 — pesan berbahasa Inggris** dan tidak menyebut nama berkas.

## Yang diminta

### 1. `deploy/Dockerfile` — naikkan batas unggah (sesudai janji UI)
Sesudah blok `RUN apt-get …` (sebelum `ENV APACHE_DOCUMENT_ROOT`), tambah:
```dockerfile
RUN printf 'upload_max_filesize = 12M\npost_max_size = 64M\nmax_file_uploads = 20\nmemory_limit = 256M\n' > /usr/local/etc/php/conf.d/zz-uploads.ini
```

### 2. `resources/views/layouts/app.blade.php` — pindahkan panel galat keluar dari modal body
`<div class="modal-errors" id="cell-modal-errors"></div>` dipindah supaya berada **di dalam `<dialog>` tetapi di luar `<div class="modal-body" id="cell-modal-body">`** (mis. tepat sesudah `</div>` penutup `.modal-header`). Jangan ubah elemen lain di dialog.

### 3. `public/js/app.js` — jangan pakai node basi; tangani 413
- Ganti `var errorsEl = document.getElementById('cell-modal-errors');` menjadi fungsi `function errorsEl() { return document.getElementById('cell-modal-errors'); }`.
- Perbarui `clearErrors()` dan `renderErrors(errors)` agar memanggil `errorsEl()` setiap kali (bila null → keluar tanpa error), sehingga panel tetap hidup walau isi modal diganti.
- Di `submitEvidenceForm`, `submitEvidenceDelete`, `submitCellForm`: tambah cabang `else if (res.status === 413) { renderErrors({ _: ['Berkas terlalu besar untuk server. Perkecil berkas lalu coba lagi.'] }); }` sebelum cabang `else` terakhir. Jangan mengubah cabang 419/422 yang sudah ada.
- Jangan menyentuh logika tab (`MATRIX_TAB_KEY`), focus ring (`restoreFocus`), `initEvidencePaste`, atau `parseResponse`.

### 4. `app/Http/Controllers/EvidenceController.php` — pesan validasi berbahasa Indonesia
Di `store()`, pakai pesan kustom + nama atribut:
```php
$request->validate([
    'bukti' => ['required', 'array'],
    'bukti.*' => ['file', 'mimes:jpg,jpeg,png,pdf,xls,xlsx', 'max:10240'],
], [
    'bukti.required' => 'Pilih minimal satu berkas bukti.',
    'bukti.array' => 'Format unggahan tidak dikenali. Dipilih ulang berkasnya.',
    'bukti.*.file' => 'Berkas gagal diunggah. Coba pilih ulang berkasnya.',
    'bukti.*.mimes' => 'Jenis berkas tidak didukung. Gunakan jpg, jpeg, png, pdf, xls, atau xlsx.',
    'bukti.*.max' => 'Ukuran berkas melebihi 10 MB.',
    'bukti.*.uploaded' => 'Berkas gagal diunggah — kemungkinan ukurannya melebihi batas server (10 MB).',
], ['bukti.*' => 'berkas']);
```
Jangan mengubah aturan validasi (mimes, max) selain menambah pesan & nama atribut. Jangan menyentuh `destroy()`/`show()`.

### 5. Tes pengunci
- `tests/Feature/GsEvidenceTest.php`:
  1. unggah `.docx` → 422 dan pesan memuat `Jenis berkas tidak didukung`;
  2. unggah berkas 11 MB (`UploadedFile::fake()->create('besar.pdf', 11000, 'application/pdf')`) → 422 dan pesan memuat `melebihi 10 MB`;
  3. unggah tanpa berkas (`bukti` kosong) → 422 dengan `Pilih minimal satu berkas bukti.`
- `tests/Feature/GsUiTest.php`: `resources/views/layouts/app.blade.php` memuat `id="cell-modal-errors"` **sebelum** `id="cell-modal-body"`; `public/js/app.js` memuat `function errorsEl()` dan `res.status === 413`; `deploy/Dockerfile` memuat `upload_max_filesize = 12M`.

## Verifikasi wajib (laporkan)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: **125 passed / 698 assertions**), semua hijau.

## Larangan
JANGAN membaca `.env`; jangan mengubah aturan mimes/max, model, migrasi, data JSON, atau halaman lain; jangan commit, push, deploy; jangan menambah dependensi.
