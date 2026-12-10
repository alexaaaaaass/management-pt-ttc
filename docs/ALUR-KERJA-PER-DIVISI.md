# Panduan Alur Kerja Sistem ERP PT TTC (Per Divisi)

Panduan ini juga tersedia langsung di aplikasi pada menu **Portal Karyawan -> Alur Kerja Per Divisi** (`/admin/alur-kerja-per-divisi`) dan dapat diunduh menjadi PDF dari menu tersebut.

## 1. Alur Besar Lintas Divisi (End-to-End)

| Tahap | Divisi | Alur Dokumen |
|---|---|---|
| 1 | Marketing | Customer → Approval Form → OC → SO |
| 2 | Purchasing | PR → Purchase Order (PO) |
| 3 | Warehouse (IN) | Penerimaan Barang → Material Stock |
| 4 | PPIC & Subcount | Master SPK → Subcount Out / In |
| 5 | Unit Produksi | Pra Cetak → Printing → Die Making → Finishing |
| 6 | Warehouse & Dispatch | Finish Good Stock → Surat Jalan |
| 7 | Finance & Accounting | Invoice/AR, AP, NPB, Kas/Bank → Jurnal & Laporan |
| 8 | HRD & Personalia | Absensi → Approval → Penggajian → Sync Finance |

## 2. Alur Kerja Harian per Divisi

### Marketing & Sales (`Role: marketing`)

Mengelola data customer, pengajuan persetujuan order (Approval Form), Order Confirmation, pembuatan Sales Order (SO), hingga pemantauan komisi sales.

- **Input diterima:** Permintaan/PO dari Customer & estimasi kesiapan produk dari PPIC.
- **Output / serah terima:** Sales Order (SO) aktif diteruskan ke PPIC (pembuatan SPK) dan Warehouse (Dispatch / Surat Jalan).

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Daftarkan / Cek Data Customer | `Marketing → Customer` (`/admin/customers`) | Pastikan data customer, NPWP/PPN, alamat kirim, dan termin pembayaran sudah tercatat sebelum membuat order baru. | Master Customer siap dipilih pada form transaksi. |
| 2 | Buat Approval Form | `Marketing → Approval Form` (`/admin/approval-forms`) | Input spesifikasi produk, harga penawaran, kuantitas, dan catatan teknis untuk ditinjau/disetujui sebelum menjadi konfirmasi resmi. | Approval Form disetujui. |
| 3 | Terbitkan Order Confirmation (OC) | `Marketing → Order Confirmation` (`/admin/order-confirmations`) | Konfirmasi rincian order final kepada customer (item, qty, harga, jadwal kirim) berdasarkan Approval Form. | Dokumen Order Confirmation (OC). |
| 4 | Buat Sales Order (SO) | `Marketing → Sales Order` (`/admin/sales-orders`) | Terbitkan Sales Order resmi sebagai dasar PPIC membuka Master SPK produksi dan dasar Finance menerbitkan Invoice setelah pengiriman. | Sales Order (SO) aktif untuk PPIC. |
| 5 | Pantau Pengiriman & Komisi Sales | `Dispatch → Surat Jalan / Sales Commission` (`/admin/sales-commission-page`) | Pantau status Surat Jalan pengiriman customer, status Blokir jika ada kendala, serta rincian perhitungan komisi penjualan. | Monitoring pengantaran & klaim komisi akurat. |

**Aturan Penting:**
- Pastikan customer baru dilengkapi informasi pajak (PPN / Non-PPN) sebelum SO dibuat.
- Perubahan spesifikasi setelah SO diterbitkan harus segera dikoordinasikan ke PPIC agar Master SPK tidak salah cetak.

---

### Purchasing & Pengadaan (`Role: purchasing`)

Mengelola katalog barang & supplier, memproses Purchase Request (PR) menjadi Purchase Order (PO), memantau realisasi penerimaan barang (PO vs PB), dan retur ke vendor.

