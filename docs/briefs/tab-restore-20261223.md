# Brief — setelah simpan, tetap di tab kategori yang tadi dipakai (/years/{tahun}/matriks)

Permintaan Iwan: "bikin supaya setelah user melakukan save form Isian KPI pada suatu tab /years/2026/matriks, kembali ke tab saat disimpan, bukan kembali ke tab Dep/Divisi performance".

## Keadaan sekarang (diukur Lead)
- Tab kategori di matriks dirender di `resources/views/matrix/index.blade.php`: tombol `id="mtab-{{ $category->id }}"`, panel `id="mpanel-{{ $category->id }}"`, tab pertama server-side ber-`aria-selected="true"`.
- `public/js/app.js` fungsi `initTabs(scope)` (mulai baris ~38) memilih tab awal: `tabs.filter(t => t.getAttribute('aria-selected') === 'true')[0] || tabs[0]`, lalu `setActive(initial, false)`. Tidak ada penyimpanan tab aktif.
- Form Isian KPI di modal disubmit lewat `submitCellForm(form)` (baris ~316): fetch `PUT /kpi/{kpi}/bulan/{bulan}` → bila sukses `location.reload()`. Karena reload mengambil HTML server (tab pertama = Dept/Div), pengguna selalu terlempar ke tab Dept/Div Performance. Hal yang sama terjadi pada form `/kpi/{kpi}/tahunan` (modal KPI tahunan).
- Catatan: di dalam modal ada `[data-tabs]` lain dengan tab `id="tab-form" / "tab-bukti" / "tab-riwayat"` — **jangan** ikut diingat.

## Yang diminta (hanya `public/js/app.js`)

### 1. Ingat tab kategori (khusus tab matriks)
- Tambah konstanta kunci, mis. `var MATRIX_TAB_KEY = 'gs-matrix-tab';`.
- Di `initTabs`, kenali tab matriks lewat awalan id `mtab-` (bukan tab modal `tab-*`).
- Di dalam `setActive(activeTab, focus)`: bila `activeTab.id` diawali `mtab-`, simpan ke `sessionStorage.setItem(MATRIX_TAB_KEY, activeTab.id)` — semua akses `sessionStorage` dibungkus `try { … } catch (e) {}` (mode privat bisa melempar).
- Sebelum memilih tab awal, baca simpanan dan cocokkan dengan tab yang ada di root itu:
  ```js
  var initial = null;
  try {
      var saved = sessionStorage.getItem(MATRIX_TAB_KEY);
      if (saved) {
          initial = tabs.filter(function (t) { return t.id === saved; })[0] || null;
      }
  } catch (e) { initial = null; }
  if (!initial) {
      initial = tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || tabs[0];
  }
  setActive(initial, false);
  ```
- Jangan mengubah perilaku keyboard (ArrowLeft/Right/Home/End), `aria-selected`, `tabindex`, atau `tab.hidden` selain pemilihan awal di atas.
- `submitCellForm` tetap `location.reload()` seperti sekarang — dengan penyimpanan di atas, tab akan dipulihkan setelah reload. Bila `sessionStorage` berisi id tab yang tidak ada di halaman (mis. tab kategori dihapus), kode harus jatuh ke tab pertama, bukan error.
- Jangan menyentuh logika modal (`openModal`, `fetchModal`, focus ring `restoreFocus`, `submitEvidenceForm`, `submitEvidenceDelete`, paste bukti).

### 2. Tes pengunci di `tests/Feature/GsUiTest.php` (pola `file_get_contents` yang sudah ada)
- `public/js/app.js` memuat `gs-matrix-tab`, `sessionStorage`, `mtab-`, dan tidak lagi hanya memakai pola lama untuk tab awal (assert ada `if (!initial)` atau setara).

## Verifikasi wajib (laporkan)
- `php -d memory_limit=768M artisan test` → jumlah tes/assertion (sebelum: **124 passed / 694 assertions**), semua hijau.

## Larangan
JANGAN membaca `.env`; jangan mengubah Blade, controller, CSS, route, atau data JSON; jangan commit, push, deploy; jangan menambah dependensi.
