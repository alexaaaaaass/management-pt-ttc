# Analisis Gap & Implementation Plan: Upgrade Modul NPB & Penyelesaian (Format PT TTC & Indigama)

> Disusun: 19 Desember 2026  
> Scope: Modul `NPB & Penyelesaian (LPJ)` — PT Teknografi Tri Cawanaska & Indigama Khatulistiwa (Unit Grafika - RMS)

---

## 1. Ringkasan Hasil Analisis (Apakah Fitur NPB Saat Ini Sudah Mengakomodasi?)

Berdasarkan audit langsung terhadap [`NpbRequestResource.php`](../app/Filament/Admin/Resources/NpbRequestResource.php), [`NpbSettlementResource.php`](../app/Filament/Admin/Resources/NpbSettlementResource.php), [`NpbService.php`](../app/Services/Finance/NpbService.php), [`npb-request.blade.php`](../resources/views/pdf/npb-request.blade.php), dan [`npb-settlement.blade.php`](../resources/views/pdf/npb-settlement.blade.php) dibandingkan dengan **4 dokumen acuan** yang diberikan:

| Dokumen Acuan | Tingkat Kesiapan Saat Ini | Kesimpulan Gap |
|---|---|---|
| **1. Excel NPB PT TTC** (`NPB/KEU/XII/2026`) | **~95% Sudah Sesuai** | Format kategori A–E, posisi saldo 6 rekening, kekurangan pendanaan, catatan, dan 4 tanda tangan sudah ada. Hanya perlu penyempurnaan mode 1 bulan (tanpa kolom proyeksi default) & merapikan baris `Total Saldo Sebelumnya` di PDF 1 bulan. |
| **2. Excel NRB PT TTC** (`NPB/KEU/XI/2026` — *Nota Realisasi Biaya*) | **~60% Sudah Sesuai** | Data `Pengajuan vs Realisasi` per kategori A–E sudah ada di `NpbSettlement`, **tetapi** sistem belum punya: (a) **format cetak PDF NRB A4 Portrait** yang kembar dengan layout NPB, dan (b) **blok `Posisi Anggaran per Tanggal` (saldo akhir 6 rekening)** saat penyelesaian. |
| **3. Foto NPB Indigama** (`24/XII/CV-IK10/2026`) | **~25% (Belum Terakomodasi)** | Belum mendukung **struktur tabel 3 kolom entitas/pajak** (`PT. INDI GAMA`, `CV. INDIGAMA`, `NON PPN`), header gaya memo (`To`, `Cc`, `From`, `Periode 16-30 Des`, `Subject`), 14 pos uraian flat standar Indigama, kop/logo entitas, dan 2 tanda tangan (`Direktur` & `Pj. Keuangan`). |
| **4. Foto Nota Penyelesaian Biaya Indigama** (`23/XII/CV-IK10/2026`) | **~20% (Belum Terakomodasi)** | Belum mendukung **tabel 4 kolom kanal realisasi** (`PPN PT`, `PPN CV`, `NON PPN (sherly)`, `NON PPN (dipta)`) + kolom `Ket` (`Bkt Terlampir`), perbandingan `Pengeluaran vs Pengajuan vs Sisa` per kanal, **tabel rekonsiliasi `SUMBER DANA` (`Saldo Awal`, `Pemasukan`, `Saldo Akhir`)**, dan kotak `Keterangan Pemasukan`. |

### 3 Temuan Angka Penting dari Dokumen Asli
1. **Rumus Rekonsiliasi Indigama Terverifikasi 100% Akurat:** Pada Foto 2 (*Nota Penyelesaian Biaya Indigama*), rumus arus dana per rekening adalah:
   `Saldo Akhir = Saldo Awal + Pemasukan − Total Pengeluaran Kanal`
   - `BCA PT INDI GAMA`: `547.131.531 + 936.902.400 − 1.288.725.214 = 195.308.717` (cocok hingga rupiah terakhir).
   - `BCA (DIPTA)`: `80.752.860 + 2.445.765.687 − 1.899.116.929 = 627.401.618` (cocok hingga rupiah terakhir).
   Artinya di ERP, **Saldo Akhir** bisa dihitung otomatis real-time sehingga menghilangkan risiko salah hitung manual.