- **Input diterima:** Kebutuhan bahan baku / material dari PPIC, Warehouse, atau unit produksi.
- **Output / serah terima:** Purchase Order (PO) ke Warehouse (untuk Penerimaan Barang / LPB) dan ke Finance (untuk Tagihan Supplier).

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Kelola Master Supplier, Item & Satuan | `Purchase → Master Supplier / Master Item` (`/admin/master-suppliers`) | Lengkapi data vendor, kategori item, tipe item, satuan (Master Satuan), dan faktor konversi (Master Konversi) jika dibutuhkan. | Data master item & vendor siap digunakan. |
| 2 | Catat / Review Purchase Request (PR) | `Purchase → Purchase Request` (`/admin/purchase-requests`) | Input permintaan pembelian bahan baku, tinta, chemical, plate, atau kebutuhan operasional beserta jumlah dan tanggal dibutuhkannya. | Dokumen PR siap diproses menjadi PO. |
| 3 | Terbitkan Purchase Order (PO) | `Purchase → Purchase Order` (`/admin/purchase-orders`) | Buat PO ke supplier yang dipilih lengkap dengan harga beli, PPN/Non-PPN, syarat bayar, dan cetak/download PDF PO untuk dikirim ke vendor. | PO resmi untuk supplier & referensi Warehouse. |
| 4 | Monitor Realisasi PO vs Penerimaan Barang (PB) | `Report → Report PO VS PB` (`/admin/report-po-vs-pbs`) | Bandingkan qty PO dengan qty yang sudah diterima oleh Warehouse di menu Penerimaan Barang untuk mendeteksi barang kurang kirim. | Rekonsiliasi PO terhadap kedatangan fisik. |
| 5 | Catat External Return (Jika Ada Retur ke Vendor) | `Purchase → External Return` (`/admin/external-returns`) | Jika barang datang rusak atau tidak sesuai spesifikasi PO, buat External Return untuk mengurangi tagihan/stok. | Dokumen retur vendor tercatat rapi. |

**Aturan Penting:**
- Pastikan harga satuan dan pajak PPN pada PO sudah final sebelum barang diterima Warehouse.
- Selalu cek Report PO vs PB sebelum menyetujui penutupan PO.

---

### PPIC & Subcount (`Role: ppic`)

Merencanakan jadwal produksi dari Sales Order menjadi Master SPK, mengatur urutan proses produksi, serta mengawasi proses maklon pihak ketiga (Subcount Out & In).

- **Input diterima:** Sales Order (SO) dari Marketing dan ketersediaan Material Stock dari Warehouse.
- **Output / serah terima:** Master SPK ke Pra Cetak, Printing, Die Making, Finishing; dan Subcount In/Out ke Finance (Tagihan Subcount).

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Tinjau Sales Order & Ketersediaan Bahan Baku | `Marketing → Sales Order / Warehouse → Material Stocks` (`/admin/sales-orders`) | Periksa antrean Sales Order baru dan pastikan bahan baku kertas/material tersedia di Material Stocks (koordinasi ke Purchasing jika kurang). | Rencana kebutuhan material & jadwal kerja. |
| 2 | Siapkan Finish Good Item & Proses Produksi | `Ppic → Master Proses Produksi / Finish Good Item` (`/admin/master-proses-produksis`) | Pastikan rute tahapan proses produksi dan spesifikasi item produk jadi sudah sesuai standar pengerjaan. | Standar alur kerja SPK siap. |
| 3 | Buat & Terbitkan Master SPK | `Ppic → Master Spk` (`/admin/surat-perintah-kerjas`) | Buka Surat Perintah Kerja (SPK) yang menjadi acuan utama bagi Pra Cetak, Printing, Die Making, dan Finishing. | Nomor SPK aktif siap dijalankan lantai produksi. |
| 4 | Kelola Subcount Out & Subcount In (Jika Maklon) | `Subcount → Subcount Out / Subcount In` (`/admin/subcount-outs`) | Jika sebagian pengerjaan (misal laminasi/spot UV/pond) dikirim ke vendor luar, catat pengiriman pada Subcount Out dan terima hasilnya pada Subcount In. | Penerimaan Subcount In otomatis menjadi dasar tagihan AP Finance. |
| 5 | Monitor Progres Produksi Harian | `Report → Report Produksi` (`/admin/report-produksis`) | Pantau capaian setiap SPK mulai dari Pra Cetak hingga Finishing serta evaluasi catatan waste/error. | Kontrol keterlambatan dan target pengiriman. |

