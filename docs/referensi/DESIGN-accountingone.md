---
version: 0.2.2
name: AccountingOne (payreq-x-v3)
status: aksen dan mode ditetapkan Iwan 13 Des 2026; huruf sidebar ditetapkan 14 Des 2026; zebra tabel halus ditetapkan Iwan 16 Des 2026; penerapan bertahap
description: Aplikasi keuangan internal (payreq/payment request). Isi halaman terang seperti AdminLTE dengan satu aksen teal, login tetap gelap. AdminLTE diganti bertahap per halaman yang disentuh, bukan serentak.
mode: isi terang (AdminLTE), login gelap
decisions:
  accent: "#0f766e (Teal 700, dipilih Iwan 13 Des 2026)"
  content: terang seperti AdminLTE
  adminlte: diganti bertahap
tokens:
  color:
    canvas: "#f4f6f9"
    surface: "#ffffff"
    surface-alt: "#f8f9fa"
    line: "#dee2e6"
    line-soft: "#eef1f4"
    ink: "#212529"
    ink-secondary: "#475569"
    ink-muted: "#64748b"
    sidebar: "#1f2937"
    accent: "#0f766e"
    accent-hover: "#115e59"
    accent-tint: "#f0fdfa"
    on-accent: "#ffffff"
    success: "#15803d"
    warning: "#b45309"
    danger: "#b91c1c"
  radius:
    control: 6px
    card: 8px
  control-height:
    desktop: 36px
    mobile: 44px
typography:
  fontFamily: "'Segoe UI', 'Helvetica Neue', Arial, sans-serif"
  fontSidebar:
    family: "'Source Sans 3', 'Segoe UI', 'Helvetica Neue', Arial, sans-serif"
    weights: { menu: 400, sub: 300, active: 600, section: 500, brand: 600 }
    note: "dimuat sebagai woff2 dari aset aplikasi, bukan CDN"
  body:
    size: 14px
  page-title:
    size: 20px
    weight: 600
---

# AccountingOne — DESIGN.md

**Status: v0.2.0.** Tiga keputusan sudah diambil Iwan 13 Des 2026: **isi terang**, **aksen Teal 700
`#0f766e`**, **AdminLTE diganti bertahap**. Dokumen ini mengikat untuk halaman yang **dibuat atau
disentuh** sejak sekarang; 329 view lama tidak dimigrasikan serentak.

## Overview

AccountingOne punya dua era visual yang hidup berdampingan, dan itu tetap diakui:

1. **Legacy AdminLTE 3 + Bootstrap 4** — 329 view `@extends('templates.main')`, warna Bootstrap ditulis
   langsung sebagai hex di Blade. Mayoritas aplikasi; dimigrasi **per halaman yang disentuh**.
2. **Tailwind gelap slate/sky** — halaman login (`resources/css/login.css`) dan dashboard. Login
   **tetap gelap**; palet gelapnya tidak dibawa ke isi.

Pengukuran 13 Des 2026 di `resources/`: **679 kemunculan hex, 153 warna unik**; kanonik 1,3%,
warisan Bootstrap/gradien 53,9%, lain 44,8%.

**Ciri kunci target (isi):**
- Latar isi `#f4f6f9`, kartu putih `#ffffff`, garis `#dee2e6`.
- Satu aksen: teal `#0f766e` (hover `#115e59`). Tidak ada gradien.
- Radius kontrol 6 px, kartu 8 px. Tombol 36 px desktop, 44 px di ≤860 px.
- Angka uang selalu `tabular-nums`, rata kanan, format `1.234.567,89`.

## Colors

### Token isi (kanonik)

| Token | Nilai | Peran | Kontras |
|---|---|---|---|
| `canvas` | `#f4f6f9` | latar isi | — |
| `surface` | `#ffffff` | kartu, tabel, navbar | — |
| `surface-alt` | `#f8f9fa` | kepala tabel, baris selang-seling | — |
| `line` | `#dee2e6` | garis pemisah, tepi kontrol | — |
| `line-soft` | `#eef1f4` | garis antar baris tabel | — |
| `ink` | `#212529` | teks utama | **15,43:1** di surface |
| `ink-secondary` | `#475569` | label, metadata | **7,58:1** |
| `ink-muted` | `#64748b` | keterangan kecil | **4,76:1** di surface, 4,40:1 di canvas (batas) |
| `sidebar` | `#1f2937` | sidebar gelap | — |
| `accent` | `#0f766e` | tombol utama, tautan aktif | **5,47:1** (putih di atasnya) |
| `accent-hover` | `#115e59` | hover/aktif | **7,58:1** |
| `accent-tint` | `#f0fdfa` | latar sorotan ringan | — |
| `on-accent` | `#ffffff` | teks di atas aksen | **5,47:1** |
| `success` | `#15803d` | lunas, disetujui | **5,02:1** |
| `warning` | `#b45309` | menunggu | **5,02:1** |
| `danger` | `#b91c1c` | ditolak, galat | **6,47:1** |

### Aksen: kenapa Teal 700

