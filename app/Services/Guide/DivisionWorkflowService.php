<?php

namespace App\Services\Guide;

/**
 * Sumber tunggal (single source of truth) definisi alur kerja end-to-end dan SOP harian
 * untuk seluruh 12 divisi/peran dalam sistem ERP PT TTC.
 */
class DivisionWorkflowService
{
    /**
     * Ringkasan rantai alur besar ERP lintas divisi dari order hingga keuangan & payroll.
     *
     * @return array<int, array<string, string>>
     */
    public function getEndToEndChain(): array
    {
        return [
            ['step' => '1', 'division' => 'Marketing', 'role' => 'marketing', 'doc' => 'Customer → Approval Form → OC → SO'],
            ['step' => '2', 'division' => 'Purchasing', 'role' => 'purchasing', 'doc' => 'PR → Purchase Order (PO)'],
            ['step' => '3', 'division' => 'Warehouse (IN)', 'role' => 'warehouse', 'doc' => 'Penerimaan Barang → Material Stock'],
            ['step' => '4', 'division' => 'PPIC & Subcount', 'role' => 'ppic', 'doc' => 'Master SPK → Subcount Out / In'],
            ['step' => '5', 'division' => 'Unit Produksi', 'role' => 'printing', 'doc' => 'Pra Cetak → Printing → Die Making → Finishing'],
            ['step' => '6', 'division' => 'Warehouse & Dispatch', 'role' => 'warehouse', 'doc' => 'Finish Good Stock → Surat Jalan'],
            ['step' => '7', 'division' => 'Finance & Accounting', 'role' => 'finance', 'doc' => 'Invoice/AR, AP, NPB, Kas/Bank → Jurnal & Laporan'],
            ['step' => '8', 'division' => 'HRD & Personalia', 'role' => 'hrd', 'doc' => 'Absensi → Approval → Penggajian → Sync Finance'],
        ];
    }

    /**
     * Pemetaan peran pengguna login ke tab divisi default.
     */
    public function resolveDivisionKey(?string $primaryRole): string
    {
        if ($primaryRole === 'super_admin') {
            return 'direktur';
        }

        $all = $this->getDivisions();

        return isset($all[$primaryRole ?? '']) ? (string) $primaryRole : 'karyawan';
    }