**Aturan Penting:**
- Setiap pengerjaan produksi wajib mengacu pada nomor Master SPK agar biaya & waste terlacak per job.
- Subcount In wajib diisi lengkap agar Finance bisa memverifikasi tagihan vendor subcount.

---

### Unit Pra Cetak (`Role: pracetak`)

Menyiapkan proses Pra Cetak berdasarkan SPK, mengelola stok material plate & CTP, mengarsipkan lokasi rak plate, serta mencatat kendala/waste pracetak.

- **Input diterima:** Master SPK dari PPIC dan informasi file desain/approval.
- **Output / serah terima:** Plate siap cetak & Arsip Rak Plate diteruskan ke Unit Printing.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Cek Antrean Master SPK Baru | `Ppic → Master Spk` (`/admin/surat-perintah-kerjas`) | Periksa SPK masuk yang membutuhkan persiapan film/CTP/plate baru atau pemakaian ulang plate lama. | Daftar pekerjaan Pra Cetak hari ini. |
| 2 | Cek Material & Stok Plate | `Pra Cetak → Material & Stok Plate` (`/admin/master-material-plates`) | Pastikan ketersediaan plate baru dan pantau histori pemakaian material plate sebelum memulai proses. | Kesiapan bahan plate terverifikasi. |
| 3 | Jalankan & Catat Proses Pra Cetak | `Pra Cetak → Proses Pra Cetak` (`/admin/pracetak-processes`) | Catat pelaksanaan proses Pra Cetak (mesin, operator, status tahapan pengerjaan hingga siap cetak). | Plate jadi siap diserahkan ke Unit Printing. |
| 4 | Simpan Data di Arsip & Rak Plate | `Pra Cetak → Arsip & Rak Plate` (`/admin/pracetak-plate-archives`) | Setelah cetak atau saat penyimpanan, catat nomor rak & kondisi plate agar mudah dipakai lagi untuk repeat order. | Arsip lokasi rak plate akurat. |

**Aturan Penting:**
- Jika terjadi plate rusak/salah warna saat persiapan, wajib dicatat di Master Note Waste (Error Production).

---

### Unit Printing (`Role: printing`)

Mengajukan permintaan bahan cetak (IMR Printing), mencatat hasil cetak per mesin & operator, serta mendokumentasikan kendala/waste produksi.

- **Input diterima:** Master SPK dari PPIC, Plate dari Pra Cetak, dan Material dari Warehouse.
- **Output / serah terima:** Hasil cetak diteruskan ke Unit Die Making (atau Finishing) & laporan profitabilitas mesin.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Terima SPK & Buat IMR Printing | `Printing → IMR Printing` (`/admin/i-m-r-printings`) | Ajukan kebutuhan kertas, tinta, atau bahan cetak lain lewat IMR Printing sebagai dasar Warehouse mengeluarkan material. | Dokumen IMR Printing untuk pengambilan bahan. |
| 2 | Input Laporan / Hasil Cetak (Printings) | `Printing → Printings / Master Printing` (`/admin/printings`) | Pilih SPK, mesin cetak, dan operator bertugas; catat jumlah hasil baik, warna, dan jam kerja mesin. | Catatan output printing tersimpan per SPK & mesin. |
| 3 | Catat Waste / Kendala di Master Note Waste | `Printing → Master Note Waste` (`/admin/error-productions`) | Setiap kerusakan cetak, misregister, atau kertas reject wajib diinput agar terhitung di evaluasi produksi. | Catatan waste & perbaikan kualitas. |

**Aturan Penting:**
- Pastikan nama mesin dan operator diisi dengan benar karena menjadi dasar analisa Laba Rugi per Mesin di Finance.

---

### Unit Die Making (`Role: die_making`)

Menjalankan proses pond / cutting / creasing sesuai SPK melalui permintaan IMR Die Making dan pencatatan laporan mesin & operator Die Making.