Empat kandidat diuji di `docs/aksen-contoh.html`. Yang dipilih **B · Teal 700 `#0f766e`** karena:
- **5,47:1** dengan teks putih — lolos AA untuk teks normal, bukan hanya teks besar;
- sudah dipakai di kode (`#0d9488`/`#0f766e`, 12+ kemunculan), jadi migrasinya memperbaiki, bukan menambah warna baru;
- **tidak bertabrakan dengan warna status**: hijau tetap berarti "lunas", sehingga tombol tidak tertukar arti dengan status.

Ditolak: `#0ea5e9` (2,77:1) dan `#0d9488` (3,74:1) — keduanya gagal di latar terang. Sky tetap dipakai
**hanya** di halaman login gelap.

### Login (gelap) — jangan dibawa ke isi

| Token | Nilai | Catatan |
|---|---|---|
| `page` | `#0b1220` | kanvas login |
| `inset` | `rgba(2,6,23,.7)` | bidang masukan |
| `border` | `#475569` | tepi kontrol |
| `text-primary` | `#f1f5f9` | 17,09:1 |
| `accent` | `#0ea5e9` | hanya di latar gelap |
| `accent-strong` | `#38bdf8` | cincin fokus |

### Warna yang harus ditinggalkan

| Warisan | Kemunculan | Ganti ke |
|---|---:|---|
| `#6c757d` Bootstrap secondary | 43 | `ink-secondary` `#475569` |
| `#e9ecef`, `#f8f9fa`, `#dee2e6` | 27 + 26 + 25 | `surface-alt` / `line` |
| `#dc3545` Bootstrap danger | 26 | `danger` `#b91c1c` |
| `#495057`, `#212529` | 25 + 18 | `ink` / `ink-secondary` |
| `#667eea` + `#764ba2` gradien ungu | 23 + 15 | **dihapus** |
| `#17a2b8` info | 20 | `accent` |
| `#007bff` primary | 19 | `accent` |
| `#ffc107` warning | 16 | `warning` `#b45309` |
| `#28a745` / `#198754` dua hijau | 13 + 13 | `success` `#15803d` |
| `#0d9488` teal sebagai teks | 12 | `accent` `#0f766e` (3,74 → 5,47) |
| `#c8e6c9`, `#e8f5e9` hijau Material | 10 + 9 | `success` dengan opasitas |

## Typography