2. **Koreksi Kecil pada Excel 2 NRB TTC (sel `C13`):** Di file Excel NRB TTC, baris `Total Kebutuhan 2 Bulan` memakai `=C11+C12` (menjumlahkan Pengajuan `609,5 jt` + Realisasi `511,6 jt` = `1,12 M`). Pada cetakan NRB di sistem kita, baris ke-3 ringkasan lebih tepat menampilkan **`Selisih / Sisa Anggaran` (`Rp 97.912.465`)** agar akurat saat dibaca Direktur & Owner.
3. **Catatan Baris Total Bawah pada Foto 1 NPB Indigama:** Di cetakan fisik, baris `TOTAL KEBUTUHAN ANGGARAN` di kolom kanan menampilkan `Rp 1.068.813.391` (`= CV 124.193.000 + NON PPN 944.620.391`, tidak ikut menjumlahkan `PT. INDI GAMA Rp 749.948.447`). Di sistem kita sebaiknya menampilkan **Subtotal per Kanal (`PT`, `CV`, `NON PPN`)** dan **Total Gabungan Keseluruhan (`Rp 1.818.761.838`)** — atau menampilkan keduanya dengan label jelas (*Total CV + Non-PPN* dan *Total Keseluruhan*) sesuai kesepakatan manajemen.

---

## 2. Arsitektur Solusi: Unified Multi-Format NPB & Penyelesaian Engine

Daripada menduplikasi modul baru yang terpisah, seluruh kebutuhan **PT TTC** dan **Indigama** ditangani secara terpadu di dalam modul **`NPB & Penyelesaian (LPJ)`** yang sudah ada menggunakan konsep **`format_dokumen`** (Template / Mode):

```mermaid
flowchart TD
    A["Buat NPB Baru\nPilih Format Dokumen"] --> B["Format 1: PT TTC (Standar)\nKategori A-E · 1 atau 2 Bulan\nPosisi Dana Rekening · 4 TTD"]
    A --> C["Format 2: Indigama / Multi-Entitas\nMemo Header (To/Cc/From/Subject)\n3 Kolom: PT · CV · Non-PPN · 14 Pos · 2 TTD"]

    B --> B1["Cetak PDF: NPB PT TTC (A4 Portrait)"]
    B --> B2["Buat Penyelesaian / NRB\n+ Snapshot Posisi Saldo Rekening"]
    B2 --> B2a["Cetak PDF: NRB (A4 Portrait — kembar Excel TTC)"]
    B2 --> B2b["Cetak PDF: LPJ Rinci (A4 Landscape — existing)"]

    C --> C1["Cetak PDF: NPB Indigama (A4 Portrait)"]
    C --> C2["Buat Nota Penyelesaian Biaya\n4 Kolom: PPN PT · PPN CV · Non-PPN 1 · Non-PPN 2\n+ Tabel Sumber Dana (Awal/Masuk/Akhir) + Ket. Pemasukan"]
    C2 --> C2a["Cetak PDF: Nota Penyelesaian Biaya Indigama (A4 Portrait)"]
```

### Keunggulan Arsitektur Ini
1. **100% Backward-Compatible:** Seluruh data NPB & LPJ existing otomatis terdeteksi sebagai `TTC_STANDARD` tanpa merusak data atau integrasi Buku Besar/HRD yang sudah berjalan.
2. **Keamanan Pembukuan PT TTC:** Untuk dokumen berformat `INDIGAMA_MULTI`, mode pembukuan default otomatis diarahkan ke **`MANUAL_LINK_ONLY` (*Dokumen & Tracking Saja*)** agar transaksi entitas Indigama tidak tidak sengaja mencemari Buku Besar PT TTC (kecuali secara sadar dipilih `AUTO_JOURNAL`).
3. **1-Klik Template Pos Standar:**
   - Pada mode **PT TTC**: tombol *"Muat Template Bulanan Standar TTC"* (kategori A–E) + *"Tarik Saldo dari Buku Besar"* + *"Tarik Gaji/BPJS dari HRD"*.
   - Pada mode **Indigama / Multi-Entitas**: tombol *"Muat 14 Pos Standar Indigama"* (Bahan Baku, Jasa, Pettycash CV/Surabaya/External, BBM, E-Toll, Operasional, Gaji Temporer, Gaji Bulanan, BPJS, Listrik, Internet, Filter) & saat membuat Penyelesaian otomatis memuat 4 rekening `Sumber Dana` (`BCA PT INDI GAMA`, `BRI (CV INDIGAMA)`, `BCA (SHERLY)`, `BCA (DIPTA)`).

---

## 3. Rencana Perubahan Skema Database

1 file migrasi idempotent: `database/migrations/2026_12_19_200000_upgrade_npb_for_nrb_and_indigama_formats.php`

