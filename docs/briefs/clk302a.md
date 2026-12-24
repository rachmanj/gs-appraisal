# Brief CLK-302 Pass A — GS Appraisal multi-divisi: skema, peran, lingkup divisi

Kerjakan **Pass A** dari tiket CLK-302 (multi-divisi). Baca `docs/spec-gs-appraisal.md` sebagai konteks; **jangan ubah** spec di pass ini. Fase 1–3 + fitur lain sudah selesai (suite penuh 129 tes hijau). **Jangan push/deploy.** Jangan kerjakan Pass B (alur approval / halaman Persetujuan / halaman Divisi / halaman Akun) — hanya yang disebut di bawah.

> **PENTING:** JANGAN membaca/menyentuh berkas `.env` — opencode menolaknya dan seluruh pekerjaan berhenti. Sandi admin di `database/seeders/AdminUserSeeder.php`; helper tes di `tests/Feature/GsAuthTest.php` (`makeAdmin`/`makeStaff`). Baca hanya `app/`, `database/`, `resources/`, `routes/`, `tests/`, `docs/`.
> Jangan mengubah data JSON sumber (`docs/data/*.json`, `database/data/*.json`).

## Keadaan sekarang (ringkas)

- `divisions` 1 baris (`ACC_IT` / `ACCOUNTING & IT`); `appraisal_years` 2025 & 2026 keduanya `division_id = 1`.
- `users`: `username` unik + `role` (`admin`|`staff`), **belum ada** `division_id`. `App\Models\User` sudah punya `isAdmin()`/`isStaff()`.
- Route di `routes/web.php`: hanya `years.show`, `kpi.edit`, `kpi.update`, archive open/close, `summary.signatories` yang di dalam `middleware('admin')`; sisanya (matriks, ringkasan, cetak, ekspor, riwayat, sel KPI, bukti) terbuka bagi semua user login.
- Controller memakai `AppraisalYear::where('year', $year)->firstOrFail()` (tanpa lingkup divisi) dan `Kpi` route-model-binding langsung.

## 1. Migrasi baru (timestamp `2026_12_24_0000xx`, kompatibel SQLite & MySQL)

1. `2026_12_24_000001_add_division_id_to_users_table.php`
   - `users.division_id` nullable, FK ke `divisions.id`, `nullOnDelete()`.
   - Di `up()` setelah tambah kolom, isi otomatis **idempoten**:
     `DB::table('users')->where('role', '!=', 'admin')->whereNull('division_id')->update(['division_id' => DB::table('divisions')->where('code', 'ACC_IT')->value('id')]);`
     (hanya bila nilai `ACC_IT` ada). Admin dibiarkan `NULL` = lintas divisi.
   - `down()`: lepas FK lalu drop kolom.
2. `2026_12_24_000002_add_unique_division_year_to_appraisal_years_table.php`
   - `unique(['division_id', 'year'], 'appraisal_years_division_year_unique')`; `down()` dropUnique.
3. `2026_12_24_000003_create_master_change_requests_table.php`
   - `id`; `division_id` FK divisions cascade; `year_id` FK appraisal_years cascade; `kpi_id` nullable FK kpis nullOnDelete; `type` string; `payload` json; `reason` text; `status` string default `'pending'` (index); `requested_by` FK users cascade; `reviewed_by` nullable FK users nullOnDelete; `reviewed_at` nullable timestamp; `review_note` text nullable; `applied_at` nullable timestamp; timestamps.
   - Model `App\Models\MasterChangeRequest` (fillable semua kolom di atas, casts `payload` => `array`, `reviewed_at`/`applied_at` => `datetime`) + relasi `division()`, `year()`, `kpi()`, `requestedBy()`, `reviewedBy()`.

## 2. `App\Models\User`

- Tambah `division_id` ke `#[Fillable([...])]`, relasi `division(): BelongsTo`.
- Helper: `isAdmin()`, `isStaff()`, `isSubmitter()` (`role === 'submitter'`), `isDirector()` (`role === 'director'`), `divisionId(): ?int` (kembalikan `$this->division_id`), `roleLabel(): string` (`Admin`/`Anggota`/`Pengaju`/`Direktur`, fallback nilai mentah).

