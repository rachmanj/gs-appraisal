# Brief Fase 2 — GS Appraisal (repo ~/gs-appraisal)

Kerjakan **Fase 2** dari `docs/spec-gs-appraisal.md` (baca spesifikasi §4, §5 (validasi input), §6, §7). Fase 1 sudah selesai (commit `c86b57d`, 12 tes lulus). **Jangan push/deploy.** Jangan kerjakan Fase 3+ (skor, PDF).

## Yang harus dibuat

### 1. Route & controller (auth; staf dan admin boleh mengisi)
- `GET /years/{year}/matriks` — halaman matriks KPI × 12 bulan (semua KPI tahun itu, kolom kiri: Kategori, Plan Activity, Satuan, Indikator, Target; 12 kolom bulan menampilkan realisasi + jumlah bukti + tanda ada remarks). Kolom kiri sticky (CSS `position: sticky`). Tahun `archived` → read-only (tanpa form edit) kecuali sedang dibuka admin.
- `GET /kpi/{kpi}/bulan/{month}` (atau modal) — form edit satu sel: realisasi (input angka `type=number step=any` untuk satuan selain Month; untuk satuan Month pilih bulan 1–12 dropdown) + remarks; plus daftar bukti bulan itu (nama asli, ukuran, pengunggah, waktu; tombol hapus sesuai hak) + riwayat 10 terakhir KPI itu.
- `PUT /kpi/{kpi}/bulan/{month}` — simpan realisasi/realisasi_month/remarks.
- `POST /kpi/{kpi}/bulan/{month}/bukti` — unggah **beberapa** file sekaligus (`bukti[]`), mimes: jpg,jpeg,png,pdf,xls,xlsx, **maks 10240 KB per file**, simpan di `storage/app/evidence/{year}/{kpi_id}/{month}/`, nama asli disimpan (`original_name`), catat `uploaded_by` + waktu.
- `DELETE /bukti/{evidenceFile}` — soft delete (`deleted_at`, `deleted_by`); boleh: pengunggah file itu sendiri atau admin; selain itu **403**.

### 2. Validasi & pagar
- Realisasi wajib angka bila satuan = Day / % / Max / skor / Indeks (tolak teks, tanggal, `NA` → 422). Satuan Month: `realisasi_month` integer 1–12; `realisasi` null.
- Tahun `archived` → semua tulis (PUT nilai, POST bukti, DELETE bukti) ditolak **423 atau 403** (tulis di tes) sampai admin membuka arsip (`POST /years/{year}/archive/open`). Setelah dibuka, boleh diisi.
- Setiap perubahan nilai & remarks menulis baris `change_logs` (field `realisasi` / `realisasi_month` / `remarks`, old_value/new_value berupa string, user_id). Unggah & hapus bukti menulis baris `change_logs` field `evidence_added` / `evidence_deleted` (new_value/old_value = nama file).

### 3. Halaman
- Tambahkan navigasi: dari `/` dan `/years/{year}` ada tautan ke **Matriks** (semua peran) dan **Master KPI** (admin saja).
- Gaya sederhana (Blade + CSS inline/minimal, tanpa build Vite). Bahasa Indonesia untuk label; angka rata kanan; nama bulan Indonesia (Januari…Desember).

### 4. Tes (PHPUnit, pakai `Storage::fake`, `UploadedFile::fake`)
- `tests/Feature/GsMatrixTest.php`: staf bisa buka matriks (200) & menyimpan realisasi → 1 baris `change_logs` nilai lama/baru + user; satuan Day menolak teks "na" (422); satuan Month menyimpan `realisasi_month`.
- `tests/Feature/GsEvidenceTest.php`: unggah 2 file PDF → 2 baris `evidence_files` dengan `original_name` asli, `uploaded_by` terisi, file ada di disk; file >10 MB ditolak 422; tipe .exe ditolak; staf menghapus file milik orang lain → 403; pengunggah menghapus miliknya → soft delete (baris tetap ada, `deleted_at` terisi) + baris change_logs.
- `tests/Feature/GsArchiveGuardTest.php`: tahun archived → PUT nilai & POST bukti ditolak; setelah `archive/open` oleh admin, PUT berhasil.
- Jalankan `php -d memory_limit=768M artisan test` → semua lulus (Fase 1 tetap hijau).

## Larangan
- Jangan menyentuh mesin skor, blok RESULT, PDF, deploy, atau `docs/spec-gs-appraisal.md`.
- Jangan menulis path di luar repo di kode/tes.
- Akhir: `git status` hanya berisi perubahan yang wajar (tanpa file temp/dump).
