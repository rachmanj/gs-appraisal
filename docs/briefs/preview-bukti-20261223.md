# Brief — tombol preview bukti di sel tabel halaman /years/{tahun}/matriks

Permintaan Iwan: "tambahkan tombol untuk preview bukti di cell table pada halaman /years/2026/matriks".

## Keadaan sekarang (sudah dibaca Lead di kode)
- `resources/views/matrix/index.blade.php` (bagian `@for ($m = 1; $m <= 12; $m++)`): setiap sel bulanan berisi
  `<a href="{{ route('matrix.cell', [$kpi->id, $m]) }}" data-cell-modal><span class="cell-value">…</span></a>` lalu **di luar** `<a>` ada
  `<span class="cell-meta">` yang memuat `<span class="file-badge">{{ $evidenceCount }} bukti</span>` dan `<span class="remark-mark">`.
  Karena badge ada di luar `<a>`, menambah elemen di `.cell-meta` tidak ikut memicu modal isian.
- Bukti disimpan privat di disk `evidence` (`storage/app/evidence`, `config/filesystems.php` baris ~50), `EvidenceFile` punya kolom `kpi_id, month, original_name, stored_path, mime, size, uploaded_by, uploaded_at, deleted_at, deleted_by`.
- **Belum ada route untuk MENYAJIKAN berkas bukti** — `routes/web.php` hanya punya `evidence.store` (POST) dan `evidence.destroy` (DELETE). Mimes yang diterima saat unggah: `jpg,jpeg,png,pdf,xls,xlsx`, maks 10 MB.
- Sistem modal: link `[data-cell-modal]` di-fetch oleh `public/js/app.js`, URL-nya ditambah `?modal=1`, HTML respons dimasukkan ke `<dialog>`; HTML itu **wajib** memuat `<div data-modal-title hidden>Judul</div>` (lihat pola `resources/views/matrix/_cell_body.blade.php` baris 7). Controller `MatrixController::edit()` memilih partial saat `$request->boolean('modal') || X-Requested-With: XMLHttpRequest`.

## Yang diminta

### 1. `routes/web.php` (di dalam grup `middleware('auth')`, setelah baris `evidence.destroy`)
```php
Route::get('/kpi/{kpi}/bulan/{month}/bukti', [MatrixController::class, 'evidence'])->name('matrix.cell.evidence');
Route::get('/bukti/{evidenceFile}/lihat', [EvidenceController::class, 'show'])->name('evidence.show');
```

### 2. `app/Http/Controllers/MatrixController.php` — method baru `public function evidence(Request $request, Kpi $kpi, int $month): View`
- `abort_if($month < 1 || $month > 12, 404);` dan `abort_if($kpi->is_annual, 404);` (sama seperti `edit`).
- Ambil `EvidenceFile::where('kpi_id', $kpi->id)->where('month', $month)->whereNull('deleted_at')->with('uploadedBy')->orderBy('uploaded_at')->get()`.
- `$year = $kpi->year;` lalu `$data = compact('kpi', 'year', 'month', 'evidenceFiles');`
- Bila `$request->boolean('modal') || $request->header('X-Requested-With') === 'XMLHttpRequest'` → `view('matrix._evidence_body', array_merge($data, ['modal' => true]))`, selain itu → `view('matrix.evidence', $data)`.
- **Baca boleh walau tahun diarsipkan** (preview hanya membaca) — jangan pakai `abort_if($year->isArchived(), 423)` di sini.

### 3. `app/Http/Controllers/EvidenceController.php` — method baru `public function show(Request $request, EvidenceFile $evidenceFile)`
- `abort_if($evidenceFile->deleted_at !== null, 404);`
- `$disk = Storage::disk('evidence');` `abort_unless($disk->exists($evidenceFile->stored_path), 404);`
- Kembalikan `$disk->response($evidenceFile->stored_path, $evidenceFile->original_name, array_filter(['Content-Type' => $evidenceFile->mime, 'X-Content-Type-Options' => 'nosniff']))` (respons inline; jangan `download()`).
- Tidak perlu batasan arsip, tapi tetap wajib lewat middleware `auth` (sudah dari grup route).

### 4. View baru `resources/views/matrix/_evidence_body.blade.php`
- Baris pertama `<div data-modal-title hidden>Bukti — {{ \App\Support\IndonesianMonth::numberToName($month) }} {{ $year->year }}</div>` (bila `$modal ?? false`).
- Baris meta `<p class="muted">{{ $kpi->category?->name }} · {{ $kpi->plan_activity }}</p>`.
- Selalu tampilkan pesan info bila kosong: `<p class="muted">Belum ada bukti untuk bulan ini.</p>`.
- Untuk tiap berkas (`.list-item` seperti di `_cell_body`):
  - nama + ukuran (`number_format($file->size / 1024, 1)` KB) + pengunggah (`$file->uploadedBy?->name ?? '-'`) + waktu (`$file->uploaded_at?->format('d M Y H:i')`),
  - bila `str_starts_with((string) $file->mime, 'image/')` → tautan `<a href="{{ route('evidence.show', $file) }}" target="_blank" rel="noopener">` berisi `<img class="evidence-thumb" src="{{ route('evidence.show', $file) }}" alt="{{ $file->original_name }}" loading="lazy">` **plus** tombol kecil `Buka` (kelas `btn btn-small`);
  - bila `$file->mime === 'application/pdf'` → tombol `Buka PDF` (kelas `btn btn-small`, target blank);
  - selain itu → tombol `Unduh` (kelas `btn btn-small`, target blank).