- **Input diterima:** Lembaran hasil cetak dari Unit Printing & Master SPK.
- **Output / serah terima:** Hasil pond / die-cut diserahkan ke Unit Finishing & Packaging.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Cek SPK & Ajukan IMR Die Making | `Die Making → IMR Die Making` (`/admin/imr-die-makings`) | Periksa SPK berjalan dan ajukan permintaan pisau pond/bahan pendukung bila dibutuhkan. | Kesiapan material & pisau pond. |
| 2 | Input Laporan Die Making | `Die Making → Laporan Die Making` (`/admin/die-makings`) | Catat output lembar yang diproses beserta pilihan Mesin Die Making dan Operator Die Making. | Hasil proses Die Making siap masuk tahap Finishing. |
| 3 | Laporkan Kendala / Reject | `Printing → Master Note Waste` (`/admin/error-productions`) | Catat bila terjadi salah pond/sobek agar stok hasil bersih akurat. | Data waste terdokumentasi. |

**Aturan Penting:**
- Verifikasi jumlah lembar masuk dari Printing sebelum menyalakan mesin pond agar selisih stok segera diketahui.

---

### Unit Finishing & Packaging (`Role: finishing`)

Menjalankan tahap penyempurnaan (lem, lipat, QC) dan pengemasan barang jadi sebelum masuk ke Finish Good Stock di Warehouse.

- **Input diterima:** Barang hasil proses Printing / Die Making & Master SPK.
- **Output / serah terima:** Produk jadi terkemas (Packaging) diserahkan ke Warehouse Finish Good Stocks.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Cek SPK & Ajukan IMR Finish | `Finishing → IMR Finish` (`/admin/imr-finishes`) | Ajukan permintaan lem, karton box, lakban, atau bahan finishing lainnya sesuai target SPK. | Kebutuhan bahan bantu finishing terpenuhi. |
| 2 | Catat Laporan Finishing | `Finishing → Laporan Finishing` (`/admin/master-finishings`) | Catat hasil pengerjaan tiap tahap finishing beserta mesin & operator finishing (mendukung data borongan jika berlaku). | Progres & qty hasil finishing tercatat. |
| 3 | Catat Proses Pengemasan (Packagings) | `Finishing → Packagings` (`/admin/packagings`) | Input jumlah dus/pack siap kirim setelah lolos Quality Control sebelum diserahterimakan ke Warehouse. | Barang jadi siap masuk Finish Good Stock. |

**Aturan Penting:**
- Barang reject saat sortir akhir harus dipisahkan dari hitungan Packaging dan dicatat pada Error Production.

---

### Warehouse & Dispatch (`Role: warehouse`)

Mengelola gudang bahan baku (Penerimaan Barang PO, Stok Material, Pengeluaran Material, Retur Internal) serta gudang barang jadi & pengiriman ke customer (Surat Jalan).

- **Input diterima:** PO dari Purchasing (barang masuk), IMR unit produksi (keluar bahan), dan hasil Packaging dari Finishing.
- **Output / serah terima:** LPB ke Finance/Purchasing & Surat Jalan ke Marketing/Finance (untuk terbit Invoice).

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Terima Barang Vendor via Penerimaan Barang (LPB) | `Warehouse → Penerimaan Barang` (`/admin/penerimaan-barangs`) | Saat barang supplier datang, cocokkan dengan Purchase Order (PO), catat qty fisik diterima agar Material Stocks bertambah otomatis. | LPB tercatat & stok material bertambah. |
| 2 | Keluarkan Material ke Produksi & Cek Riwayat | `Warehouse → Pengeluaran Material / Material Stocks` (`/admin/issue-materials`) | Keluarkan bahan baku sesuai IMR/SPK melalui Issue Material, dan catat Internal Return jika ada sisa bahan dikembalikan ke gudang. | Kartu stok & Material History selalu sinkron. |
| 3 | Kelola Finish Good Stocks | `Warehouse → Finish Good Stocks` (`/admin/finish-good-stocks`) | Terima hasil Packaging dari unit Finishing dan pantau saldo produk jadi siap kirim di Finish Good History. | Stok produk jadi siap dibuatkan Surat Jalan. |
| 4 | Terbitkan Surat Jalan Pengiriman | `Dispatch → Surat Jalan` (`/admin/surat-jalans`) | Buat Surat Jalan berdasarkan Sales Order saat barang dikirim ke customer, lalu cetak PDF untuk tanda terima kurir/customer. | Stok Finish Good berkurang & siap ditagih Finance. |
| 5 | Catat Complaint / Blokir Pengiriman (Jika Ada) | `Dispatch → Berita Acara Complaint / Blokir` (`/admin/berita-acaras`) | Dokumentasikan klaim/retur customer melalui Berita Acara Complaint agar tertangani lintas divisi. | Berita Acara PDF terdokumentasi. |