### A. Penambahan Kolom pada `npb_requests`
| Kolom | Tipe | Kegunaan |
|---|---|---|
| `format_dokumen` | `varchar(30) DEFAULT 'TTC_STANDARD'` | `'TTC_STANDARD'` atau `'INDIGAMA_MULTI'` |
| `entitas_kop` | `varchar(120) NULL` | Kop dokumen (mis. `'PT Teknografi Tri Cawanaska'` atau `'INDIGAMA KHATULISTIWA'`) |
| `entitas_subjudul` | `varchar(120) NULL` | Subjudul kop (mis. `'UNIT GRAFIKA - RMS'`) |
| `kepada_to` | `varchar(120) NULL` | Field memo `To` (mis. `'DIREKTUR 1'`) |
| `tembusan_cc` | `varchar(120) NULL` | Field memo `Cc` (mis. `'Penanggung Jawab Keuangan'`) |
| `dari_from` | `varchar(120) NULL` | Field memo `From` (mis. `'Divisi Keuangan'`) |
| `kalimat_pengantar` | `varchar(255) NULL` | Mis. *"Mohon bantuannya di Follow up untuk keperluan Pembiayaan Operasional Perusahaan"* |
| `kolom_config` | `json NULL` | Label fleksibel 3 kolom NPB (default: `PT. INDI GAMA`, `CV. INDIGAMA`, `NON PPN` — bisa diganti nama tanpa ubah kode) |
| `total_kolom_1`, `total_kolom_2`, `total_kolom_3` | `decimal(18,2) DEFAULT 0` | Subtotal otomatis per kanal entitas/pajak |

### B. Penambahan Kolom pada `npb_items`
| Kolom | Tipe | Kegunaan |
|---|---|---|
| `nominal_kolom_1` | `decimal(18,2) DEFAULT 0` | Nominal Kanal 1 (`PT. INDI GAMA` / PPN PT) |
| `nominal_kolom_2` | `decimal(18,2) DEFAULT 0` | Nominal Kanal 2 (`CV. INDIGAMA` / PPN CV) |
| `nominal_kolom_3` | `decimal(18,2) DEFAULT 0` | Nominal Kanal 3 (`NON PPN`) |

*(Untuk `TTC_STANDARD`, tetap menggunakan `nominal_utama` & `nominal_proyeksi` seperti sekarang; untuk `INDIGAMA_MULTI`, `nominal_utama` otomatis = `kolom_1 + kolom_2 + kolom_3` sehingga total pengajuan selalu konsisten di seluruh tabel list & approval.)*

### C. Penambahan Kolom pada `npb_settlements` & `npb_settlement_items`
- Pada **`npb_settlements`**:
  - `format_dokumen` (`varchar(30) DEFAULT 'TTC_STANDARD'`) — otomatis mewarisi dari `npbRequest`
  - `kepada_to`, `tembusan_cc`, `dari_from`, `subject_perihal` (`varchar(255) NULL`) — untuk header memo Nota Penyelesaian Indigama
  - `kolom_config` (`json NULL`) — label 4 kanal realisasi (default: `PPN PT`, `PPN CV`, `NON PPN (sherly)`, `NON PPN (dipta)`)
  - `total_realisasi_k1`, `total_realisasi_k2`, `total_realisasi_k3`, `total_realisasi_k4` (`decimal(18,2) DEFAULT 0`)
  - `keterangan_pemasukan` (`text NULL`) — untuk kotak `KETERANGAN:` sumber pemasukan (mis. pembayaran dari RMS GROUP, Achmad Arifuddin, dll.)
- Pada **`npb_settlement_items`**:
  - `realisasi_k1`, `realisasi_k2`, `realisasi_k3`, `realisasi_k4` (`decimal(18,2) DEFAULT 0`) — realisasi per kanal pajak/rekening
  - `ket_bukti` (`varchar(80) NULL`) — label kolom `Ket` (mis. `'Bkt Terlampir'`)

