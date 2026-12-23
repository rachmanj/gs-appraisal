# Brief — pagination di halaman /riwayat (GS-KPI)

Permintaan Iwan: "terapkan pagination di halaman ini /riwayat #gsappraisal".

## Keadaan sekarang (diukur Lead)
- `app/Http/Controllers/HistoryController.php` baris 46 sudah `$query->paginate(50)->withQueryString()`, dan `resources/views/history/index.blade.php` baris 109 sudah `{{ $logs->links() }}` — **jadi pagination sudah ada kodenya, tetapi tidak pernah kelihatan**: produksi punya **tepat 50 ChangeLog** → hanya 1 halaman → Laravel tidak merender nav; dan markup default Laravel memakai kelas Tailwind (`flex`, `px-4`, …) yang **tidak ada di CSS aplikasi ini** (`public/css/app.css` custom, bukan Tailwind), sehingga kalau pun muncul bentuknya tak bergaya. Tidak ada satu pun aturan `.pagination/.page-link` di CSS (sudah dicek).
- Tujuan: bikin pagination benar-benar tampil (halaman lebih kecil dari 50), bergaya sesuai tema aplikasi, berlabel Bahasa Indonesia, dan tetap tahan filter.

## Yang diminta

### 1. `app/Http/Controllers/HistoryController.php`
- Ukuran halaman bisa dipilih lewat query `per_page`, daftar putih `[10, 25, 50, 100]`, **default 25**; nilai lain/kosong → 25:
  ```php
  $perPageOptions = [10, 25, 50, 100];
  $perPage = $request->integer('per_page', 25);
  if (! in_array($perPage, $perPageOptions, true)) { $perPage = 25; }
  $logs = $query->paginate($perPage)->withQueryString();
  ```
- Kirim `$perPage` dan `$perPageOptions` ke view (tetap memakai `$logs`, `$years`, `$kpis`, `$users`).
- Filter yang sudah ada (year, kpi_id, user_id, field) tidak boleh berubah perilakunya.

### 2. View pagination custom `resources/views/partials/pagination.blade.php` (nama persis, dipanggil lewat `$logs->links('partials.pagination')`)
- Kerangka:
  ```blade
  @if ($paginator->hasPages())
      <nav class="pager" role="navigation" aria-label="Navigasi halaman">
          <p class="pager-info">Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }}</p>
          <div class="pager-links">
              ... tombol Sebelumnya, nomor halaman, Berikutnya ...
          </div>
      </nav>
  @endif
  ```
- Tombol: `Sebelumnya` (`‹ Sebelumnya`) — bila `onFirstPage()` → `<span class="btn" aria-disabled="true">`; selain itu `<a class="btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">`. `Berikutnya` (`Berikutnya ›`) — `hasMorePages()`/`nextPageUrl()`, `rel="next"`.
- Nomor halaman: iterasi `$elements` (pola standar Laravel): string `…` → `<span class="btn" aria-disabled="true">…</span>`; array → tiap `$page => $url`, halaman aktif → `<span class="btn btn-primary" aria-current="page">{{ $page }}</span>`, lainnya `<a class="btn" href="{{ $url }}">{{ $page }}</a>`.
- Jangan memakai kelas Tailwind apa pun; pakai `.btn` / `.btn-primary` yang sudah ada.

### 3. `resources/views/history/index.blade.php`
- Ganti `{{ $logs->links() }}` menjadi `{{ $logs->links('partials.pagination') }}`.
- Tambahkan pemilih ukuran halaman **di form filter yang sudah ada** (tanpa JS): `<select name="per_page">` berisi `@foreach ($perPageOptions as $opt)`, `@selected($perPage === $opt)`, teks `{{ $opt }} / halaman`, label `Baris per halaman`. Form filter sekarang `grid-template-columns: repeat(5, 1fr)` — ubah jadi `repeat(6, 1fr)` supaya select baru sejajar (dan tombol Filter tetap `width: 100%`).
- Jangan mengubah kolom tabel, teks, atau tautan `Ringkasan` yang sudah ada.

### 4. `public/css/app.css`
- Tambah blok pagination (ikuti var tema yang ada, tanpa warna hardcode):
  ```css
  .pager { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-top: 16px; }
  .pager-info { margin: 0; font-size: 12px; color: var(--ink-muted); }
  .pager-links { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
  .pager-links .btn { min-width: 38px; }
  .pager-links .btn[aria-disabled="true"] { opacity: 0.5; pointer-events: none; }
  @media (max-width: 860px) { .pager { flex-direction: column; align-items: flex-start; } .pager-links .btn { min-height: 44px; } }
  ```
- Jangan menyentuh aturan matriks (`.no/.plan/.sat/.ind/.tgt`, `.evidence-btn`, `:focus-visible`) atau topbar.

### 5. Tes pengunci di `tests/Feature/GsHistoryTest.php` (pola yang sudah ada, `RefreshDatabase`, `makeAdmin()`)
1. Buat 60 `ChangeLog` (loop) → `GET /riwayat` → `assertOk`, `assertSee('Menampilkan 1–25 dari 60')`, `assertSee('Berikutnya')`, dan jumlah `<tr>` data halaman 1 = 25 (bisa `substr_count($body, '<tr>')` dikurangi header, atau assert lihat baris ke-26 tidak ada).
2. `GET /riwayat?page=3` → memuat sisa baris (halaman 3 berisi 10 baris) dan `Menampilkan 51–60 dari 60`.
3. `GET /riwayat?per_page=10` → `Menampilkan 1–10 dari 60`; `GET /riwayat?per_page=999` → jatuh ke bawaan 25 (`Menampilkan 1–25 dari 60`).
4. Filter terjaga: `GET /riwayat?year=2025&per_page=10&page=2` → tautan halaman memuat `year=2025` (assert lihat `year=2025` dan `page=1` di HTML).
5. Kasus 1 halaman (`< 25` baris): teks ringkasan tetap tampil bila ada halaman? — **tidak wajib**; cukup pastikan tidak error (nav boleh tidak tampil).

## Verifikasi wajib (laporkan)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: **117 passed / 666 assertions**), semua hijau.

## Larangan
JANGAN membaca `.env`; jangan mengubah controller lain, model, migrasi, filter yang sudah ada, atau data JSON; jangan commit, push, deploy; jangan menambah dependensi atau JS baru.
