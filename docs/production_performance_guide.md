# Panduan Optimasi Performa Production VPS — TTC ERP

Dokumen ini merangkum arsitektur optimasi kode yang sudah ditanam di aplikasi serta rekomendasi konfigurasi server VPS CloudPanel (`admin.ttcgroup.io`) agar TTC ERP tetap cepat dan stabil saat dipakai banyak divisi secara bersamaan.

---

## 1. Optimasi Arsitektur yang Sudah Aktif di Kode

1. **Zero Background Polling Storm (Hemat >90% Load Idle):**
   - Seluruh 8 widget dashboard & chart (`StatsOverview`, `OrderOperationsOverview`, `StatistikPenjualanChart`, `StatistikPembelianChart`, `PemasukanChart`, `PengeluaranChart`, `PracetakStageChart`, `PracetakStockChart`) sudah mematikan default polling 5 detik Filament (`$pollingInterval = null`).
   - Polling notifikasi lonceng di `AdminPanelProvider` dinaikkan dari `30s` menjadi `90s`.
   - Mode Filament SPA aktif (`->spa()`) untuk perpindahan antar halaman tanpa full reload.

2. **Versioned Cache-Aside & Event-Driven Invalidation (`AppCache`):**
   - Navigation badges (TTL 60s), Data Master COA/Supplier/Payroll (TTL 1 jam), KPI & Chart Dashboard (TTL 3 menit), Dashboard per Role (TTL 90s), dan Ringkasan ESS Karyawan (TTL 60s) dicache otomatis dan langsung di-invalidate secara $O(1)$ saat transaksi baru disimpan.
   - Pengecekan `Schema::hasTable()` / `Schema::hasColumn()` di jalur hot-path diganti dengan `AppCache::hasTable()` / `AppCache::hasColumn()` sehingga tidak lagi menembak `information_schema` MySQL pada setiap request.

3. **30+ Composite Database Indexes + Query Sargable:**
   - Migrasi `2026_12_20_230000_add_production_performance_indexes.php` menambahkan index komposit pada `trans_kas_banks`, `trans_kas`, `inv_payments`, `po_bill_pays`, `operasional_pays`, `master_coas`, `sales_orders`, `purchase_orders`, `purchase_requests`, `penerimaan_barangs`, `surat_jalans`, `printings`, `diemakings`, `master_finishing`, `pracetak_processes`, `master_spk`, `karyawans`, `notifications`, dan `master_items`.
   - Seluruh query filter tahun/bulan/tanggal di chart, dashboard, dan ESS sudah memakai rentang `BETWEEN` sargable (tidak lagi `whereYear()` / `whereDate()` yang mematikan B-Tree index).

4. **Eliminasi N+1 Query & Heavy `mount()`:**
   - 20+ Filament Resource operasional utama sudah dilengkapi `getEloquentQuery()->with(...)`.
   - `ListFinishGoodStocks::mount()` tidak lagi menjalankan full-table `syncExistingStock()` setiap kali halaman dibuka (tetap tersedia via tombol header manual).
   - `PackagingResource` mememoisasi query SPK sehingga 5 placeholder form hanya mengeksekusi 1 query.

5. **Observabilitas & Proteksi Production (`AppServiceProvider`):**
   - `URL::forceScheme('https')` aktif otomatis saat `APP_ENV=production` dan `APP_URL=https://...`.
   - Slow-query logger otomatis mencatat query SQL $> 1.500\text{ ms}$ ke `storage/logs/laravel.log`.

---

## 2. Konfigurasi Wajib di VPS CloudPanel (High-Impact)

### A. Aktifkan Redis untuk Cache, Session, & Shield Permission
Jika `.env` di VPS masih memakai `CACHE_DRIVER=file` dan `SESSION_DRIVER=file`, I/O disk akan menjadi bottleneck saat banyak staff login bersamaan.

1. Pastikan Redis & ekstensi PHP Redis terpasang di VPS:
   ```bash
   sudo apt update && sudo apt install -y redis-server php8.2-redis
   sudo systemctl enable --now redis-server
   redis-cli ping   # harus menjawab: PONG
   ```
2. Update `.env` di `/home/ttcgroup-admin/htdocs/admin.ttcgroup.io/.env` mengikuti template `.env.vps.example`:
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   CACHE_DRIVER=redis
   SESSION_DRIVER=redis
   SESSION_CONNECTION=session
   QUEUE_CONNECTION=redis
   REDIS_CLIENT=phpredis
   REDIS_DB=0
   REDIS_CACHE_DB=1
   REDIS_SESSION_DB=2
   ```
   *(3 logical DB Redis terpisah menjamin `php artisan cache:clear` **tidak** menendang keluar session user yang sedang login.)*

### B. Tuning PHP-FPM & OPcache (CloudPanel -> Site -> PHP Settings)
Tambahkan di **PHP Additional Configuration** CloudPanel:
```ini
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0
opcache.revalidate_freq=0
opcache.jit=tracing
opcache.jit_buffer_size=64M
realpath_cache_size=4096K
realpath_cache_ttl=600
memory_limit=512M
```
*(Catatan: karena `opcache.validate_timestamps=0`, selalu reload PHP-FPM setelah deploy kode baru agar OPcache langsung membaca file terbaru: `sudo systemctl reload php8.2-fpm`.)*

### C. Tuning MySQL 8 (`/etc/mysql/mysql.conf.d/mysqld.cnf`)
Untuk VPS 4–8 GB RAM:
```ini
[mysqld]
innodb_buffer_pool_size = 1G   # 40-50% RAM VPS jika DB di server yang sama
innodb_log_file_size = 256M
innodb_flush_log_at_trx_commit = 2
tmp_table_size = 64M
max_heap_table_size = 64M
slow_query_log = 1
long_query_time = 1.5
```

### D. Perintah Deploy 1-Baris di VPS
Setiap kali selesai push ke `main`, jalankan di VPS:
```bash
cd /home/ttcgroup-admin/htdocs/admin.ttcgroup.io && bash deploy-production.sh
```
Atau manual:
```bash
php artisan migrate --force
php artisan ttc:optimize --clear
```