**Aturan Penting:**
- Jangan mengeluarkan bahan baku tanpa mencatat Pengeluaran Material agar saldo Material Stocks tidak selisih dengan fisik gudang.

---

### Finance & Accounting (`Role: finance`)

Mengelola Piutang Customer (AR), Hutang Supplier/Subcount (AP), Siklus NPB-Approval-LPJ, Kas & Bank Masuk/Keluar, Operasional, Jurnal Memorial, Sinkronisasi Payroll HRD, Master COA Indigama, dan Laporan Keuangan.

- **Input diterima:** Surat Jalan (dasar Invoice), PO/LPB/Subcount In (dasar AP), Pengajuan NPB divisi, dan Data Payroll HRD.
- **Output / serah terima:** Dana cair untuk operasional/supplier, bukti potong/pembayaran, dan Laporan Laba Rugi, Neraca & General Ledger untuk Direktur.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Kelola Piutang Customer (Invoice → Pembayaran) | `Finance → Invoice & Piutang / Pembayaran Bon` (`/admin/invoices`) | Buat Invoice berdasarkan Surat Jalan terkirim, lalu catat pelunasan/cicilan di Pembayaran Invoice (otomatis membentuk jurnal & kas/bank). | Piutang terkontrol & mutasi kas/bank tercatat. |
| 2 | Kelola Hutang Supplier & Subcount (AP) | `Finance → Tagihan Supplier & Subcount / Payment Order` (`/admin/po-billings`) | Verifikasi tagihan dari PO/LPB & Subcount In di PO Billing, lalu lakukan pembayaran melalui Payment Order (PO Bill Pay). | Hutang supplier & subcount lunas ter-posting ke GL. |
| 3 | Jalankan Siklus NPB (Pengajuan → Approval → LPJ) | `Finance → NPB & Penyelesaian (LPJ)` (`/admin/npb-requests`) | Review pengajuan Nota Permintaan Biaya di Approval NPB (pantau posisi kas/bank), setelah terealisasi selesaikan pertanggungjawaban melalui Penyelesaian NPB (LPJ). | Realisasi biaya & talangan Indigama tercatat bersih. |
| 4 | Catat Kas & Bank (Masuk / Keluar) + Aksi Massal | `Finance → Kas (Masuk & Keluar) / Bank (Masuk & Keluar)` (`/admin/trans-kas-banks`) | Catat mutasi Bank Masuk/Keluar dan Kas Masuk/Keluar menggunakan COA Indigama aktif. Untuk mengelola banyak transaksi sekaligus: centang beberapa baris → buka Aksi massal untuk Ringkas Nominal, Export CSV, atau Hapus Transaksi Terpilih (mutasi COA otomatis bersih). | Saldo rekening kas/bank & buku mutasi selalu akurat. |
| 5 | Kelola Master Akun COA (Khusus COA Indigama & Aturan Hapus) | `Finance → Master Akun (COA)` (`/admin/master-c-o-as`) | Gunakan 115 akun COA Indigama pada tab Akun COA Aktif. Penghapusan satuan maupun Bulk Action wajib lolos aturan akuntansi (saldo awal 0, bukan induk sub-akun, serta 0 mutasi/transaksi/NPB/HRD) dan masuk tab Riwayat Akun Dihapus terlebih dahulu. | Struktur COA rapi & integritas General Ledger terlindungi. |
| 6 | Sinkronisasi Payroll HRD, Jurnal Memorial & Laporan Keuangan | `Finance → General Ledger / Report → Report Finance` (`/admin/laporan-laba-rugi`) | Post jurnal koreksi di Jurnal Memorial jika perlu, sinkronkan beban gaji di Sinkronisasi Finance & HRD, lalu tinjau Laba Rugi, Laba Rugi Mesin, Neraca, dan Hutang & Piutang. | Laporan keuangan lengkap siap preview/download PDF. |

