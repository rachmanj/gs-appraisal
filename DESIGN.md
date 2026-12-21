# GS Appraisal — DESIGN.md

Sumber token terang: `docs/referensi/DESIGN-accountingone.md` (AccountingOne, aksen Teal 700).
Isi halaman terang; halaman login selalu gelap (tidak ikut toggle tema). Mode terang/gelap
diatur lewat atribut `<html data-theme="light|dark">` dan CSS variable.

## Token warna

### Terang (`:root`)

| Token | Nilai | Peran |
|---|---|---|
| `--canvas` | `#f4f6f9` | latar isi |
| `--surface` | `#ffffff` | kartu, tabel, topbar |
| `--surface-alt` | `#f8f9fa` | kepala tabel, baris selang-seling |
| `--line` | `#dee2e6` | garis pemisah, tepi kontrol |
| `--line-soft` | `#eef1f4` | garis antar baris tabel |
| `--ink` | `#212529` | teks utama |
| `--ink-secondary` | `#475569` | label, metadata |
| `--ink-muted` | `#566679` | keterangan kecil |
| `--accent` | `#0f766e` | tombol utama, tautan aktif |
| `--accent-hover` | `#115e59` | hover/aktif |
| `--accent-tint` | `#f0fdfa` | latar sorotan ringan |
| `--on-accent` | `#ffffff` | teks di atas aksen |
| `--success` | `#15803d` | lunas / sukses |
| `--warning` | `#b45309` | menunggu |
| `--danger` | `#b91c1c` | ditolak / galat |

### Gelap (`[data-theme="dark"]`)

| Token | Nilai | Kontras terukur |
|---|---|---|
| `--canvas` | `#0b1220` | — |
| `--surface` | `#111a2b` | — |
| `--surface-alt` | `#16223a` | — |
| `--line` | `#26334a` | — |
| `--line-soft` | `#1b2740` | — |
| `--ink` | `#e6edf7` | 14.77:1 di surface |
| `--ink-2` / `--ink-secondary` | `#cbd5e1` | 11.72:1 di surface |
| `--ink-3` / `--ink-muted` | `#94a3b8` | 6.79:1 di surface, 7.30:1 di canvas |
| `--accent` | `#2dd4bf` | 9.35:1 di surface |
| `--accent-hover` | `#5eead4` | — |
| `--accent-tint` | `rgba(45,212,191,.14)` | — |
| `--on-accent` | `#04201c` | 9.18:1 di atas accent |
| `--success` | `#4ade80` | 9.99:1 di surface |
| `--warning` | `#fbbf24` | 10.43:1 di surface |
| `--danger` | `#f87171` | 6.29:1 di surface |

### Bukti kontras (WCAG AA)

- Terang: `ink`/surface 15.43:1 · `ink-secondary`/surface 7.58:1 · `ink-muted`/surface 5.88:1 ·
  `ink-muted`/canvas 5.43:1 · `ink-muted`/surface-alt 5.58:1 ·
  `on-accent`/accent 5.47:1 · `on-accent`/accent-hover 7.58:1 · `success` 5.02:1 · `warning` 5.02:1 · `danger` 6.47:1.
- Gelap: teks utama ≥ 7:1, teks muted (`--ink-muted`) ≥ 4.5:1 di canvas, teks tombol (`--on-accent`) ≥ 4.5:1
  di atas aksen — semuanya lolos AA tanpa penyesuaian nilai.

### Login (gelap, tidak ikut tema)

| Token | Nilai | Catatan |
|---|---|---|
| `page` | `#0b1220` | kanvas login |
| `border` | `#475569` | tepi kontrol |
| `text-primary` | `#f1f5f9` | teks |
| `accent` | `#0ea5e9` | hanya di latar gelap |
| `accent-strong` | `#38bdf8` | cincin fokus |

## Tipografi

- Font isi: `'Segoe UI', 'Helvetica Neue', Arial, sans-serif`; body 14px.
- Judul halaman: 20px / bobot 600.
- Kepala tabel: 11px uppercase, warna `ink-muted`, bobot 600.
- Angka: `font-variant-numeric: tabular-nums`, rata kanan.

## Radius & kontrol

| Elemen | Radius |
|---|---|
| Input, select, textarea, tombol | 6px |
| Kartu dan panel | 8px |
| Label status | pil penuh |

- Kontrol 36px desktop; 44px di ≤860px.
- Tanpa gradien; tanpa hex baru di luar token.

## Aturan tabel

- Kepala: `surface-alt` + garis bawah 2px `accent`; teks `ink-muted` 11px uppercase.
- Baris dipisah `line-soft`; zebra ganjil `surface-alt`, genap `surface`.
- Hover `accent-tint` mengenai `td`/`th` (bukan hanya `tr`).
- Angka rata kanan.

## Catatan tema

- Semua warna lewat CSS variable; tidak ada hex langsung di markup Blade.
- `<html data-theme="light|dark">`; skrip inline di `<head>` membaca `localStorage['gs-theme']`,
  fallback `prefers-color-scheme: dark`; tombol tema menyimpan pilihan.
- Halaman login dipaksa gelap (`data-force-theme="dark"`) dan memakai radius 12px/16px yang
  **tidak** dibawa ke halaman isi.
- PDF (DomPDF) selalu terang, warna memakai token terang (variabel CSS tidak didukung DomPDF,
  maka ditulis sebagai nilai terang).
