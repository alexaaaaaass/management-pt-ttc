# DESIGN.md: Sistem ERP PT Teknografi Tri Cawanaska

## Identitas & Arah Produk

Sistem ERP internal untuk manufaktur kemasan, percetakan, gudang, keuangan, dan HRD **PT Teknografi Tri Cawanaska** (Singosari, Malang). Pengguna utamanya adalah operator produksi, PPIC, purchasing, gudang, finance/accounting, HRD, dan direksi yang bekerja dengan tabel angka dan alur transaksi sepanjang hari.

- **Kepribadian visual:** tenang, presisi, teknis, bersih, dan langsung ke keputusan operasional.
- **Dial:** `ENERGY 1 / RHYTHM 2 / MOTION 1`
  - **ENERGY 1 (Calm):** ruang kerja intensif data membutuhkan ketenangan visual agar angka, status, dan aksi prioritas cepat terbaca tanpa kelelahan mata.
  - **RHYTHM 2 (Balanced):** setiap modul menyusun komposisi sesuai pekerjaannya (ringkasan KPI + tab kerja pada dashboard/sinkronisasi, tabel rapat pada ledger, wizard bertahap pada transaksi kompleks).
  - **MOTION 1 (Hover & micro-transition):** hanya transisi fokus, hover, dan buka-tutup kontrol; tidak ada animasi dekoratif berulang; semua transisi berhenti saat `prefers-reduced-motion: reduce`.
- **Motif identitas:** tipografi angka tabular tegak lurus (`tnum`), kop surat PT Teknografi Tri Cawanaska dengan logo TTC di kiri atas pada seluruh dokumen PDF, dan pemisahan kontainer tipis 1px yang konsisten di mode terang dan gelap.

## Palet Warna (WCAG AA Terverifikasi)

Maksimal 2 warna inti (netral slate/zinc + TTC Navy untuk kop dokumen & struktur) ditambah 1 aksen interaktif utama (`TTC Blue`). Warna status semantik dipakai hanya untuk menandai kondisi data nyata (lunas, peringatan, gagal/selisih), bukan dekorasi.

| Peran | Mode Terang (pada `#FFFFFF`) | Rasio Terang | Mode Gelap (pada `#18181B`) | Rasio Gelap | Alasan (R-31) |
|---|---|---|---|---|---|
| Permukaan utama | `#FFFFFF` | - | `#18181B` | - | Latar netral untuk tabel padat & formulir. |
| Permukaan sekunder | `#F8FAFC` | - | `rgba(255,255,255,0.03)` | - | Memisahkan header tabel & panel ringkasan tanpa shadow berat. |
| Teks utama | `#0F172A` | 17.85:1 | `#F8FAFC` | 17.07:1 | Kontras tinggi untuk baca data seharian. |
| Teks sekunder / muted | `#64748B` | 4.76:1 | `#A1A1AA` | 6.91:1 | Lolos WCAG AA (>= 4.5:1) di kedua mode. |
| Warna inti struktur (TTC Navy) | `#1E3A5F` | 11.50:1 | `#93C5FD` | 9.65:1 | Identitas korporat TTC pada header tabel PDF & struktur resmi. |
| Aksen interaktif tunggal (TTC Blue) | `#2563EB` | 5.17:1 | `#60A5FA` | 6.97:1 | Fokus tunggal untuk tombol primer, tab aktif, dan ring fokus keyboard. |
| Status positif (Semantic) | `#047857` | 5.48:1 | `#34D399` | 9.22:1 | Hanya untuk status lunas/aktif/balance. |
| Status peringatan (Semantic) | `#B45309` | 5.02:1 | `#FBBF24` | 10.61:1 | Hanya untuk status pending/peringatan/NPN. |
| Status bahaya (Semantic) | `#B91C1C` | 6.47:1 | `#F87171` | 6.40:1 | Hanya untuk error, selisih negatif, atau jatuh tempo. |

## Tipografi (R-06)

- **Sans UI:** `Inter` dipilih karena keterbacaan angka kecil yang sangat jelas pada tabel akuntansi, kartu stok, dan laporan manufaktur, serta dukungan fitur OpenType `tnum`, `cv02`, `cv03`, `cv04` agar kolom nominal Rupiah lurus vertikal.
- **Monospace:** tetap mempertahankan stack monospace sistem (`ui-monospace, SFMono-Regular, Menlo, Consolas, monospace`) untuk `code`, `pre`, `kbd`, dan kode teknis (tidak ditimpa oleh selector universal `*`).
- **Bobot:** gunakan `500` hingga `600` untuk judul dan angka utama KPI agar profesional dan tidak berat; hindari bold `700/800` berlebihan di seluruh kartu.

## Skala Radius, Elevasi & Responsivitas

- **Border Radius (R-11):**
  - Kontrol, input, tombol, chip: `8px`
  - Kartu, panel, section, modal: `12px`
  - Badge status saja: `999px`
- **Elevasi (R-12):** kartu dan panel duduk datar dengan border 1px tipis; shadow lembut hanya digunakan pada popover/dropdown/modal yang melayang di atas konten.
- **Dekorasi (R-01, R-04, R-08):** tidak menggunakan garis tepi kiri berwarna (`border-left: 5px solid`) sebagai hiasan, tidak menggunakan emoji di teks UI, dan panah teks hanya dipakai bila menunjukkan arah data nyata (seperti `PPN -> NPN`).
- **Aksesibilitas & Mobile (R-03, R-32, R-39):**
  - Seluruh kontrol aktif menampilkan `cursor: pointer`, kontrol nonaktif `cursor: not-allowed`.
  - Fokus keyboard selalu terlihat via `:focus-visible` dengan ring 2px kontras (`#2563EB` / `#60A5FA`), tidak pernah `outline: none` tanpa pengganti.
  - Breakpoint bertingkat: desktop (> 1024px), tablet/laptop kecil (640px sampai 1024px), dan ponsel (< 640px), dengan target sentuh minimum `44px` pada perangkat sentuh/mobile.
