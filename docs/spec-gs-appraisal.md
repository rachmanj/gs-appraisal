# Spec — Aplikasi GS Performance Appraisal (Divisi)

**Status:** **Fase 1-5 SELESAI. LIVE 21 Des 2026** di vps-iwan2 sebagai `gs-app` (127.0.0.1:3011) + `gs-mysql`, publik **https://gs.koperasimaju.online** (tunnel `kop-maju`, ingress v3, CNAME `gs` dibuat). Verifikasi produksi: `/login` 200, login admin → 200, matriks/ringkasan 2025 & 2026 200, `dept_score` 0.9929, distribusi 21/8/5, cetak PDF 890.979 B, ekspor xlsx 11.140 B, `/riwayat` 200, tes **57 passed / 239 assertions** (Fase 5b: `POST /login` throttle 5/menit). **UI improvement 21 Des 2026** (commit `2ab005c`, `2ce7327`, `bcea662`): DESIGN.md repo + token terang/gelap, topbar fixed dengan menu (Beranda/Matriks/Ringkasan/Riwayat/Master + toggle tema), modal isian sel di matriks, menu HP; **65 tes / 280 assertion**; **LIVE di produksi 21 Des 2026** (deploy `--go`, data 2025/2026 tidak berubah: kpi=112, nilai_bulan=672, users=1; diverifikasi lewat Playwright: topbar fixed 56px, modal 640×765, login tetap gelap, `/css/app.css` 200). **Parameter GS 2026 (21 Des 2026):** workbook `GS Divisi Acc IT 2026 update` diekstrak ke `docs/data/kpi_2026.json` (61 KPI, 5 kategori: Dept/Div Performance 26 · Project Support 24 · Compliance & Regulatory 7 · Audit Rating 1 · Cost Performance 3) dan dimuat lewat perintah baru `php artisan gs:import-year 2026 --force` (pagar: menolak bila tahun masih punya sel terisi/kecuali `--force`; tak menyentuh 2025). **69 tes / 307 assertion**. Diterapkan di DB dev lalu **LIVE di produksi 21 Des 2026** (deploy `--go` + `docker exec gs-app php artisan gs:import-year 2026 --force`: 2026 = 61 KPI/5 kategori/732 sel, 2025 tetap 56/672; dicek di prod: matriks 2026 memuat "Implementasi ERP Adikara", ringkasan 2025 tetap 0.9929, PDF 891.015 B, ekspor xlsx 11.139 B). **Parameter & rumus GS 2026 (22 Des 2026):** workbook `GS Divisi Acc IT 2026_Updt 22122026_New_noattach.xlsb` (rumus F/G & blok RESULT lengkap) diekstrak ke `docs/data/kpi_2026.json` + `database/data/kpi_2026.json` (**62 KPI**, 5 kategori: Dept/Div Performance 26 · Project Support 25 · Compliance & Regulatory 7 · Audit Rating 1 · Cost Performance 3; **744 nilai bulan** = 219 realisasi numerik + 15 realisasi_month + 278 evidence + 10 remarks) dengan `realisasi_2026` dikosongkan (F dihitung aplikasi, bukan override) dan fixture `database/data/kpi_2026_referensi.json` (nilai bulan + F/G hasil Excel). Anomali workbook: tabel daftar bulan pindah ke `B102:B113` sementara rumus G masih menunjuk `$B$109:$B$120` yang basi, sehingga baris 21 (Laporan audited tahunan Accounting, target Maret) ber-`#N/A` (`0x2a`) di kolom Score dan blok RESULT kosong; aplikasi menghitung benar skor baris 21 = 0,70 (FAILED). Golden test 2026: `dept_score` 1.0166856060606053, `audit_score`/`final`/`rating` null, distribusi 34 OUTSTANDING · 8 EXCEED · 3 MEET EXPECTATION · 1 NEED IMPROVEMENT · 2 FAILED (61 dari 62 baris cocok dengan kolom Score workbook; satu-satunya beda = baris 21). **CLK-303 — role `manager` + anggota tim (24 Des 2026):** peran `manager` (di samping admin) menambah/menonaktifkan anggota tim divisi sendiri di `/tim`; daftar karyawan dari **ARKA HERO** lewat `App\Services\HeroApiClient` (`HERO_BASE_URL`/`HERO_API_KEY`, cache 6 jam; gagal → pesan tanpa cache kegagalan); `users.nik` unik + `users.is_active` + `users.last_login_at`; `divisions.hero_departments` (JSON, `ACC_IT` = Accounting + Information Technology); akun baru `username`=NIK, sandi awal=NIK, akun nonaktif ditolak login, `last_login_at` dicatat saat login. **CLK-304 — divisi Finance + halaman Divisi admin (24 Des 2026):** divisi **Finance** (`FIN` / `FINANCE`, department HERO `Finance`) berdiri sendiri di luar Accounting + IT (migrasi `2026_12_24_000006_add_finance_division`); halaman admin `/divisi` (CRUD divisi: `code` dinormalisasi `strtoupper(trim())` + `alpha_dash`, `name`, department HERO berupa teks comma-separated yang dinormalisasi jadi JSON array (trim, buang kosong, dedup urutan case-sensitive); tambah tahun per divisi (`status=open`, bobot 0.9/0.1, tanpa KPI); salin master antar-tahun divisi itu via `gs:copy-year --division=`); nav "Divisi" hanya untuk admin; `?division=` tetap memilih tahun per divisi. **CLK-302 Pass B — alur persetujuan perubahan master (24 Des 2026):** `master_change_requests` dipakai untuk alur `kpi_update` — submitter (divisi sendiri, admin boleh) mengajukan lewat `/years/{year}/kpi/{kpi}/ajukan` (payload `before`/`after`), master tidak berubah sampai director (hanya divisinya) atau admin menyetujui di `/persetujuan` (approve idempoten, satu transaksi + `change_logs` `field='master'`); tolak wajib `review_note`; `years.show` kini publik-auth (guard `isAdmin() || isSubmitter()`); nav "Master" juga untuk submitter, nav "Persetujuan" (badge pending) untuk director/admin; staff/manager/director tidak bisa mengajukan, tahun arsip tidak bisa diajukan; tipe `kpi_create`/`kpi_delete`/`category_*` belum dikerjakan. **CLK-305 Pass A — pagar keras operasi destruktif (24 Des 2026, commit CLK-305 Pass A):** salin master ke tahun yang sudah ada (`POST /divisi/{division}/tahun/{year}/salin`) digerbangi 3 lapis: role admin + konfirmasi ketik `SALIN {tahun}` (case-sensitive) + sandi ulang (`current_password`) + checkbox `ack` + token UUID sekali pakai (cache 10 menit, `Cache::put`/`Cache::pull`, terikat user+divisi+tahun) + `reason`; bila ada director aktif di divisi → buat `master_change_requests` `type=year_copy` `status=pending` (redirect "menunggu persetujuan direktur", tahun utuh) lalu director/admin lain menyetujui di `/persetujuan` (snapshot dulu, salin, `applied_at`+`reviewed_by/at`, `change_logs.field=year_copy`); tanpa director → admin langsung jalan (snapshot wajib, log `tanpa_direktur:true`); pengaju tak boleh menyetujui sendiri (403). Tabel `year_snapshots` (payload LONGTEXT + row_counts JSON, `source_year_id` tanpa FK) + `YearSnapshotService` (capture semua baris tahun tujuan incl. evidence soft-deleted, restore idempoten) + `gs:restore-year {snapshot} --yes`; `YearCopyService` (hapus+salin master identik + snapshot + log). CLI `gs:copy-year`/`gs:import-year`/`gs:import-2025` dapat `--confirm=`/`--dry-run` (cetak dampak "MENGHAPUS"). **186 tes / 1169 assertion** (golden 2025 `dept_score` 0.9929024064 + distribusi 21/8/0/0/5, 2026 62 KPI/744 nilai `dept_score` 1.0166856060606053 tetap hijau). **CLK-305 Pass B (UI pagar destruktif):** halaman `/divisi` blok **"Zona berbahaya"** (salin-master jadi tautan GET ke konfirmasi, tombol hapus divisi + **riwayat snapshot** 10 terakhir per divisi dengan tombol Pulihkan); **gate hapus divisi** ketik `HAPUS {CODE}` case-sensitive + sandi ulang (`current_password`) + token sekali pakai 10 menit (admin saja; divisi ber-tahun tetap ditolak); **restore via halaman `/divisi`** ketik `PULIHKAN {tahun}` case-sensitive + sandi ulang + token sekali pakai (snapshot milik divisi itu saja); polish `/persetujuan` `year_copy` (ringkasan `payload.counts` + `snapshot_id`). **194 tes / 1272 assertion** (golden tetap hijau). **Belum di-deploy.**