    /**
     * Daftar lengkap alur kerja per divisi.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getDivisions(): array
    {
        return [
            'marketing' => [
                'key'         => 'marketing',
                'name'        => 'Marketing & Sales',
                'short'       => 'Marketing',
                'role_badge'  => 'Role: marketing',
                'summary'     => 'Mengelola data customer, pengajuan persetujuan order (Approval Form), Order Confirmation, pembuatan Sales Order (SO), hingga pemantauan komisi sales.',
                'handoff_in'  => 'Permintaan/PO dari Customer & estimasi kesiapan produk dari PPIC.',
                'handoff_out' => 'Sales Order (SO) aktif diteruskan ke PPIC (pembuatan SPK) dan Warehouse (Dispatch / Surat Jalan).',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Daftarkan / Cek Data Customer',
                        'menu'   => 'Marketing → Customer',
                        'slug'   => 'customers',
                        'detail' => 'Pastikan data customer, NPWP/PPN, alamat kirim, dan termin pembayaran sudah tercatat sebelum membuat order baru.',
                        'output' => 'Master Customer siap dipilih pada form transaksi.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Buat Approval Form',
                        'menu'   => 'Marketing → Approval Form',
                        'slug'   => 'approval-forms',
                        'detail' => 'Input spesifikasi produk, harga penawaran, kuantitas, dan catatan teknis untuk ditinjau/disetujui sebelum menjadi konfirmasi resmi.',
                        'output' => 'Approval Form disetujui.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Terbitkan Order Confirmation (OC)',
                        'menu'   => 'Marketing → Order Confirmation',
                        'slug'   => 'order-confirmations',
                        'detail' => 'Konfirmasi rincian order final kepada customer (item, qty, harga, jadwal kirim) berdasarkan Approval Form.',
                        'output' => 'Dokumen Order Confirmation (OC).',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Buat Sales Order (SO)',
                        'menu'   => 'Marketing → Sales Order',
                        'slug'   => 'sales-orders',
                        'detail' => 'Terbitkan Sales Order resmi sebagai dasar PPIC membuka Master SPK produksi dan dasar Finance menerbitkan Invoice setelah pengiriman.',
                        'output' => 'Sales Order (SO) aktif untuk PPIC.',
                    ],
                    [
                        'no'     => 5,
                        'title'  => 'Pantau Pengiriman & Komisi Sales',
                        'menu'   => 'Dispatch → Surat Jalan / Sales Commission',
                        'slug'   => 'sales-commission-page',
                        'detail' => 'Pantau status Surat Jalan pengiriman customer, status Blokir jika ada kendala, serta rincian perhitungan komisi penjualan.',
                        'output' => 'Monitoring pengantaran & klaim komisi akurat.',
                    ],
                ],
                'rules'       => [
                    'Pastikan customer baru dilengkapi informasi pajak (PPN / Non-PPN) sebelum SO dibuat.',
                    'Perubahan spesifikasi setelah SO diterbitkan harus segera dikoordinasikan ke PPIC agar Master SPK tidak salah cetak.',
                ],
            ],

            'purchasing' => [
                'key'         => 'purchasing',
                'name'        => 'Purchasing & Pengadaan',
                'short'       => 'Purchasing',
                'role_badge'  => 'Role: purchasing',
                'summary'     => 'Mengelola katalog barang & supplier, memproses Purchase Request (PR) menjadi Purchase Order (PO), memantau realisasi penerimaan barang (PO vs PB), dan retur ke vendor.',
                'handoff_in'  => 'Kebutuhan bahan baku / material dari PPIC, Warehouse, atau unit produksi.',
                'handoff_out' => 'Purchase Order (PO) ke Warehouse (untuk Penerimaan Barang / LPB) dan ke Finance (untuk Tagihan Supplier).',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Kelola Master Supplier, Item & Satuan',
                        'menu'   => 'Purchase → Master Supplier / Master Item',
                        'slug'   => 'master-suppliers',
                        'detail' => 'Lengkapi data vendor, kategori item, tipe item, satuan (Master Satuan), dan faktor konversi (Master Konversi) jika dibutuhkan.',
                        'output' => 'Data master item & vendor siap digunakan.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Catat / Review Purchase Request (PR)',
                        'menu'   => 'Purchase → Purchase Request',
                        'slug'   => 'purchase-requests',
                        'detail' => 'Input permintaan pembelian bahan baku, tinta, chemical, plate, atau kebutuhan operasional beserta jumlah dan tanggal dibutuhkannya.',
                        'output' => 'Dokumen PR siap diproses menjadi PO.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Terbitkan Purchase Order (PO)',
                        'menu'   => 'Purchase → Purchase Order',
                        'slug'   => 'purchase-orders',
                        'detail' => 'Buat PO ke supplier yang dipilih lengkap dengan harga beli, PPN/Non-PPN, syarat bayar, dan cetak/download PDF PO untuk dikirim ke vendor.',
                        'output' => 'PO resmi untuk supplier & referensi Warehouse.',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Monitor Realisasi PO vs Penerimaan Barang (PB)',
                        'menu'   => 'Report → Report PO VS PB',
                        'slug'   => 'report-po-vs-pbs',
                        'detail' => 'Bandingkan qty PO dengan qty yang sudah diterima oleh Warehouse di menu Penerimaan Barang untuk mendeteksi barang kurang kirim.',
                        'output' => 'Rekonsiliasi PO terhadap kedatangan fisik.',
                    ],
                    [
                        'no'     => 5,
                        'title'  => 'Catat External Return (Jika Ada Retur ke Vendor)',
                        'menu'   => 'Purchase → External Return',
                        'slug'   => 'external-returns',
                        'detail' => 'Jika barang datang rusak atau tidak sesuai spesifikasi PO, buat External Return untuk mengurangi tagihan/stok.',
                        'output' => 'Dokumen retur vendor tercatat rapi.',
                    ],
                ],
                'rules'       => [
                    'Pastikan harga satuan dan pajak PPN pada PO sudah final sebelum barang diterima Warehouse.',
                    'Selalu cek Report PO vs PB sebelum menyetujui penutupan PO.',
                ],
            ],

            'ppic' => [
                'key'         => 'ppic',
                'name'        => 'PPIC & Subcount',
                'short'       => 'PPIC',
                'role_badge'  => 'Role: ppic',
                'summary'     => 'Merencanakan jadwal produksi dari Sales Order menjadi Master SPK, mengatur urutan proses produksi, serta mengawasi proses maklon pihak ketiga (Subcount Out & In).',
                'handoff_in'  => 'Sales Order (SO) dari Marketing dan ketersediaan Material Stock dari Warehouse.',
                'handoff_out' => 'Master SPK ke Pra Cetak, Printing, Die Making, Finishing; dan Subcount In/Out ke Finance (Tagihan Subcount).',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Tinjau Sales Order & Ketersediaan Bahan Baku',
                        'menu'   => 'Marketing → Sales Order / Warehouse → Material Stocks',
                        'slug'   => 'sales-orders',
                        'detail' => 'Periksa antrean Sales Order baru dan pastikan bahan baku kertas/material tersedia di Material Stocks (koordinasi ke Purchasing jika kurang).',
                        'output' => 'Rencana kebutuhan material & jadwal kerja.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Siapkan Finish Good Item & Proses Produksi',
                        'menu'   => 'Ppic → Master Proses Produksi / Finish Good Item',
                        'slug'   => 'master-proses-produksis',
                        'detail' => 'Pastikan rute tahapan proses produksi dan spesifikasi item produk jadi sudah sesuai standar pengerjaan.',
                        'output' => 'Standar alur kerja SPK siap.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Buat & Terbitkan Master SPK',
                        'menu'   => 'Ppic → Master Spk',
                        'slug'   => 'surat-perintah-kerjas',
                        'detail' => 'Buka Surat Perintah Kerja (SPK) yang menjadi acuan utama bagi Pra Cetak, Printing, Die Making, dan Finishing.',
                        'output' => 'Nomor SPK aktif siap dijalankan lantai produksi.',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Kelola Subcount Out & Subcount In (Jika Maklon)',
                        'menu'   => 'Subcount → Subcount Out / Subcount In',
                        'slug'   => 'subcount-outs',
                        'detail' => 'Jika sebagian pengerjaan (misal laminasi/spot UV/pond) dikirim ke vendor luar, catat pengiriman pada Subcount Out dan terima hasilnya pada Subcount In.',
                        'output' => 'Penerimaan Subcount In otomatis menjadi dasar tagihan AP Finance.',
                    ],
                    [
                        'no'     => 5,
                        'title'  => 'Monitor Progres Produksi Harian',
                        'menu'   => 'Report → Report Produksi',
                        'slug'   => 'report-produksis',
                        'detail' => 'Pantau capaian setiap SPK mulai dari Pra Cetak hingga Finishing serta evaluasi catatan waste/error.',
                        'output' => 'Kontrol keterlambatan dan target pengiriman.',
                    ],
                ],
                'rules'       => [
                    'Setiap pengerjaan produksi wajib mengacu pada nomor Master SPK agar biaya & waste terlacak per job.',
                    'Subcount In wajib diisi lengkap agar Finance bisa memverifikasi tagihan vendor subcount.',
                ],
            ],

            'pracetak' => [
                'key'         => 'pracetak',
                'name'        => 'Unit Pra Cetak',
                'short'       => 'Pra Cetak',
                'role_badge'  => 'Role: pracetak',
                'summary'     => 'Menyiapkan proses Pra Cetak berdasarkan SPK, mengelola stok material plate & CTP, mengarsipkan lokasi rak plate, serta mencatat kendala/waste pracetak.',
                'handoff_in'  => 'Master SPK dari PPIC dan informasi file desain/approval.',
                'handoff_out' => 'Plate siap cetak & Arsip Rak Plate diteruskan ke Unit Printing.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Cek Antrean Master SPK Baru',
                        'menu'   => 'Ppic → Master Spk',
                        'slug'   => 'surat-perintah-kerjas',
                        'detail' => 'Periksa SPK masuk yang membutuhkan persiapan film/CTP/plate baru atau pemakaian ulang plate lama.',
                        'output' => 'Daftar pekerjaan Pra Cetak hari ini.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Cek Material & Stok Plate',
                        'menu'   => 'Pra Cetak → Material & Stok Plate',
                        'slug'   => 'master-material-plates',
                        'detail' => 'Pastikan ketersediaan plate baru dan pantau histori pemakaian material plate sebelum memulai proses.',
                        'output' => 'Kesiapan bahan plate terverifikasi.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Jalankan & Catat Proses Pra Cetak',
                        'menu'   => 'Pra Cetak → Proses Pra Cetak',
                        'slug'   => 'pracetak-processes',
                        'detail' => 'Catat pelaksanaan proses Pra Cetak (mesin, operator, status tahapan pengerjaan hingga siap cetak).',
                        'output' => 'Plate jadi siap diserahkan ke Unit Printing.',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Simpan Data di Arsip & Rak Plate',
                        'menu'   => 'Pra Cetak → Arsip & Rak Plate',
                        'slug'   => 'pracetak-plate-archives',
                        'detail' => 'Setelah cetak atau saat penyimpanan, catat nomor rak & kondisi plate agar mudah dipakai lagi untuk repeat order.',
                        'output' => 'Arsip lokasi rak plate akurat.',
                    ],
                ],
                'rules'       => [
                    'Jika terjadi plate rusak/salah warna saat persiapan, wajib dicatat di Master Note Waste (Error Production).',
                ],
            ],

            'printing' => [
                'key'         => 'printing',
                'name'        => 'Unit Printing',
                'short'       => 'Printing',
                'role_badge'  => 'Role: printing',
                'summary'     => 'Mengajukan permintaan bahan cetak (IMR Printing), mencatat hasil cetak per mesin & operator, serta mendokumentasikan kendala/waste produksi.',
                'handoff_in'  => 'Master SPK dari PPIC, Plate dari Pra Cetak, dan Material dari Warehouse.',
                'handoff_out' => 'Hasil cetak diteruskan ke Unit Die Making (atau Finishing) & laporan profitabilitas mesin.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Terima SPK & Buat IMR Printing',
                        'menu'   => 'Printing → IMR Printing',
                        'slug'   => 'i-m-r-printings',
                        'detail' => 'Ajukan kebutuhan kertas, tinta, atau bahan cetak lain lewat IMR Printing sebagai dasar Warehouse mengeluarkan material.',
                        'output' => 'Dokumen IMR Printing untuk pengambilan bahan.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Input Laporan / Hasil Cetak (Printings)',
                        'menu'   => 'Printing → Printings / Master Printing',
                        'slug'   => 'printings',
                        'detail' => 'Pilih SPK, mesin cetak, dan operator bertugas; catat jumlah hasil baik, warna, dan jam kerja mesin.',
                        'output' => 'Catatan output printing tersimpan per SPK & mesin.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Catat Waste / Kendala di Master Note Waste',
                        'menu'   => 'Printing → Master Note Waste',
                        'slug'   => 'error-productions',
                        'detail' => 'Setiap kerusakan cetak, misregister, atau kertas reject wajib diinput agar terhitung di evaluasi produksi.',
                        'output' => 'Catatan waste & perbaikan kualitas.',
                    ],
                ],
                'rules'       => [
                    'Pastikan nama mesin dan operator diisi dengan benar karena menjadi dasar analisa Laba Rugi per Mesin di Finance.',
                ],
            ],

            'die_making' => [
                'key'         => 'die_making',
                'name'        => 'Unit Die Making',
                'short'       => 'Die Making',
                'role_badge'  => 'Role: die_making',
                'summary'     => 'Menjalankan proses pond / cutting / creasing sesuai SPK melalui permintaan IMR Die Making dan pencatatan laporan mesin & operator Die Making.',
                'handoff_in'  => 'Lembaran hasil cetak dari Unit Printing & Master SPK.',
                'handoff_out' => 'Hasil pond / die-cut diserahkan ke Unit Finishing & Packaging.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Cek SPK & Ajukan IMR Die Making',
                        'menu'   => 'Die Making → IMR Die Making',
                        'slug'   => 'imr-die-makings',
                        'detail' => 'Periksa SPK berjalan dan ajukan permintaan pisau pond/bahan pendukung bila dibutuhkan.',
                        'output' => 'Kesiapan material & pisau pond.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Input Laporan Die Making',
                        'menu'   => 'Die Making → Laporan Die Making',
                        'slug'   => 'die-makings',
                        'detail' => 'Catat output lembar yang diproses beserta pilihan Mesin Die Making dan Operator Die Making.',
                        'output' => 'Hasil proses Die Making siap masuk tahap Finishing.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Laporkan Kendala / Reject',
                        'menu'   => 'Printing → Master Note Waste',
                        'slug'   => 'error-productions',
                        'detail' => 'Catat bila terjadi salah pond/sobek agar stok hasil bersih akurat.',
                        'output' => 'Data waste terdokumentasi.',
                    ],
                ],
                'rules'       => [
                    'Verifikasi jumlah lembar masuk dari Printing sebelum menyalakan mesin pond agar selisih stok segera diketahui.',
                ],
            ],

            'finishing' => [
                'key'         => 'finishing',
                'name'        => 'Unit Finishing & Packaging',
                'short'       => 'Finishing',
                'role_badge'  => 'Role: finishing',
                'summary'     => 'Menjalankan tahap penyempurnaan (lem, lipat, QC) dan pengemasan barang jadi sebelum masuk ke Finish Good Stock di Warehouse.',
                'handoff_in'  => 'Barang hasil proses Printing / Die Making & Master SPK.',
                'handoff_out' => 'Produk jadi terkemas (Packaging) diserahkan ke Warehouse Finish Good Stocks.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Cek SPK & Ajukan IMR Finish',
                        'menu'   => 'Finishing → IMR Finish',
                        'slug'   => 'imr-finishes',
                        'detail' => 'Ajukan permintaan lem, karton box, lakban, atau bahan finishing lainnya sesuai target SPK.',
                        'output' => 'Kebutuhan bahan bantu finishing terpenuhi.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Catat Laporan Finishing',
                        'menu'   => 'Finishing → Laporan Finishing',
                        'slug'   => 'master-finishings',
                        'detail' => 'Catat hasil pengerjaan tiap tahap finishing beserta mesin & operator finishing (mendukung data borongan jika berlaku).',
                        'output' => 'Progres & qty hasil finishing tercatat.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Catat Proses Pengemasan (Packagings)',
                        'menu'   => 'Finishing → Packagings',
                        'slug'   => 'packagings',
                        'detail' => 'Input jumlah dus/pack siap kirim setelah lolos Quality Control sebelum diserahterimakan ke Warehouse.',
                        'output' => 'Barang jadi siap masuk Finish Good Stock.',
                    ],
                ],
                'rules'       => [
                    'Barang reject saat sortir akhir harus dipisahkan dari hitungan Packaging dan dicatat pada Error Production.',
                ],
            ],

            'warehouse' => [
                'key'         => 'warehouse',
                'name'        => 'Warehouse & Dispatch',
                'short'       => 'Warehouse',
                'role_badge'  => 'Role: warehouse',
                'summary'     => 'Mengelola gudang bahan baku (Penerimaan Barang PO, Stok Material, Pengeluaran Material, Retur Internal) serta gudang barang jadi & pengiriman ke customer (Surat Jalan).',
                'handoff_in'  => 'PO dari Purchasing (barang masuk), IMR unit produksi (keluar bahan), dan hasil Packaging dari Finishing.',
                'handoff_out' => 'LPB ke Finance/Purchasing & Surat Jalan ke Marketing/Finance (untuk terbit Invoice).',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Terima Barang Vendor via Penerimaan Barang (LPB)',
                        'menu'   => 'Warehouse → Penerimaan Barang',
                        'slug'   => 'penerimaan-barangs',
                        'detail' => 'Saat barang supplier datang, cocokkan dengan Purchase Order (PO), catat qty fisik diterima agar Material Stocks bertambah otomatis.',
                        'output' => 'LPB tercatat & stok material bertambah.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Keluarkan Material ke Produksi & Cek Riwayat',
                        'menu'   => 'Warehouse → Pengeluaran Material / Material Stocks',
                        'slug'   => 'issue-materials',
                        'detail' => 'Keluarkan bahan baku sesuai IMR/SPK melalui Issue Material, dan catat Internal Return jika ada sisa bahan dikembalikan ke gudang.',
                        'output' => 'Kartu stok & Material History selalu sinkron.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Kelola Finish Good Stocks',
                        'menu'   => 'Warehouse → Finish Good Stocks',
                        'slug'   => 'finish-good-stocks',
                        'detail' => 'Terima hasil Packaging dari unit Finishing dan pantau saldo produk jadi siap kirim di Finish Good History.',
                        'output' => 'Stok produk jadi siap dibuatkan Surat Jalan.',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Terbitkan Surat Jalan Pengiriman',
                        'menu'   => 'Dispatch → Surat Jalan',
                        'slug'   => 'surat-jalans',
                        'detail' => 'Buat Surat Jalan berdasarkan Sales Order saat barang dikirim ke customer, lalu cetak PDF untuk tanda terima kurir/customer.',
                        'output' => 'Stok Finish Good berkurang & siap ditagih Finance.',
                    ],
                    [
                        'no'     => 5,
                        'title'  => 'Catat Complaint / Blokir Pengiriman (Jika Ada)',
                        'menu'   => 'Dispatch → Berita Acara Complaint / Blokir',
                        'slug'   => 'berita-acaras',
                        'detail' => 'Dokumentasikan klaim/retur customer melalui Berita Acara Complaint agar tertangani lintas divisi.',
                        'output' => 'Berita Acara PDF terdokumentasi.',
                    ],
                ],
                'rules'       => [
                    'Jangan mengeluarkan bahan baku tanpa mencatat Pengeluaran Material agar saldo Material Stocks tidak selisih dengan fisik gudang.',
                ],
            ],

            'finance' => [
                'key'         => 'finance',
                'name'        => 'Finance & Accounting',
                'short'       => 'Finance',
                'role_badge'  => 'Role: finance',
                'summary'     => 'Mengelola Piutang Customer (AR), Hutang Supplier/Subcount (AP), Siklus NPB-Approval-LPJ, Kas & Bank Masuk/Keluar, Operasional, Jurnal Memorial, Sinkronisasi Payroll HRD, Master COA Indigama, dan Laporan Keuangan.',
                'handoff_in'  => 'Surat Jalan (dasar Invoice), PO/LPB/Subcount In (dasar AP), Pengajuan NPB divisi, dan Data Payroll HRD.',
                'handoff_out' => 'Dana cair untuk operasional/supplier, bukti potong/pembayaran, dan Laporan Laba Rugi, Neraca & General Ledger untuk Direktur.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Kelola Piutang Customer (Invoice → Pembayaran)',
                        'menu'   => 'Finance → Invoice & Piutang / Pembayaran Bon',
                        'slug'   => 'invoices',
                        'detail' => 'Buat Invoice berdasarkan Surat Jalan terkirim, lalu catat pelunasan/cicilan di Pembayaran Invoice (otomatis membentuk jurnal & kas/bank).',
                        'output' => 'Piutang terkontrol & mutasi kas/bank tercatat.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Kelola Hutang Supplier & Subcount (AP)',
                        'menu'   => 'Finance → Tagihan Supplier & Subcount / Payment Order',
                        'slug'   => 'po-billings',
                        'detail' => 'Verifikasi tagihan dari PO/LPB & Subcount In di PO Billing, lalu lakukan pembayaran melalui Payment Order (PO Bill Pay).',
                        'output' => 'Hutang supplier & subcount lunas ter-posting ke GL.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Jalankan Siklus NPB (Pengajuan → Approval → LPJ)',
                        'menu'   => 'Finance → NPB & Penyelesaian (LPJ)',
                        'slug'   => 'npb-requests',
                        'detail' => 'Review pengajuan Nota Permintaan Biaya di Approval NPB (pantau posisi kas/bank), setelah terealisasi selesaikan pertanggungjawaban melalui Penyelesaian NPB (LPJ).',
                        'output' => 'Realisasi biaya & talangan Indigama tercatat bersih.',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Catat Kas & Bank (Masuk / Keluar) + Aksi Massal',
                        'menu'   => 'Finance → Kas (Masuk & Keluar) / Bank (Masuk & Keluar)',
                        'slug'   => 'trans-kas-banks',
                        'detail' => 'Catat mutasi Bank Masuk/Keluar dan Kas Masuk/Keluar menggunakan COA Indigama aktif. Untuk mengelola banyak transaksi sekaligus: centang beberapa baris → buka Aksi massal untuk Ringkas Nominal, Export CSV, atau Hapus Transaksi Terpilih (mutasi COA otomatis bersih).',
                        'output' => 'Saldo rekening kas/bank & buku mutasi selalu akurat.',
                    ],
                    [
                        'no'     => 5,
                        'title'  => 'Kelola Master Akun COA (Khusus COA Indigama & Aturan Hapus)',
                        'menu'   => 'Finance → Master Akun (COA)',
                        'slug'   => 'master-c-o-as',
                        'detail' => 'Gunakan 115 akun COA Indigama pada tab Akun COA Aktif. Penghapusan satuan maupun Bulk Action wajib lolos aturan akuntansi (saldo awal 0, bukan induk sub-akun, serta 0 mutasi/transaksi/NPB/HRD) dan masuk tab Riwayat Akun Dihapus terlebih dahulu.',
                        'output' => 'Struktur COA rapi & integritas General Ledger terlindungi.',
                    ],
                    [
                        'no'     => 6,
                        'title'  => 'Sinkronisasi Payroll HRD, Jurnal Memorial & Laporan Keuangan',
                        'menu'   => 'Finance → General Ledger / Report → Report Finance',
                        'slug'   => 'laporan-laba-rugi',
                        'detail' => 'Post jurnal koreksi di Jurnal Memorial jika perlu, sinkronkan beban gaji di Sinkronisasi Finance & HRD, lalu tinjau Laba Rugi, Laba Rugi Mesin, Neraca, dan Hutang & Piutang.',
                        'output' => 'Laporan keuangan lengkap siap preview/download PDF.',
                    ],
                ],
                'rules'       => [
                    'Hanya akun Master COA Indigama aktif yang dipakai untuk transaksi baru; akun di luar Indigama sudah dinonaktifkan / dipindahkan ke Trash.',
                    'Akun COA yang memiliki saldo awal != 0 atau terikat mutasi/jurnal/NPB tidak dapat dihapus secara satuan maupun bulk action (sistem otomatis melewati & menampilkan alasannya).',
                    'Pada setiap sub-menu Finance tersedia checkbox Aksi Massal untuk ringkasan total rupiah, Export CSV, dan hapus massal yang aman.',
                ],
            ],

            'hrd' => [
                'key'         => 'hrd',
                'name'        => 'HRD & Personalia',
                'short'       => 'HRD',
                'role_badge'  => 'Role: hrd',
                'summary'     => 'Mengelola data karyawan, departemen, jadwal shift & hari libur, absensi fingerprint, persetujuan cuti/izin/lembur/kasbon, hingga pemrosesan gaji bulanan & borongan.',
                'handoff_in'  => 'Pengajuan mandiri dari Portal Karyawan, data fingerprint absensi, dan output borongan produksi.',
                'handoff_out' => 'Slip gaji & kewajiban payroll disinkronkan ke Finance via Sinkronisasi Finance & HRD / NPB Gaji.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Lengkapi Master Karyawan, Departemen & Pengaturan Payroll',
                        'menu'   => 'HRD → Karyawan & Master / Pengaturan Payroll & Shift',
                        'slug'   => 'hr-payroll-setting-page',
                        'detail' => 'Daftarkan data pegawai (tautkan akun login agar nama dashboard sinkron), atur Departemen, Shift Kerja, Hari Libur, tarif lembur, BPJS, serta akun COA default HRD.',
                        'output' => 'Fondasi perhitungan absensi & payroll siap.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Kelola Absensi & Rekap Kehadiran',
                        'menu'   => 'HRD → Absensi & Rekap / Rekap Absensi',
                        'slug'   => 'absensis',
                        'detail' => 'Import/periksa log scan kehadiran harian dan review rekap keterlambatan atau ketidakhadiran bulanan.',
                        'output' => 'Data kehadiran tervalidasi untuk periode cutoff.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Proses Approval Izin, Cuti, Lembur & Pinjaman',
                        'menu'   => 'HRD → Izin, Cuti & Lembur / Pinjaman Karyawan',
                        'slug'   => 'hrd-approval-page',
                        'detail' => 'Setujui atau tolak pengajuan yang dikirim pegawai dari Portal Karyawan serta kelola cicilan pinjaman/kasbon.',
                        'output' => 'Rekap tunjangan/potongan dan jam lembur valid.',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Generate Penggajian Bulanan & Payroll Borongan',
                        'menu'   => 'HRD → Penggajian / Payroll Borongan',
                        'slug'   => 'gajis',
                        'detail' => 'Hitung gaji bulanan (gaji pokok, lembur, bonus, BPJS, potongan) dan upah borongan, lalu finalisasi slip gaji karyawan.',
                        'output' => 'Slip gaji siap lihat di Portal Karyawan.',
                    ],
                    [
                        'no'     => 5,
                        'title'  => 'Sinkronisasi Payroll ke Finance',
                        'menu'   => 'Finance → Sinkronisasi Finance & HRD',
                        'slug'   => 'finance-hrd-sync-page',
                        'detail' => 'Kirim/posting jurnal beban gaji, hutang gaji, BPJS, PPh21, dan pembayaran gaji ke Buku Besar bersama Finance.',
                        'output' => 'Data HRD dan Finance terhubung otomatis tanpa input ganda.',
                    ],
                ],
                'rules'       => [
                    'Mengubah nama karyawan di Users (dengan toggle sinkronisasi aktif) atau di Master Karyawan otomatis memperbarui sapaan nama pada dashboard pengguna.',
                ],
            ],

            'karyawan' => [
                'key'         => 'karyawan',
                'name'        => 'Portal Karyawan (ESS — Semua Pegawai)',
                'short'       => 'Portal Karyawan',
                'role_badge'  => 'Role: karyawan (Base Role)',
                'summary'     => 'Layanan mandiri (Employee Self-Service) bagi setiap karyawan PT TTC untuk melihat absensi, mengajukan izin/cuti/lembur/kasbon, dan mengecek riwayat slip gaji pribadi.',
                'handoff_in'  => 'Jadwal shift & persetujuan HRD.',
                'handoff_out' => 'Pengajuan izin, cuti, lembur, dan kasbon langsung masuk ke antrean Approval HRD.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Pantau Ringkasan Pribadi di Dashboard',
                        'menu'   => 'Dashboard Utama',
                        'slug'   => 'adaptive-dashboard',
                        'detail' => 'Lihat salam sesuai waktu WIB, ringkasan kehadiran pribadi, sisa kuota cuti, dan status pengajuan terakhir.',
                        'output' => 'Informasi kehadiran & status pribadi selalu terpantau.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Ajukan Izin, Cuti, Lembur, atau Pinjaman',
                        'menu'   => 'Portal Karyawan → Portal Karyawan',
                        'slug'   => 'portal-karyawan-page',
                        'detail' => 'Buka Portal Karyawan untuk mengisi formulir permohonan Cuti, Izin/Sakit, Lembur, atau Pinjaman tanpa perlu kertas manual.',
                        'output' => 'Pengajuan langsung diteruskan ke halaman Approval HRD.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Unduh / Lihat Rincian Slip Gaji',
                        'menu'   => 'Portal Karyawan → Portal Karyawan (Tab Slip Gaji)',
                        'slug'   => 'portal-karyawan-page',
                        'detail' => 'Setelah HRD memfinalisasi penggajian, detail penghasilan dan potongan bulanan dapat dicek secara privat dari akun masing-masing.',
                        'output' => 'Transparansi rincian gaji per periode.',
                    ],
                ],
                'rules'       => [
                    'Setiap pengguna hanya dapat melihat data absensi, cuti, pinjaman, dan slip gaji milik akunnya sendiri.',
                ],
            ],

            'direktur' => [
                'key'         => 'direktur',
                'name'        => 'Direktur, Executive & Manajemen Akses',
                'short'       => 'Direktur / Admin',
                'role_badge'  => 'Role: direktur / super_admin',
                'summary'     => 'Memantau kinerja operasional, keuangan, dan SDM secara menyeluruh dari Dashboard Executive & seluruh laporan, serta mengatur akun pengguna dan hak akses role (khusus Super Admin).',
                'handoff_in'  => 'Rekap real-time seluruh modul (Marketing, Purchasing, Produksi, Warehouse, Finance, HRD).',
                'handoff_out' => 'Arahan persetujuan strategis NPB/pengeluaran besar & tata kelola hak akses sistem.',
                'steps'       => [
                    [
                        'no'     => 1,
                        'title'  => 'Pantau KPI Lintas Divisi di Dashboard Executive',
                        'menu'   => 'Dashboard',
                        'slug'   => 'adaptive-dashboard',
                        'detail' => 'Cek posisi Saldo Kas & Bank real-time, Piutang AR, antrean NPB menunggu review, total SPK aktif, serta grafik penjualan & pembelian.',
                        'output' => 'Gambaran cepat kesehatan kas & operasional harian.',
                    ],
                    [
                        'no'     => 2,
                        'title'  => 'Tinjau Laporan Keuangan & Operasional',
                        'menu'   => 'Report → Report Finance / PO vs PB / Report Produksi',
                        'slug'   => 'laporan-laba-rugi',
                        'detail' => 'Evaluasi Laporan Laba Rugi (Global & per Mesin), Neraca Keuangan, serta Laporan Hutang & Piutang dengan fitur Preview/Download PDF.',
                        'output' => 'Analisa profitabilitas & arus kas perusahaan.',
                    ],
                    [
                        'no'     => 3,
                        'title'  => 'Review Pengajuan Biaya (NPB) & Cuti HRD',
                        'menu'   => 'Finance → NPB / HRD → Dashboard HRD',
                        'slug'   => 'npb-requests',
                        'detail' => 'Tinjau kebutuhan pendanaan operasional besar di modul NPB maupun rekap kehadiran SDM di Dashboard HRD.',
                        'output' => 'Kontrol anggaran & kedisiplinan tim.',
                    ],
                    [
                        'no'     => 4,
                        'title'  => 'Kelola Pengguna & Hak Akses Role (Khusus Super Admin)',
                        'menu'   => 'Manajemen Akses → Pengguna / Peran & Hak Akses',
                        'slug'   => 'users',
                        'detail' => 'Buat akun baru, tetapkan role divisi sesuai tugas, atau perbarui profil karyawan (sinkronisasi nama user <-> karyawan aktif otomatis).',
                        'output' => 'Akses user aman sesuai pemisahan tugas tiap divisi.',
                    ],
                ],
                'rules'       => [
                    'Role `direktur` bersifat monitoring/read-only agar laporan aman dari perubahan tidak disengaja.',
                    'Pastikan setiap staf hanya diberi role divisi yang sesuai + base role `karyawan` untuk akses Portal Karyawan.',
                ],
            ],
        ];
    }
}
