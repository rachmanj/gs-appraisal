# Brief — perbaiki tombol Simpan di modal Isian KPI (mixed content: action form `http://` di halaman `https://`)

Iwan: "Cek dan perbaiki fungsionalitas tombol simpan pada modal Isian KPI pada years/2026/matriks".

## Penyebab yang SUDAH DIUKUR Lead (produksi https://gs.koperasimaju.online)
Modal sel dimuat sebagai fragmen lewat `fetch()` (`?modal=1`). Di fragmen itu semua URL dari `route()` keluar dengan skema **http**, misalnya:

- `form` tab Realisasi: `action="http://gs.koperasimaju.online/kpi/173/bulan/1"` (DOM `.action` juga `http://…`)
- `form` tab Bukti: `action="http://gs.koperasimaju.online/kpi/173/bulan/1/bukti"`
- padahal href sel di halaman utama benar (`https://…/kpi/173/bulan/1`) dan `APP_URL` produksi = `https://gs.koperasimaju.online`.

Akibatnya di browser: klik **Simpan** → console `Mixed Content: … requested an insecure resource` + `pageerror: Failed to fetch`; `submitCellForm()` tidak punya `.catch()` sehingga **tidak ada pesan apa pun**, nilai tidak tersimpan, dialog tetap terbuka (terlihat seperti tombol simpan diam saja). Hal yang sama mengenai tombol **Unggah** bukti dan **Simpan** modal Nilai Tahunan (tahunan juga memakai `data-cell-form`).

Akar masalah: container `gs-app` (Apache :80) di belakang Cloudflare Tunnel; Laravel tidak mengenali proxy sehingga `Request::secure()` = false saat request diteruskan, dan `URL` generator memakai skema request. `php artisan tinker` (CLI) memberi https karena memakai `APP_URL`.

## Perbaikan yang diminta
1. `bootstrap/app.php` — di `withMiddleware()` tambahkan **trust proxies**: `$middleware->trustProxies(at: '*');` (header default Laravel 11+ sudah mencakup `X-Forwarded-Proto`). Ini yang membuat `Request::secure()` benar di belakang tunnel.
2. `app/Providers/AppServiceProvider.php` — di `boot()` paksa skema sesuai `APP_URL` supaya URL yang dihasilkan selalu benar walau header proxy hilang:
   ```php
   if (str_starts_with((string) config('app.url'), 'https://')) {
       \Illuminate\Support\Facades\URL::forceScheme('https');
   }
   ```
3. `public/js/app.js` — semua submit AJAX (`submitCellForm`, `submitEvidenceForm`, `submitEvidenceDelete`) harus punya penanganan kegagalan jaringan: `.catch(function(){ renderErrors({ _: ['Gagal menyimpan. Periksa koneksi lalu coba lagi.'] }); })`, dan kalau `res.status === 419` tampilkan pesan sesi kedaluwarsa ("Sesi kedaluwarsa, muat ulang halaman."). Jangan ubah alur sukses (`location.reload()` untuk sel, `fetchModal(currentUrl)` untuk bukti).
4. **Tes** (`tests/Feature/GsUiTest.php` atau tes baru `GsHttpsTest.php`):
   - request ke `/login` dengan header `X-Forwarded-Proto: https` (dan `X-Forwarded-For`) menghasilkan halaman yang `action`/`href`-nya berskema **https** — kunci dengan `assertStringContainsString('https://', …)` dan tidak memuat `"http://` pada action form;
   - `public/js/app.js` memuat penanganan `catch` pada submit sel (kunci dengan potongan string khas, jangan tes yang rapuh).

## Verifikasi wajib (laporkan angkanya)
- `php -d memory_limit=768M artisan test` → jumlah tes / assertion (sebelum: 93 passed / 599 assertions, semua hijau).
- Lokal (`php artisan serve 127.0.0.1:8020`, login `rachmanj` / `password`) di `/years/2026/matriks`:
  - buka modal sel → isi Realisasi `1.5` dan Remarks `uji simpan` → klik **Simpan** → laporkan: status request, apakah halaman reload, dan nilai yang tampil di sel setelah reload.
  - Buka modal lagi, ubah Realisasi ke `2` → simpan → cek berubah; lalu **kembalikan ke nilai semula** (kosongkan) supaya data dev bersih, dan laporkan `ChangeLog` terakhir untuk KPI itu.
- **Jangan menguji simpan di produksi**; produksi diverifikasi Lead setelah deploy (cukup sampaikan bahwa action form akan jadi https).

## Larangan
JANGAN membaca `.env`; jangan mengubah route/controller/migrasi/view (kecuali benar-benar diperlukan dan sebutkan alasannya); jangan mengubah angka/nilai data tahun mana pun selain uji yang dikembalikan; jangan commit, push, deploy; jangan menambah dependensi.