---

## 1. Goal

Mengganti workbook Excel `GS Divisi Acc  IT 2025 - no attch.xlsb` (form *Performance Appraisal* divisi ACCOUNTING & IT, tahun 2025) menjadi aplikasi web: master KPI per tahun, isian realisasi bulanan + bukti + remarks, skor otomatis persis rumus Excel, blok RESULT/rating, blok tanda tangan, cetak PDF — dengan riwayat perubahan.

Sumber data 2025 sudah diekstrak ke `~/.hermes/cache/scratch/gs2025/kpi_rows.json` (56 KPI, 12 bulan × realisasi/evidence/remarks) — dipakai untuk impor Fase 1.

## 2. Scope

**In scope**
- **Satu divisi** untuk sekarang: `ACCOUNTING & IT` (tabel `divisions` tetap ada; isinya satu baris — biar tidak perlu migrasi kalau nanti divisi lain menyusul).
- **Multi tahun**: **2025 diimpor** (arsip, read-only, bisa dibuka admin dengan catatan), **2026 tahun berjalan** mulai dari salinan master 2025.
- Master KPI: kategori, uraian (Plan Activity), satuan, indikator, target, urutan — bisa diedit; **salin dari tahun lalu**; **impor 2025** dari hasil ekstraksi xlsb.
- Isian tiap KPI: 12 bulan × (realisasi, **bukti file** (manual), remarks).
- Skor otomatis **persis rumus Excel** (lihat §5), blok RESULT dengan bobot 0,9 : 0,1, rating 5 band, hitungan distribusi.
- Blok tanda tangan: 4 kolom (Dibuat Oleh / Diperiksa / Diketahui / Disetujui Oleh) berisi **nama + jabatan + tanggal** (teks, tanpa login approver).
- Akun: **admin** + **beberapa akun staf**; akun dibuat admin; login biasa (tanpa SSO).
- **Tanpa kunci bulan** — bebas edit sepanjang tahun.
- **Riwayat perubahan** setiap sel nilai/bukti/remarks (siapa, kapan, nilai lama → baru).
- Bukti: **beberapa file per KPI per bulan**, gambar/PDF/Excel, **≤10 MB per file**, nama asli disimpan, tercatat pengunggah & waktu. Bukti **tidak wajib** (hanya pengingat). Pengunggah boleh menghapus file miliknya; admin boleh menghapus semua; file terhapus = arsip (soft delete).
- Cetak **PDF** meniru form (header divisi/tahun, tabel 56 KPI × bulan, blok RESULT + tanda tangan).