## 3. `App\Support\DivisionScope` (satu tempat, WAJIB dipakai semua controller)

Method statis:

- `visibleYears(User $user): Builder` — admin → semua `AppraisalYear`; non-admin dengan `division_id` → `where('division_id', $user->division_id)`; non-admin tanpa `division_id` → `whereRaw('1=0')`.
- `resolveYear(Request $request, int $year): AppraisalYear` —
  - admin: mulai dari `AppraisalYear::where('year', $year)`; bila `$request->filled('division')` saring `division_id` = nilai itu (boleh id angka atau `code`); bila tidak diisi dan ada >1 baris untuk tahun itu → `orderBy('division_id')->first()`; tidak ada → `firstOrFail()` (404).
  - non-admin: bila `$user->division_id === null` → `abort(403, 'Akun belum dihubungkan ke divisi')`; cari baris `year` + `division_id = user->division_id`; bila tidak ada tetapi tahun itu ada di divisi lain → `abort(403)`; bila tahun tidak ada sama sekali → `abort(404)`.
- `canAccessYear(?User $user, AppraisalYear $year): bool` — admin selalu true; selain itu `$user && $user->division_id && (int) $user->division_id === (int) $year->division_id`.
- `authorizeYear(?User $user, ?AppraisalYear $year): void` — null → 404; tidak boleh → 403.
- `authorizeKpi(?User $user, Kpi $kpi): void` — ambil `$kpi->year`, `authorizeYear`.
- `visibleKpis(User $user): Builder` — `Kpi::whereHas('year', fn ($q) => $q->whereIn('id', visibleYears($user)->select('id')))`.
- `yearUrlParams(Request $request, AppraisalYear $year): array` — helper untuk view: `['year' => $year->year]` + bila `$request->user()->isAdmin()` tambah `'division' => $year->division_id`.

## 4. Terapkan lingkup di controller

- `HomeController::index(Request $request)`: daftar = `DivisionScope::visibleYears($user)->withCount('kpis')->with('division')->orderByDesc('year')->get()`; kirim juga `$noDivision = ! $user->isAdmin() && $user->division_id === null` ke view `home`. Di `home.blade.php`: bila `$noDivision` tampilkan pesan "Akun belum dihubungkan ke divisi." (dan daftar kosong); tautan Matriks/Ringkasan/Master memakai `route('matrix.index', DivisionScope::yearUrlParams(request(), $y))` dst (admin ikut membawa `?division=id`).
- `MatrixController`: `show(Request $request, int $year)` → `DivisionScope::resolveYear($request, $year)`; `edit`, `evidence`, `update`, `editAnnual`, `updateAnnual` → panggil `DivisionScope::authorizeKpi($request->user(), $kpi)` di awal (sebelum cek archived).
- `SummaryController::show(Request $request, int $year)` dan `PrintController::cetak(Request $request, int $year)` serta `ExportController::ekspor(Request $request, int $year)` → `DivisionScope::resolveYear($request, $year)`. `SummaryController::storeSignatories` → `resolveYear` (tetap di dalam `middleware('admin')`).
- `HistoryController::index(Request $request)`: batasi `$years = DivisionScope::visibleYears($user)->orderBy('year')->get()`, `$kpis = DivisionScope::visibleKpis($user)->...`, dan query `ChangeLog` dasar hanya untuk tahun di `visibleYears($user)` (mis. `whereHas('year', fn ($q) => $q->whereIn('id', DivisionScope::visibleYears($user)->select('id')))`). Filter tahun dari request yang bukan milik divisi → hasil kosong (bukan 500).
- `EvidenceController`: `show`, `store`, `destroy` → `DivisionScope::authorizeYear($request->user(), $year)` (year dari `$evidenceFile->kpi->year` atau `$kpi->year`).
- `YearController`: tetap `middleware('admin')`; `show`, `edit`, `update`, `openArchive`, `closeArchive` resolusi tahun lewat `DivisionScope::resolveYear($request, $year)` (jalur admin, `?division=` dihormati); pastikan `$kpi` milik tahun itu (`Kpi::where('year_id', $appraisalYear->id)->findOrFail($kpi)` sudah ada — pertahankan).
- `routes/web.php`: tambahkan parameter request tidak perlu di route; cukup ubah signature controller. Jangan pecah `middleware('admin')`.

