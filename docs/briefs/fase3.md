# Brief Fase 3 — GS Appraisal: mesin skor + blok RESULT/rating + tanda tangan

Kerjakan **Fase 3** dari `docs/spec-gs-appraisal.md` §5 (rumus) dan §6 (halaman Ringkasan). Fase 1-2 sudah selesai (26 tes lulus). **Jangan deploy/push.** Jangan kerjakan Fase 4 (PDF/ekspor) kecuali tautan ringkasan.

> **PENTING (jangan diulang):** JANGAN membaca/menyentuh berkas `.env` — opencode menolaknya dan seluruh pekerjaan berhenti (`permission requested: read (.env); auto-rejecting`). Sandi admin sudah ada di `database/seeders/AdminUserSeeder.php`; untuk tes pakai helper di `tests/Feature/GsAuthTest.php` (`makeAdmin`/`makeStaff`). Baca hanya berkas di `app/`, `database/`, `resources/`, `routes/`, `tests/`, `docs/`.

## 1. `app/Services/KpiScoreCalculator.php` — replikasi PERSIS rumus Excel
Semua persen sebagai desimal (112% = 1.12). Bulan 1..12; nama bulan Indonesia dari `App\Support\IndonesianMonth`.

**F — realisasi tahunan per KPI (`annualRealization(Kpi $kpi)`)**:
1. `satuan` = Month (case-insensitive) → bulan **pertama** (1..12) yang `realisasi_month` tidak null → kembalikan angka bulan itu (int); (di Excel ini nilai `F` berupa nama bulan lalu di-MATCH).
2. `indikator` A(-)/A(+) → AVERAGE semua `realisasi` angka yang terisi.
3. `indikator` S(-)/S(+) → SUM semua `realisasi` angka yang terisi.
4. Tidak ada angka → null.

**G — skor per KPI (`kpiScore(Kpi $kpi): ?float`)** — cabang berurutan, menang yang pertama cocok; clamp per cabang:
1. `satuan` = Day → `1.12 − F/10`, clamp **0.70–1.05**
2. `satuan` = Month → `1.12 − (bulanF − target_month)/10`, clamp **0.70–1.05**
3. `S(-)` dan target = 0 → `1.12 − F/5`, clamp **0.70–1.05**
4. `S(-)` dan target > 0 → `1.12 − (F−E)/(E×0.1)×4×0.1`, clamp **0.72–1.05**
5. `S(-)` dan `satuan` = RP dan F terisi → `1.05 − F/10^7×0.01`, clamp **0.72–1.05**
6. indikator berakhiran `+`: bila E ≤ 100 → `1.12 − (E−F)×(0.4/E bila E≤4 selain 0.1)`; bila E > 100 → `1.05 − (E−F)/E×10`; clamp **0.72–1.05**
7. indikator berakhiran `−` → `1.02 + (E−F)/10`, clamp **0.72–1.05**
8. `plan_activity` = BOTO / NPI / FF → `1.02 + (E−F)/E×0.4`, clamp **0.72–1.05**
9. selain itu → null.
(F null / `NA` → null.)

**RESULT tahunan (`yearResult(AppraisalYear $year): array`)**:
- `dept_score` = AVERAGE semua skor KPI **yang bukan kategori Audit Rating** (termasuk Cost Performance).
- `audit_score` = AVERAGE skor KPI kategori Audit Rating; null bila kosong.
- `final` = `bobot_dept×dept_score + bobot_audit×audit_score`; **null bila audit_score null** (persis Excel: IFERROR).
- `rating` dari `final`: ≥1.05 OUTSTANDING; ≥0.99 EXCEED; ≥0.88 MEET EXPECTATION; ≥0.75 NEED IMPROVEMENT; <0.75 FAILED; null bila final null.
- `distribution` = hitung jumlah semua skor KPI (termasuk Audit Rating) per band yang sama: outstanding/exceed/meet_expectation/need_improvement/failed.

## 2. Halaman Ringkasan
- `GET /years/{year}/ringkasan` (semua user login) — tabel per KPI: Kategori, Plan Activity, Satuan, Indikator, Target, Realisasi tahunan (F), Score (G) ditampilkan persen; blok RESULT (Dept/Div score, Audit Rating score, bobot 0.9/0.1, Final Scored, Rating) + tabel distribusi 5 band; **blok tanda tangan 4 kolom**: Dibuat Oleh (manager_name), Diperiksa (gm_operation_name), Diketahui (finance_director_name), Disetujui Oleh (operation_director_name) — nama, jabatan (Manager/GM Operation/Direktur Finance/Direktur Operasi), dan **tanggal ttd**.
- Tambah kolom tanggal ttd di `appraisal_years`: `manager_signed_date`, `gm_operation_signed_date`, `finance_director_signed_date`, `operation_director_signed_date` (date nullable) lewat migrasi baru. Form admin `POST /years/{year}/signatories` untuk mengisi 4 tanggal + nama (edit nama juga boleh) → catat `change_logs` field `signatory`. Tolak bila tahun archived (423).
- Tautan ke Ringkasan dari `/` dan `/years/{year}/matriks`.

## 3. Tes
- `tests/Feature/GsScoreCalculatorTest.php`:
  - Impor 2025 (`gs:import-2025 --fresh`) lalu hitung: jumlah skor terisi = **34**; `dept_score` ≈ **0.9929024064171124** (bandingkan dengan delta 1e-9); `audit_score` = null; `final` = null; `rating` = null; distribusi = **outstanding 21, exceed 8, meet_expectation 0, need_improvement 0, failed 5**.
  - KPI Month target Maret (baris 45 "Perpanjangan Licensi SAP B1", 51 "Aplikasi Adikara MOCA", 53 "Aplikasi Daily Production Report (DPR)") skornya **1.05**.
  - Kasus cabang sintetis: `S(-)` target>0; `S(-)` target 0; `S(-)`+satuan RP; `+` dengan E>100; `+` dengan E≤4 (0.4/E) dan E≤100 (0.1); indikator `−`; plan_activity NPI (102%+(E−F)/E×0.4); clamp bawah 0.70 / 0.72.
  - F: AVERAGE untuk A(-)/A(+), SUM untuk S(-)/S(+), bulan pertama untuk Month.
- `tests/Feature/GsSummaryPageTest.php`: `/years/2025/ringkasan` 200, memuat angka **0.9929** (format 2–4 desimal), tabel distribusi memuat 21, 8, dan 5; staf boleh membuka ringkasan (200); admin bisa menyimpan 4 tanggal ttd (`POST`), tercatat di `change_logs`, dan form ttd ditolak (423) untuk tahun arsip.
- Jalankan `php -d memory_limit=768M artisan test` → semua hijau.

## Larangan
- Jangan ubah rumus menjadi versi "lebih masuk akal" — harus sama dengan cabang di atas.
- Jangan kerjakan PDF/ekspor/deploy. Jangan menulis path luar repo.