### D. Tabel Baru `npb_settlement_fund_positions` (Melayani NRB TTC & Sumber Dana Indigama)
| Kolom | Tipe | Kegunaan |
|---|---|---|
| `id` | `bigint PK` | Primary key |
| `npb_settlement_id` | `foreignId CASCADE` | Relasi ke `npb_settlements` |
| `urutan` | `smallint DEFAULT 1` | Urutan tampil baris |
| `kanal_key` | `varchar(20) NULL` | Link kanal otomatis (`k1`, `k2`, `k3`, `k4`, atau `null` untuk TTC) |
| `coa_id` | `foreignId NULL` | Link opsional ke COA Kas/Bank (untuk tarik saldo otomatis dari Buku Besar TTC) |
| `nama_rekening` | `varchar(120)` | Mis. `BRI Giro`, `BCA PT INDI GAMA`, `BCA (DIPTA)`, `Petty Cash Juan` |
| `saldo_awal` | `decimal(18,2) DEFAULT 0` | Saldo awal periode (Indigama) |
| `pemasukan` | `decimal(18,2) DEFAULT 0` | Pemasukan selama periode (Indigama) |
| `pengeluaran` | `decimal(18,2) DEFAULT 0` | Otomatis ditarik dari total realisasi kanal terkait (`k1..k4`) |
| `saldo_akhir` | `decimal(18,2) DEFAULT 0` | **Otomatis `saldo_awal + pemasukan - pengeluaran`** (Indigama) atau saldo aktual per tanggal NRB (TTC) |
| `keterangan` | `varchar(255) NULL` | Catatan opsional |

---

## 4. Rencana Implementasi Kode & Template PDF

### A. Model & Service Layer
1. [`NpbRequest.php`](../app/Models/NpbRequest.php), [`NpbItem.php`](../app/Models/NpbItem.php), [`NpbSettlement.php`](../app/Models/NpbSettlement.php), [`NpbSettlementItem.php`](../app/Models/NpbSettlementItem.php), & model baru **`NpbSettlementFundPosition.php`**:
   - Tambah konstanta `FORMAT_TTC = 'TTC_STANDARD'`, `FORMAT_INDIGAMA = 'INDIGAMA_MULTI'`, default label kolom, dan template 14 pos Indigama.
2. [`NpbService.php`](../app/Services/Finance/NpbService.php):
   - Tambah `getIndigamaTemplateItems()` (14 pos persis dokumen Indigama) & `getIndigamaDefaultFundSources()` (4 rekening `BCA PT INDI GAMA`, `BRI (CV INDIGAMA)`, `BCA (SHERLY)`, `BCA (DIPTA)`).
   - Update `recalculateRequest()`: bila `INDIGAMA_MULTI`, hitung `total_kolom_1..3` dan `total_kebutuhan_utama = k1 + k2 + k3`.
   - Update `buildSettlementItemsFromNpb()`: mewarisi `format_dokumen`, header memo, dan nilai anggaran per kanal dari NPB rujukan.
   - Update `recalculateSettlement()`: hitung `total_realisasi_k1..k4`, sinkronkan pengeluaran tiap kanal ke `npb_settlement_fund_positions`, dan hitung otomatis `saldo_akhir = saldo_awal + pemasukan - pengeluaran`.

### B. Form UI Filament (Adaptif & Minimalis, Anti-AI-Slop)
1. [`NpbRequestResource.php`](../app/Filament/Admin/Resources/NpbRequestResource.php):
   - Step 1: Pilih **`Format Dokumen`** (`PT TTC — Standar A–E` vs `Indigama / Multi-Entitas`).
     - Jika **PT TTC**: field `Periode Utama`, `Periode Proyeksi (Opsional — kosongkan untuk 1 bulan)`, `Perihal` + Wizard Step 2 `Posisi Dana` & Step 3 `Rincian A–E`.
     - Jika **Indigama / Multi-Entitas**: tampilkan field Memo (`To`, `Cc`, `From`, `Periode`, `Subject`, `Kalimat Pengantar`), sembunyikan Step `Posisi Dana`, dan pada Step `Rincian Kebutuhan` tampilkan **3 input sejajar** (`PT. INDI GAMA`, `CV. INDI GAMA`, `NON PPN`) + tombol **1-Klik Muat 14 Pos Indigama** + ringkasan subtotal 3 kolom live.
     - Pada Step 4 (`Catatan & Tanda Tangan`): 4 kolom TTD untuk TTC vs 2 kolom TTD (`Direktur` & `Pj. Keuangan`) untuk Indigama.
   - Tambah badge/kolom `Format` di tabel list agar NPB TTC dan Indigama mudah dibedakan & difilter.