- **Keluarga isi:** `'Segoe UI', 'Helvetica Neue', Arial, sans-serif` (diukur di produksi; Source Sans Pro dikomentari di `partials/head.blade.php`).
- **Keluarga sidebar: `'Source Sans 3'`, bobot 400 menu / 300 sub-item / 600 aktif / 500 label** (diputuskan 14 Des 2026).
  Alasannya terukur, bukan selera:
  - Mesin pengembangan tidak punya Segoe UI **maupun Inter**, jadi yang benar-benar tampil di mockup 13 Des adalah
    **DejaVu Sans** (`fc-match Inter` → `DejaVuSans.ttf`) — huruf lebar berbatang tebal. Itulah sumber kesan "berat".
  - Lebar label "Rekening Koran" pada 13,5 px: DejaVu **101,4 px** · Inter **93,7** · Source Sans 3 **81,5** · IBM Plex **89,1**.
    Source Sans 3 paling ringkas tanpa jadi terlalu tipis.
  - Source Sans 3 dipilih (bukan Inter/IBM Plex) karena satu keluarga dengan Source Sans Pro yang dulu dipakai AdminLTE,
    jadi peralihan terasa alami; Inter 400/300 dicatat sebagai alternatif bila Iwan lebih suka netral.
  - **IBM Plex 300 ditolak:** pada pemeriksaan visual independen goresannya nyaris hilang di latar gelap.
  - Kontras tidak berubah (#cbd5e1 di #1f2937 = 9,89:1); yang turun hanya bobot visual. **Jangan pakai bobot < 300.**
  - Dimuat sebagai woff2 **dari aset aplikasi** (self-host), bukan Google Fonts CDN — aplikasi internal tidak boleh
    bergantung pada host luar; tanpa berkas itu halaman jatuh ke Segoe UI dan kembali terlihat tebal.
- **Isi & kontrol:** 14 px. **Judul halaman:** 20 px bobot 600.
- **Angka uang:** `tabular-nums`, rata kanan, pemisah ribuan titik dan desimal koma.
- **Label tabel:** 11–12 px huruf besar bobot 600, warna `ink-muted`. Jangan < 12 px untuk isi.
- **Sidebar (bila disentuh):** item 40 px desktop / 48 px ≤860 px, radius 6 px, teks `#cbd5e1`, label kelompok `#94a3b8`,
  aktif `#0f766e` + putih, sub-aktif `#5eead4` (**jangan** `#0f766e` sebagai teks di latar gelap — 2,68:1).

## Layout

- Kerangka lama AdminLTE `sidebar-mini layout-fixed layout-navbar-fixed` **dipertahankan sampai halamannya dimigrasi**.
- Halaman baru: kontainer maksimum ±1100 px, padding 16–24 px, kartu putih di atas `canvas`.
- Tabel panjang bergulir mendatar di layar kecil; jangan memaksa kolom mengecil sampai tak terbaca.
- Form: label di atas kontrol, galat di bawah kontrol, satu tombol utama per form.

## Elevation & Depth

- Isi memakai **garis**, bukan bayangan: kartu bertepi `line`, tanpa `box-shadow` berlebih.
- Navbar putih boleh satu bayangan tipis (`0 1px 2px rgba(0,0,0,.06)`).
- Login tetap memakai *glow* radial dekoratif; itu tidak dipakai di halaman data.

## Shapes

| Elemen | Radius |
|---|---|
| Input, select, textarea, tombol | **6 px** |
| Kartu dan panel | **8 px** |
| Label status | pil penuh 999 px |
| Login (gelap) | 12 px kontrol, 16 px kartu — **tidak berlaku di isi** |

## Components

**Tombol utama** — latar `accent` `#0f766e`, teks putih, radius 6 px, tinggi 36 px (44 px di ≤860 px), bobot 600, hover `accent-hover` `#115e59`, tanpa gradien.

**Tombol sekunder** — putih, garis `line`, teks `ink-secondary`, hover `surface-alt`.

**Input** — putih, garis `line`, radius 6 px, tinggi 36 px (44 px ponsel), teks `ink`, placeholder `ink-muted`, fokus cincin 2 px `accent` dengan offset 1 px.

**Tabel** — kepala `surface-alt` dengan garis bawah 2 px `accent`, teks kepala `ink-muted` huruf besar 11 px, baris dipisah `line-soft`, angka rata kanan. Baris zebra halus: ganjil `surface-alt` `#f8f9fa`, genap `surface` `#ffffff`; sorotan hover `accent-tint` `#f0fdfa` mengenai sel (`td`/`th`), bukan hanya `tr` (karena Bootstrap 4 memasang warna hover pada baris). Berlaku untuk tabel panjang ber-DataTables; tabel pendek boleh tidak bergaris bila ruang sempit.

**Label status** — pil penuh berteks: *Lunas* `success`, *Menunggu* `warning`, *Ditolak* `danger`, *Draft* `ink-muted`. Warna tidak boleh satu-satunya pembawa arti.

**Sorotan** — `accent-tint` `#f0fdfa` untuk baris terpilih atau kotak info ringan.

## Do's and Don'ts

**Do**
- Halaman baru memakai token di atas; jangan menulis hex baru di Blade.
- Pertahankan `tabular-nums` dan rata kanan untuk setiap angka uang.
- Sertakan teks pada status; warna hanya penguat.
- Saat menyentuh halaman legacy, ganti warnanya ke token **hanya pada bagian yang disentuh**.

**Don't**
- Jangan memakai `#0ea5e9` atau `#0d9488` di isi terang (gagal kontras).
- Jangan menambah gradien ungu/pink (`#667eea`, `#764ba2`, `#f093fb`).
- Jangan memakai dua hijau berbeda untuk arti yang sama (`#28a745` dan `#198754`).
- Jangan memakai `ink-muted` `#64748b` untuk teks isi di atas `canvas` (4,40:1).
- Jangan membawa radius login (12/16 px) ke isi (6/8 px).
- Jangan menyeragamkan 329 view sekaligus.
- Jangan memakai zebra Bootstrap `rgba(0,0,0,.05)`; pakai token `surface-alt` supaya garis halus dan konsisten.

## Responsive Behavior

| Rentang | Aturan |
|---|---|
| ≤ 860 px | tombol dan kontrol ≥ 44 px; tabel bergulir mendatar; sidebar AdminLTE dilipat |
| ≥ 861 px | kontrol 36 px; sidebar tetap |

## Audit

```bash
python3 docs/design_audit.py                # kanonik vs warisan vs lain
python3 docs/design_audit.py --top 40 --files
python3 docs/check_design_preview.py        # token DESIGN.md vs pratinjau
```

Baseline v0.2 (13 Des 2026, setelah token terang ditetapkan): 629 berkas, **679 kemunculan hex, 153
unik**, **kanonik 92 (13,5%)**, **warisan 366 (53,9%)**, lain 221 (32,5%). Angka kanonik melonjak dari
1,3% karena palet terang sebagian berimpit dengan warna Bootstrap yang memang sudah dipakai
(`#f8f9fa`, `#dee2e6`, `#212529`). Berkas paling beragam: `partials/vj-soft-ui-styles.blade.php`
(65 unik), `components/pcbc-compliance-banner.blade.php` (30), `cashier/koran/dashboard.blade.php` (21). Aturan zebra ini diukur di `/cashier/sap-transactions` (baris ganjil terbaca `rgb(248, 249, 250)`, genap `rgb(255, 255, 255)`, hover `rgb(240, 253, 250)`).

Target realistis, bukan janji: setiap halaman yang disentuh menurunkan `warisan` dan menaikkan
`kanonik`; tidak ada pekerjaan khusus "bersihkan semua warna".

Pratinjau: `docs/design-preview.html` (isi terang, aksen teal). Perbandingan aksen: `docs/aksen-contoh.html`.