## 5. Perintah artisan sadar-divisi

- `gs:copy-year`: tambah opsi `{--division=ACC_IT}`; cari tahun sumber/target dengan `division_id` = id dari `divisions.code` opsi itu (404 bila kode tak ada). Tahun baru `create` dengan `division_id` itu.
- `gs:import-year`: tambah opsi `{--division=ACC_IT}`; saat membuat tahun baru isi `division_id` dari kode itu; saat mencari tahun pakai year + division_id.
- `gs:import-2025`: tetap (divisi `ACC_IT`; bila tahun 2025 sudah ada, jangan buat baris kedua).
- Perilaku tanpa opsi = sama seperti sekarang (`ACC_IT`), tes lama tetap hijau.

## 6. Tes baru `tests/Feature/GsDivisionScopeTest.php` (RefreshDatabase)

Buat helper di tes: divisi B (`code 'DIV_B'`, `name 'Divisi B'`), tahun `2027` milik divisi B + 1 kategori + 1 KPI (`plan_activity 'KPI B'`, `satuan 'Day'`, `indikator 'A(-)'`), staff A (`division_id` = divisi `ACC_IT`), staff B (divisi B), admin (`division_id` null), nodiv (`role 'staff'`, `division_id` null). Tahun 2026 div A sudah dibuat lewat `gs:import-2025 --fresh` + `gs:copy-year 2025 2026`.

1. staff A: `GET /years/2026/matriks` 200; `GET /years/2027/matriks` **403**; `PUT /kpi/{kpiB}/bulan/1` (realisasi 5) **403** dan tidak ada baris `kpi_month_values` untuk kpiB.
2. staff A: `PUT /kpi/{kpiA}/bulan/1` (realisasi 5) → 302, nilai tersimpan, 1 baris `change_logs` (`field='realisasi'`, `user_id` staff A).
3. nodiv: `GET /` 200 memuat teks "belum dihubungkan ke divisi"; `GET /years/2026/matriks` 403.
4. admin: `GET /` memuat nama divisi A dan "Divisi B"; `GET /years/2027/matriks?division={idDivB}` 200; admin tidak bisa `GET /years/9999/matriks` (404).
5. unique: `AppraisalYear::create([... 'division_id' => 1, 'year' => 2026 ...])` melempar `Illuminate\Database\QueryException`.
6. `resolveYear` admin tanpa `?division=`: dengan tahun yang sama di dua divisi, hasilnya baris `division_id` terkecil (200).
7. Regresi peran lama: staff tetap 403 di `/years/2026` (master) dan di `/kpi/{kpiA}/edit`.

## 7. Verifikasi & laporan

- Jalankan `php -d memory_limit=768M artisan test` → semua hijau (129 tes lama + baru); catat angka passed/assertions.
- Jalankan `php artisan migrate --force` di DB dev lalu hitung: `select role, division_id, count(*) from users group by role, division_id` (harapkan semua non-admin dapat division_id = id `ACC_IT`, admin NULL) dan `select year, division_id, count(*) from appraisal_years group by year, division_id` (2025 & 2026 tetap divisi 1, tidak ada duplikat).
- Akhir: `git status` hanya berisi perubahan wajar (`app/`, `database/`, `resources/`, `routes/`, `tests/`, `docs/briefs/`); jangan menyertakan berkas data/temp.

## Larangan

- Jangan kerjakan Pass B (approval flow, `/persetujuan`, halaman Divisi/Akun, nav badge) dan jangan ubah `docs/spec-gs-appraisal.md` (itu Pass C).
- Jangan mengubah rumus skor, PDF, ekspor, atau isi JSON data.
- Jangan menghapus aturan CSS `.cat` (ada tes yang membacanya).
- Jangan menulis path di luar repo di kode/tes. Jangan baca `.env`.