2. [`NpbSettlementResource.php`](../app/Filament/Admin/Resources/NpbSettlementResource.php):
   - Otomatis beradaptasi mengikuti `format_dokumen` dari NPB yang dipilih.
   - **Mode TTC (NRB & LPJ):**
     - Tambah blok **`Posisi Anggaran / Saldo Rekening per Tanggal Realisasi`** dengan tombol 1-klik *"Tarik Saldo Aktual dari Buku Besar"* agar persis Excel 2 NRB TTC.
     - Di tombol aksi PDF, sediakan **2 pilihan cetak**: **`Cetak NRB (Portrait — Format Excel TTC)`** dan **`Cetak LPJ Rinci (Landscape)`**.
   - **Mode Indigama (*Nota Penyelesaian Biaya*):**
     - Step Rincian Pengeluaran menampilkan **4 kolom nominal** (`PPN PT`, `PPN CV`, `NON PPN (sherly)`, `NON PPN (dipta)`) + kolom `Ket` (`Bkt Terlampir`).
     - Step **Sumber Dana & Keterangan Pemasukan**: tabel 4 rekening (`Saldo Awal`, `Pemasukan`, `Pengeluaran [otomatis]`, `Saldo Akhir [otomatis]`) + textarea `Keterangan Pemasukan`.
     - Tombol cetak PDF langsung menghasilkan **Nota Penyelesaian Biaya (Indigama — A4 Portrait)** yang identik dengan Foto 2.

### C. Template PDF (Presisi Sesuai 4 Dokumen Acuan)
1. [`npb-request.blade.php`](../resources/views/pdf/npb-request.blade.php) *(diperhalus untuk mode 1 bulan Excel TTC)*
2. **Baru: `resources/views/pdf/npb-nrb-ttc.blade.php`** *(Nota Realisasi Biaya PT TTC — A4 Portrait, persis Excel 2)*
3. **Baru: `resources/views/pdf/npb-request-indigama.blade.php`** *(Nota Pengajuan Biaya Indigama — A4 Portrait, persis Foto 1)*
4. **Baru: `resources/views/pdf/npb-settlement-indigama.blade.php`** *(Nota Penyelesaian Biaya Indigama — A4 Portrait, persis Foto 2)*
5. Update [`FinancePdfController.php`](../app/Http/Controllers/FinancePdfController.php) & [`routes/web.php`](../routes/web.php) untuk routing otomatis sesuai `format_dokumen` + route khusus NRB Portrait TTC.

---

## 5. Rencana Verifikasi
1. Jalankan migrasi idempotent di local (`php artisan migrate`).
2. Buat Feature Test lengkap `tests/Feature/NpbMultiFormatTest.php` menguji:
   - Pembuatan **NPB TTC 1 bulan** (persis Excel 1 `Rp 674.044.753`) & **NRB TTC** (persis Excel 2 `Rp 609.545.597` vs `Rp 511.633.132` + posisi saldo 6 rekening `Rp 13.921.556`) serta render PDF NRB Portrait.
   - Pembuatan **NPB Indigama** (14 pos, 3 kolom `PT / CV / Non-PPN` persis Foto 1) + render PDF Indigama tanpa error.
   - Pembuatan **Nota Penyelesaian Biaya Indigama** (14 pos, 4 kolom realisasi + rekonsiliasi 4 rekening Sumber Dana persis Foto 2) dan memverifikasi rumus otomatis menghasilkan `Saldo Akhir BCA PT = Rp 195.308.717` dan `Saldo Akhir BCA Dipta = Rp 627.401.618`.
   - Verifikasi zero regression pada seluruh test Finance existing dan `php artisan view:cache`.

---

## Pertanyaan Konfirmasi Sebelum Eksekusi
1. **Logo Indigama:** Apakah file logo **Indigama Khatulistiwa** (bulat biru huruf `i`) sudah tersedia untuk ditaruh di `public/images/logo-indigama.png`, atau sementara pakai kop teks bersih terlebih dahulu?
2. **Rumus Baris `TOTAL KEBUTUHAN ANGGARAN` di NPB Indigama (Foto 1):** Pada cetakan fisik tertulis `Rp 1.068.813.391` (`CV + NON PPN`, tanpa `PT. INDI GAMA`). Untuk sistem kita, lebih cocok menampilkan **Total Keseluruhan 3 Kolom (`PT + CV + NON PPN`)** atau tetap memisah **Total PPN PT** dan **Total CV + Non-PPN**?
3. **Pembukuan Format Indigama:** Apakah dokumen format Indigama cukup berfungsi sebagai **pembuatan dokumen resmi + tracking realisasi/saldo (tanpa masuk Buku Besar PT TTC)**, sedangkan pembukuan Buku Besar otomatis hanya untuk **PT TTC**? *(Disarankan: Ya — default `Dokumen & Tracking Saja` untuk Indigama agar Buku Besar PT TTC tetap bersih.)*