**Out of scope**
- Alur approval bertingkat / tanda tangan elektronik (K4b).
- Skor bulanan, grafik tren (K11a) — hanya skor tahunan seperti Excel.
- Multi-divisi di UI (schema siap, UI satu divisi).
- Integrasi SAP/HRIS/SSO.

## 3. Tech decisions

- **Laravel** (PHP 8.2/8.3, MySQL/MariaDB) — pola app internal lain (Blade + AdminLTE, tabel server-side); deploy baru di **saphire-six (.17)** container `gs-app`, port 3011, domain `gs.arka-apps.com` (domain/port dikonfirmasi saat fase deploy).
- Import 2025 memakai JSON hasil ekstraksi xlsb (bukan parser xlsb di PHP) → artinya: skrip sekali jalan `import_2025.json`.
- Storage bukti: `storage/app/evidence/{tahun}/{kpi_id}/{bulan}/` + metadata DB.
- Mesin skor di `App\Services\KpiScoreCalculator` (fungsi murni, ada tes unit).

## 4. DB changes

- `divisions` — id, code, name (**ACC_IT / ACCOUNTING & IT**).
- `appraisal_years` — id, division_id, year (2025, 2026), status `open|archived`, manager_name, finance_director_name, operation_director_name, gm_operation_name, bobot_dept (0.9), bobot_audit (0.1), archived_at, archived_by.
- `kpi_categories` — id, year_id, name, sort (5 kategori 2025: Dept / Div Performance, Project Support, Compliance & Regulatory, Audit Rating, Cost Performance).
- `kpis` — id, year_id, category_id, sort, plan_activity, satuan (Day|Month|%|Event|Max|skor|Indeks|RP), indikator (`A(-)`|`A(+)`|`S(-)`|`S(+)`), target_number, target_month (1–12, untuk satuan Month), is_active.
- `kpi_month_values` — id, kpi_id, month 1–12, realisasi decimal nullable, realisasi_month (1–12, untuk Month), remarks, legacy_evidence_text (rujukan sel Excel 2025), updated_by, updated_at — unique (kpi_id, month).
- `evidence_files` — id, kpi_id, month, original_name, stored_path, mime, size, uploaded_by, uploaded_at, deleted_at, deleted_by.
- `change_logs` — id, year_id, kpi_id, month nullable, field (realisasi|evidence|remarks|master|year), old_value, new_value, user_id, created_at. Termasuk **buka/tutup arsip** dan hapus bukti.
- `users` — default Laravel + `role` (`admin`|`staff`).