- Tanpa teks Mandarin, tanpa library JS baru, tanpa emoji.

### 5. View baru `resources/views/matrix/evidence.blade.php` (halaman penuh, pola sama seperti `cell.blade.php`)
- `@extends('layouts.app')`, `@section('title', 'Bukti KPI Bulan '.$month.' — GS Appraisal')`, judul `<h1>Bukti — {{ \App\Support\IndonesianMonth::numberToName($month) }} {{ $year->year }}</h1>`, `@include('matrix._evidence_body', ['modal' => false])`, dan link `Kembali ke Matriks` (`route('matrix.index', $year->year)`).

### 6. `resources/views/matrix/index.blade.php`
- Di dalam `<span class="cell-meta">`, **tepat setelah** `<span class="file-badge">…</span>` (masih di dalam `@if ($evidenceCount > 0)`), tambahkan tombol preview:
  `<a class="evidence-btn" href="{{ route('matrix.cell.evidence', [$kpi->id, $m]) }}" data-cell-modal title="Lihat bukti">Lihat</a>`
- Jangan menaruh anchor itu di dalam `<a href="{{ route('matrix.cell', …) }}">`; jangan mengubah `$loop->iteration`/kolom `No`, sticky CSS, atau tab.
- Berlaku juga untuk tahun arsip (preview boleh dibaca).

### 7. `resources/views/matrix/_cell_body.blade.php`
- Di daftar bukti (panel Bukti, blok `@forelse ($evidenceFiles as $file)`), tambahkan tautan `Lihat` (`route('evidence.show', $file)`, `target="_blank" rel="noopener"`, kelas `btn btn-small`) di sebelah tombol Hapus. Jangan mengubah form Hapus / `data-evidence-delete`.

### 8. `public/css/app.css`
- Tambah kelas (ikuti variabel tema yang sudah ada, jangan hardcode warna):
  - `.evidence-btn` — tombol kecil di dalam sel tabel: `display:inline-block; margin-left:4px; padding:1px 6px; border:1px solid var(--accent); border-radius:999px; font-size:11px; line-height:1.5; color:var(--accent); text-decoration:none;`
  - `.evidence-btn:hover { background: var(--surface-alt); }`
  - `.evidence-thumb { display:block; max-width:100%; max-height:220px; width:auto; height:auto; border:1px solid var(--border); border-radius:8px; margin:8px 0; }`
  - `.btn-small { height:28px; padding:0 10px; font-size:12px; }`
- Jangan mengubah aturan `.no`, `.plan/.sat/.ind/.tgt`, `.tab:focus-visible`, atau `.cell-meta`.

### 9. Tes baru `tests/Feature/GsEvidencePreviewTest.php` (pola sama seperti `GsEvidenceTest`, `Storage::fake('evidence')`, helper `makeYear/makeKpi/makeUser`)
1. Tamu (guest) ke `route('evidence.show', $file)` → diarahkan ke `/login`.
2. Pemilik terverifikasi: unggah PNG palsu → `GET route('evidence.show', $file)` → 200, header `content-type` dimulai `image/`, `content-disposition` memuat `inline`.
3. Berkas terhapus (`deleted_at` diisi) → 404.
4. `GET route('matrix.cell.evidence', [$kpi->id, 3])` sebagai user login → 200 dan memuat nama berkas + URL `evidence.show`.
5. `GET route('matrix.cell.evidence', [$kpi->id, 3]).'?modal=1'` → 200 dan memuat `data-modal-title`.
6. Halaman matriks (`/years/{tahun}/matriks`) menampilkan tautan `Lihat` untuk sel yang punya bukti (assert lihat `route('matrix.cell.evidence', [$kpi->id, 3])`).
7. Tahun arsip: `matrix.cell.evidence` tetap 200 (bukan 423) dan `evidence.show` tetap 200.

## Verifikasi wajib (laporkan)
- `php -d memory_limit=768M artisan test` → total tes/assertion (sebelum: **108 passed / 640 assertions**), semua hijau.
- `php artisan route:list | grep -E "bukti|evidence"` → tampilkan daftar route baru.

## Larangan
JANGAN membaca `.env`; jangan mengubah controller lain, migrasi, data JSON, label kolom, `aria-*` tab, atau aturan CSS sticky/focus yang sudah ada; jangan commit, push, deploy; jangan menambah paket/JS baru.