**Aturan Penting:**
- Hanya akun Master COA Indigama aktif yang dipakai untuk transaksi baru; akun di luar Indigama sudah dinonaktifkan / dipindahkan ke Trash.
- Akun COA yang memiliki saldo awal != 0 atau terikat mutasi/jurnal/NPB tidak dapat dihapus secara satuan maupun bulk action (sistem otomatis melewati & menampilkan alasannya).
- Pada setiap sub-menu Finance tersedia checkbox Aksi Massal untuk ringkasan total rupiah, Export CSV, dan hapus massal yang aman.

---

### HRD & Personalia (`Role: hrd`)

Mengelola data karyawan, departemen, jadwal shift & hari libur, absensi fingerprint, persetujuan cuti/izin/lembur/kasbon, hingga pemrosesan gaji bulanan & borongan.

- **Input diterima:** Pengajuan mandiri dari Portal Karyawan, data fingerprint absensi, dan output borongan produksi.
- **Output / serah terima:** Slip gaji & kewajiban payroll disinkronkan ke Finance via Sinkronisasi Finance & HRD / NPB Gaji.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Lengkapi Master Karyawan, Departemen & Pengaturan Payroll | `HRD → Karyawan & Master / Pengaturan Payroll & Shift` (`/admin/hr-payroll-setting-page`) | Daftarkan data pegawai (tautkan akun login agar nama dashboard sinkron), atur Departemen, Shift Kerja, Hari Libur, tarif lembur, BPJS, serta akun COA default HRD. | Fondasi perhitungan absensi & payroll siap. |
| 2 | Kelola Absensi & Rekap Kehadiran | `HRD → Absensi & Rekap / Rekap Absensi` (`/admin/absensis`) | Import/periksa log scan kehadiran harian dan review rekap keterlambatan atau ketidakhadiran bulanan. | Data kehadiran tervalidasi untuk periode cutoff. |
| 3 | Proses Approval Izin, Cuti, Lembur & Pinjaman | `HRD → Izin, Cuti & Lembur / Pinjaman Karyawan` (`/admin/hrd-approval-page`) | Setujui atau tolak pengajuan yang dikirim pegawai dari Portal Karyawan serta kelola cicilan pinjaman/kasbon. | Rekap tunjangan/potongan dan jam lembur valid. |
| 4 | Generate Penggajian Bulanan & Payroll Borongan | `HRD → Penggajian / Payroll Borongan` (`/admin/gajis`) | Hitung gaji bulanan (gaji pokok, lembur, bonus, BPJS, potongan) dan upah borongan, lalu finalisasi slip gaji karyawan. | Slip gaji siap lihat di Portal Karyawan. |
| 5 | Sinkronisasi Payroll ke Finance | `Finance → Sinkronisasi Finance & HRD` (`/admin/finance-hrd-sync-page`) | Kirim/posting jurnal beban gaji, hutang gaji, BPJS, PPh21, dan pembayaran gaji ke Buku Besar bersama Finance. | Data HRD dan Finance terhubung otomatis tanpa input ganda. |

**Aturan Penting:**
- Mengubah nama karyawan di Users (dengan toggle sinkronisasi aktif) atau di Master Karyawan otomatis memperbarui sapaan nama pada dashboard pengguna.

---

### Portal Karyawan (ESS — Semua Pegawai) (`Role: karyawan (Base Role)`)