## 5. Rumus skor (replikasi persis + perbaikan daftar bulan)

Diverifikasi dari 117 sel berformula di workbook. Semua persen ditulis desimal (112% = 1.12).

**F — realisasi 2025 per KPI**
1. Satuan **Month**: bulan **pertama** (Jan→Des) yang realisasinya terisi (bukan terakhir); nilainya berupa bulan 1–12.
2. Indikator `A(-)`/`A(+)`: **AVERAGE** 12 bulan (abaikan sel kosong/non-angka).
3. Indikator `S(-)`/`S(+)`: **SUM** 12 bulan.
4. Tidak ada angka sama sekali → F kosong.

**G — skor per KPI** (cabang dibaca berurutan, menang yang pertama cocok; clamp per cabang):
1. `satuan = Day` → `1.12 − F/10`, clamp **0.70–1.05**
2. `satuan = Month` → `1.12 − (bulanF − bulanTarget)/10`, clamp **0.70–1.05**
3. `S(-)` & target = 0 → `1.12 − F/5`, clamp **0.70–1.05**
4. `S(-)` & target > 0 → `1.12 − (F−E)/(E×0.1)×4×0.1`, clamp **0.72–1.05**
5. `S(-)` & satuan RP & F terisi → `1.05 − F/10^7×0.01`, clamp **0.72–1.05**
6. indikator berakhiran `+`: bila E ≤ 100 → `1.12 − (E−F)×(0.4/E bila E≤4 selain 0.1)`; bila E > 100 → `1.05 − (E−F)/E×10`; clamp **0.72–1.05**
7. indikator berakhiran `−` → `1.02 + (E−F)/10`, clamp **0.72–1.05**
8. `plan_activity` = BOTO / NPI / FF → `1.02 + (E−F)/E×0.4`, clamp **0.72–1.05**
9. selain itu → skor kosong.

**Perbaikan yang disepakati (K5a):** daftar bulan Excel (`BE9:BE17`) hanya 9 bulan (Maret, Mei, Agustus hilang) → 3 baris ber-#N/A. Di aplikasi semua **12 bulan** lengkap. Hasil untuk 2025: baris 45 (Perpanjangan Lisensi SAP B1), 51 (Aplikasi Adikara MOCA), 53 (Aplikasi Daily Production Report / DPR) jadi **1.05**; hitungan rating **21 OUTSTANDING · 8 EXCEED · 0 MEET EXPECTATION · 0 NEED IMPROVEMENT · 5 FAILED** (dari 34 KPI yang skornya terisi).

**Override F (ditemukan saat Fase 3):** kolom realisasi tahunan F bisa berisi angka manual yang berbeda dari hitungan bulanan — di workbook 2025 ada dua kasus: baris 26 "Harus dilaporkan pada bulan berikutnya…" (bulanan Jan–Sep 0, tetapi F = 100 manual → skor 1,02) dan baris 64 "NPI" (tanpa nilai bulanan, F = 1 manual → skor 1,018). Karena itu aplikasi menyimpan `kpis.annual_realisasi` sebagai **override**: bila terisi, F memakai nilai itu; bila kosong, F dihitung dari 12 bulan (Month = bulan pertama, A = AVERAGE, S = SUM). Impor 2025 mengisi override dari kolom F Excel; tahun baru (`gs:copy-year`) membawa override NULL.

