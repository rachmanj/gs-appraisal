# Brief Fase 4 — GS Appraisal: cetak PDF, riwayat global, ekspor

Kerjakan **Fase 4** spec (`docs/spec-gs-appraisal.md` §6). Fase 1-3 selesai (51 tes lulus). **Jangan deploy/push**, jangan baca `.env`, jangan ubah data JSON.

## 1. Cetak PDF
- Route `GET /years/{year}/cetak` (semua user login) → PDF landscape A4: header (PERFORMANCE APPRAISAL, divisi ACCOUNTING & IT, tahun, Manager/Direktur), tabel 56 KPI per kategori: Kategori · Plan Activity · Satuan · Indikator · Target · F (realisasi tahunan) · Score (G, persen) — boleh tanpa 12 kolom bulan bila terlalu lebar (cukup F & G), asal jelas; blok RESULT (Dept/Div, Audit Rating, bobot, Final, Rating), tabel distribusi 5 band, blok 4 tanda tangan (nama, jabatan, tanggal bila ada).
- Pakai `barryvdh/laravel-dompdf` (`composer require barryvdh/laravel-dompdf`). Bila composer gagal, pakai printer CSS `@page` dan route HTML print — sebutkan di komentar papan/test.
- Tautan "Cetak PDF" di halaman Ringkasan.

## 2. Riwayat perubahan global
- `GET /riwayat` (semua user login): daftar `change_logs` terbaru (waktu, user, tahun, KPI/plan_activity, field, nilai lama → baru), filter `?year=&kpi_id=&user_id=&field=`, pagination 50/halaman, tautan ke ringkasan.

## 3. Ekspor
- `GET /years/{year}/ekspor` (semua user login) → файл .xlsx (PhpSpreadsheet via composer) berisi sheet `KPI` (Kategori, Plan Activity, Satuan, Indikator, Target, 12 kolom realisasi, F, G) + sheet `RESULT`. Bila library XLSX tidak bisa dipasang, fallback CSV UTF-8 BOM (`ekspor_2025.csv`) dan tulis alasannya di komentar.

## 4. Tes (PHPUnit)
- `tests/Feature/GsPrintTest.php`: `/years/2025/cetak` 200, `Content-Type: application/pdf`, ukuran > 20 KB, teks (pakai `pdftotext` via `symfony/process` atau ekstrak bila memungkinkan) memuat "RACHMAN YULIKISWANTO" & "0.9929" atau "99.29%" dan "OUTSTANDING" (bila ada label). Bila sulit, cukup assert `application/pdf` + ukuran + jumlah baris di HTML sumber.
- `tests/Feature/GsHistoryTest.php`: `/riwayat` 200; buat 1 change_log → muncul; filter `kpi_id` menyaring (hitung baris).
- `tests/Feature/GsExportTest.php`: `/years/2025/ekspor` 200 dengan header sesuai isi (xlsx/csv), memuat 56 baris data.
- `php -d memory_limit=768M artisan test` → semua hijau.

## Larangan
- Jangan ubah rumus/skoring/matriks. Jangan deploy/push. Jangan menulis path luar repo.