Layanan mandiri (Employee Self-Service) bagi setiap karyawan PT TTC untuk melihat absensi, mengajukan izin/cuti/lembur/kasbon, dan mengecek riwayat slip gaji pribadi.

- **Input diterima:** Jadwal shift & persetujuan HRD.
- **Output / serah terima:** Pengajuan izin, cuti, lembur, dan kasbon langsung masuk ke antrean Approval HRD.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Pantau Ringkasan Pribadi di Dashboard | `Dashboard Utama` (`/admin/adaptive-dashboard`) | Lihat salam sesuai waktu WIB, ringkasan kehadiran pribadi, sisa kuota cuti, dan status pengajuan terakhir. | Informasi kehadiran & status pribadi selalu terpantau. |
| 2 | Ajukan Izin, Cuti, Lembur, atau Pinjaman | `Portal Karyawan → Portal Karyawan` (`/admin/portal-karyawan-page`) | Buka Portal Karyawan untuk mengisi formulir permohonan Cuti, Izin/Sakit, Lembur, atau Pinjaman tanpa perlu kertas manual. | Pengajuan langsung diteruskan ke halaman Approval HRD. |
| 3 | Unduh / Lihat Rincian Slip Gaji | `Portal Karyawan → Portal Karyawan (Tab Slip Gaji)` (`/admin/portal-karyawan-page`) | Setelah HRD memfinalisasi penggajian, detail penghasilan dan potongan bulanan dapat dicek secara privat dari akun masing-masing. | Transparansi rincian gaji per periode. |

**Aturan Penting:**
- Setiap pengguna hanya dapat melihat data absensi, cuti, pinjaman, dan slip gaji milik akunnya sendiri.

---

### Direktur, Executive & Manajemen Akses (`Role: direktur / super_admin`)

Memantau kinerja operasional, keuangan, dan SDM secara menyeluruh dari Dashboard Executive & seluruh laporan, serta mengatur akun pengguna dan hak akses role (khusus Super Admin).

- **Input diterima:** Rekap real-time seluruh modul (Marketing, Purchasing, Produksi, Warehouse, Finance, HRD).
- **Output / serah terima:** Arahan persetujuan strategis NPB/pengeluaran besar & tata kelola hak akses sistem.

| No | Langkah Kerja | Menu di Aplikasi | Penjelasan | Hasil / Output |
|---|---|---|---|---|
| 1 | Pantau KPI Lintas Divisi di Dashboard Executive | `Dashboard` (`/admin/adaptive-dashboard`) | Cek posisi Saldo Kas & Bank real-time, Piutang AR, antrean NPB menunggu review, total SPK aktif, serta grafik penjualan & pembelian. | Gambaran cepat kesehatan kas & operasional harian. |
| 2 | Tinjau Laporan Keuangan & Operasional | `Report → Report Finance / PO vs PB / Report Produksi` (`/admin/laporan-laba-rugi`) | Evaluasi Laporan Laba Rugi (Global & per Mesin), Neraca Keuangan, serta Laporan Hutang & Piutang dengan fitur Preview/Download PDF. | Analisa profitabilitas & arus kas perusahaan. |
| 3 | Review Pengajuan Biaya (NPB) & Cuti HRD | `Finance → NPB / HRD → Dashboard HRD` (`/admin/npb-requests`) | Tinjau kebutuhan pendanaan operasional besar di modul NPB maupun rekap kehadiran SDM di Dashboard HRD. | Kontrol anggaran & kedisiplinan tim. |
| 4 | Kelola Pengguna & Hak Akses Role (Khusus Super Admin) | `Manajemen Akses → Pengguna / Peran & Hak Akses` (`/admin/users`) | Buat akun baru, tetapkan role divisi sesuai tugas, atau perbarui profil karyawan (sinkronisasi nama user <-> karyawan aktif otomatis). | Akses user aman sesuai pemisahan tugas tiap divisi. |

**Aturan Penting:**
- Role `direktur` bersifat monitoring/read-only agar laporan aman dari perubahan tidak disengaja.
- Pastikan setiap staf hanya diberi role divisi yang sesuai + base role `karyawan` untuk akses Portal Karyawan.

---