**Blok RESULT**
- `dept_score` = **AVERAGE** semua G KPI **kecuali kategori Audit Rating** (termasuk Cost Performance: BOTO/NPI/FF).
- `audit_score` = AVERAGE G kategori Audit Rating.
- `final = 0.9 × dept_score + 0.1 × audit_score`.
- Rating: ≥1.05 OUTSTANDING · ≥0.99 EXCEED · ≥0.88 MEET EXPECTATION · ≥0.75 NEED IMPROVEMENT · <0.75 FAILED.
- Bila `audit_score` kosong (seperti 2025 saat ini) → final score **kosong** (persis Excel: IFERROR).
- Hitungan distribusi = hitung jumlah G yang masuk tiap band (COUNTIF), ikut mengecualikan sel kosong.

**Validasi input (perbaikan data, bukan rumus baru):** satuan Day/%/Max/skor/Indeks → angka saja; Month → pilih bulan dari dropdown. Ini mencegah kejadian 2 baris BPJS yang terisi tanggal Excel (skornya jatuh ke 0.70).

## 6. UI/UX

- **Login** (email + kata sandi).
- **Beranda tahun**: kartu tahun (2025 arsip, 2026 berjalan), progres isian, nilai akhir bila ada.
- **Matriks KPI** (halaman utama): tabel KPI × 12 bulan mirip Excel; kolom kiri sticky (Kategori, Plan Activity, Satuan, Indikator, Target); sel menampilkan realisasi + ikon bukti; klik sel → panel/modal edit (realisasi, unggah bukti, remarks); badge "pengingat" bila bulan sudah lewat tapi bukti kosong (tidak memblokir).
- **Detail KPI**: 12 bulan lengkap + daftar bukti per bulan (nama asli, ukuran, pengunggah, waktu; hapus sesuai hak) + riwayat perubahan KPI itu.
- **Ringkasan/RESULT**: skor per KPI, dept avg, audit, final, rating, distribusi, 4 blok tanda tangan (nama + jabatan + tanggal, editable admin).
- **Master KPI** (admin): tambah/edit/urutkan/nonaktifkan KPI, kategori, target, salin dari tahun lalu.
- **Arsip 2025**: read-only; tombol "buka arsip" (admin, tercatat di riwayat), "tutup kembali".
- **Riwayat perubahan** global dengan filter tahun/KPI/pengguna.
- **Cetak PDF** (landscape) & ekspor XLSX sederhana.

## 7. Routes (usulan)

`/login` · `/` (beranda tahun) · `/tahun/{year}/matriks` · `/tahun/{year}/kpi/{kpi}` · `/tahun/{year}/ringkasan` · `/tahun/{year}/master` (admin) · `/tahun/{year}/arsip/buka|tutup` (admin) · `/kpi/{kpi}/bulan/{month}` (PUT) · `/kpi/{kpi}/bulan/{month}/bukti` (POST, DELETE `/bukti/{file}`) · `/tahun/{year}/cetak` · `/riwayat` · `/akun` (admin).

## 8. Risks

- **Rumus Excel berantakan**: `NA` sebagai teks, bulan sebagai nama teks, tanggal Excel di kolom angka, satuan campur kapital, cabang tak terpakai (`RP`, `Max`, `skor`). Mitigasi: seluruh cabang direplikasi + tes unit berisi nilai-nilai nyata 2025 sebagai golden test.
- **Skor 2025 berubah** untuk 3 KPI setelah perbaikan daftar bulan (dari #N/A ke 1.05) — disepakati K5a; dicatat di spec ini dan di halaman Ringkasan sebagai catatan.
- **Bukti 2025 tidak ada filenya** — Excel hanya mereferensi workbook lain (`Evidence Jan '!B180`). Teks rujukan disimpan di `legacy_evidence_text` dan ditampilkan sebagai "rujukan Excel", bukan file.
- **Impor**: hitungan wajib cocok (56 KPI · 5 kategori · 271 sel realisasi terisi · 210 rujukan evidence · 4 remarks) sebelum tahun 2025 dikunci arsip.
- **Tanpa kunci bulan** → perubahan bisa saling menimpa; mitigasi: riwayat perubahan + `updated_by` di tiap sel.

## 9. Fase

**Fase 1 — Kerangka, akun, master KPI, impor 2025.** Repo Laravel baru, login, role admin/staf, tabel-tabel §4, halaman master KPI, impor JSON 2025 (56 KPI/5 kategori), tahun 2026 salinan master, arsip 2025 read-only.
*Terima bila:* jumlah KPI/kategori/nilai hasil impor = angka di §8; `/` 200 setelah login; 2025 tidak bisa diedit staf; tes unit model + import hijau.

**Fase 2 — Isian bulanan + bukti + riwayat.** Matriks, modal edit, upload multi-file ≤10 MB (jenis divalidasi), hapus (soft delete), `change_logs` merekam semua perubahan, validasi angka vs bulan.
*Terima bila:* satu edit realisasi menghasilkan baris `change_logs` dengan nilai lama/baru + user; unggah 2 file PDF tersimpan dengan nama asli & tercatat; file >10 MB ditolak 422; staf tidak bisa menghapus file milik orang lain; 2025 arsip → edit ditolak sampai admin buka.

**Fase 3 — Mesin skor + RESULT + tanda tangan.** `KpiScoreCalculator` lengkap, halaman Ringkasan, rating band, distribusi, blok tanda tangan.
*Terima bila:* golden test 2025 → 34 skor sama dengan JSON Excel (selisih ≤1e-9), 3 KPI Month = 1.05, hitungan **21/8/0/0/5**, `final` kosong saat audit kosong; tes cabang `S(-)` target>0, `RP`, `Max`, `+` E>100.

**Fase 4 — Cetak PDF, riwayat global, ekspor.** PDF layout form, halaman riwayat + filter, ekspor XLSX.
*Terima bila:* PDF 2025 memuat 56 KPI + blok RESULT + 4 tanda tangan; jumlah halaman & isi terukur; riwayat menampilkan ≥1 edit Fase 2.

**Fase 5 — Deploy (izin terpisah).** Container `gs-app` saphire-six, dump DB, domain, verifikasi HTTP + login + halaman.

## 10. Kriteria diterima (ringkas, angka)

- Impor 2025: **56** KPI, **5** kategori (27/18/7/1/3), **271** sel realisasi terisi, **210** rujukan evidence, **4** remarks.
- Skor 2025: **34** skor terisi = nilai Excel; 3 KPI Month (baris 45, 51, 53) = **1.05**; distribusi **21/8/0/0/5**; `final` kosong (audit rating belum diisi).
- Riwayat perubahan tercatat untuk setiap field; bukti 2025 tampil sebagai rujukan teks, 2026 sebagai file.
- 2025 read-only sampai admin buka arsip (dan tercatat).

## 11. Keputusan grill-me (mengikat)

| Kode | Pertanyaan | Jawaban Iwan | Arti |
|---|---|---|---|
| K1 | Cakupan pengguna | **1b** | Cukup **divisi Accounting & IT** dulu |
| K2 | Master KPI | **2a** | Master KPI per divisi+tahun di DB, bisa diedit, **salin tahun lalu + impor xlsb 2025** |
| K3 | Bukti (evidence) | **3a** | **Unggah file** per KPI per bulan + catatan |
| K4 | Tanda tangan | **4b** | Cukup **nama + tanggal** di blok tanda tangan, tanpa login approver |
| K5 | Rumus skor | **5a** (dikoreksi dari 5b) | **Replikasi persis** rumus Excel + perbaiki daftar 12 bulan |
| K6 | Tahun & arsip | **6a** | Multi tahun; 2025 diimpor read-only, 2026 berjalan |
| K7 | Skor selama rumus baru | **DIBATALKAN** | Premis K5b gugur setelah K5 dikoreksi ke a |
| K8 | Aturan unggah bukti | **8a** | Beberapa file per KPI per bulan, ≤10 MB/file, nama asli, pengunggah & waktu |
| K9 | Bukti wajib? | **9a** | Tidak wajib, hanya pengingat |
| K10 | Akun & kunci periode | **10b** | Beberapa akun staf + admin, **tanpa kunci bulan** |
| K11 | Tampilan skor | **11a** | Hanya skor tahunan + blok RESULT/rating (persis Excel) |
| K12 | Jejak perubahan | **12a** | Setiap perubahan tercatat (siapa, kapan, lama → baru) |
| K13 | Pembagian hak | **13a** | Admin (master/tahun/akun/impor) + staf (isi semua KPI); akun dibuat admin |
| K14 | Tahun arsip 2025 | **14a** | Read-only untuk semua, + tombol buka arsip khusus admin yang tercatat |
| K15 | Hapus bukti | **15a** | Pengunggah boleh hapus miliknya, admin semua, file → arsip (soft delete) |
| K16 | Anggota tim (manager) | **16a** | Role `manager` menambah/menonaktifkan anggota tim divisi sendiri di `/tim`; daftar karyawan dari **ARKA HERO** via `HeroApiClient` (`HERO_BASE_URL`/`HERO_API_KEY`, cache 6 jam); `users.nik` unik, `is_active`, `last_login_at`; `divisions.hero_departments` (JSON, `ACC_IT` = Accounting + Information Technology); akun baru `username`=NIK, sandi awal=NIK, nonaktif ditolak login |
| K17 | Divisi Finance & halaman Divisi | **17a** | Divisi **Finance** (`FIN` / `FINANCE`, department HERO `Finance`) berdiri sendiri di luar Accounting + IT; halaman admin `/divisi` untuk CRUD divisi (code/name/department HERO) + kelola tahun per divisi (tambah tahun, salin master antar-tahun lewat `gs:copy-year --division=`); `divisions.hero_departments` diisi teks comma-separated yang dinormalisasi jadi JSON array (trim, buang kosong, dedup pertahankan urutan, case-sensitive; kosong → `[]`) |
| K18 | Persetujuan perubahan master | **18a** | Alur `kpi_update` saja: **submitter** (divisi sendiri, admin juga boleh) mengajukan perubahan master KPI lewat `/years/{year}/kpi/{kpi}/ajukan` (field `plan_activity`, `satuan`, `indikator`, `target`, `sort` + `reason`); **master tidak berubah** sampai **director** (hanya divisinya) atau **admin** (semua divisi) menyetujui di `/persetujuan`; penolakan **wajib alasan** (`review_note`); approve **idempoten** (permintaan sudah diproses → tidak diterapkan ulang), satu transaksi + `change_logs` `field='master'`; admin tetap bisa ubah master langsung; staff/manager/director **tidak** bisa mengajukan; tahun **arsip** tidak bisa diajukan |
| K19 | Operasi destruktif | **19a** | Salin master ke tahun yang **sudah ada** (dan hapus/impor yang menimpa data) digerbangi: **konfirmasi ketik** `SALIN {tahun}` case-sensitive + **sandi ulang** (`current_password`) + **token sekali pakai 10 menit** (cache, terikat user+divisi+tahun) + **approval direktur** bila divisi punya director aktif (four-eyes, pengaju tidak boleh menyetujui sendiri) + **snapshot wajib** (`year_snapshots`) + **restore CLI** `gs:restore-year {snapshot} --yes`; CLI `gs:copy-year`/`gs:import-year`/`gs:import-2025` dapat `--confirm=`/`--dry-run`; **hapus divisi** digerbangi ketik `HAPUS {CODE}` case-sensitive + sandi ulang + token sekali pakai (admin saja, divisi ber-tahun tetap ditolak); **restore via halaman `/divisi`** digerbangi ketik `PULIHKAN {tahun}` case-sensitive + sandi ulang + token sekali pakai (snapshot milik divisi itu saja); `gs:restore-year` tetap tersedia untuk CLI |

## 12. Prasyarat dari Iwan

1. Perintah **"mulai"** (spec ini belum boleh dikerjakan sebelum itu).
2. **Daftar akun awal**: nama + email untuk admin (Iwan) dan staf yang akan mengisi (kata sandi dibuat aplikasi/kirim ulang).
3. **Kepastian host & domain** (usulan: saphire-six, `gs.arka-apps.com`, port 3011) — izin saat Fase 5.
4. **Nama penandatangan 2026** (Manager, GM Operation, Direktur Finance, Direktur Operasi) — untuk 2025 sudah ada di workbook.
5. **Perubahan target/KPI 2026** (kalau ada) — default: salinan master 2025, bisa diedit.
