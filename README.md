# Bisa Ngopi — Point of Sale

Aplikasi kasir berbasis Laravel 12, React, Vite, Tailwind CSS, dan MySQL. Antarmuka POS mengambil inspirasi dari contoh `kasir.jpg`: navigasi ringkas, katalog menu, serta keranjang dan pembayaran di panel kanan.

## Menjalankan di Laragon

Persyaratan: PHP 8.2+, MySQL, Composer, dan Node.js 20+.

1. Buat database MySQL bernama `project-kasir`.
2. Salin `.env.example` menjadi `.env`, lalu sesuaikan kredensial database.
3. Jalankan:

   ```sh
   composer install
   php artisan key:generate
   php artisan migrate --seed
   php artisan storage:link
   npm install
   npm run build
   php artisan serve --host=127.0.0.1 --port=8000
   ```

4. Buka `http://127.0.0.1:8000`.

Akun lokal awal: username `admin`, password `password`. Ganti password tersebut sebelum aplikasi digunakan di lingkungan bersama atau produksi. Untuk mode pengembangan dengan hot reload, jalankan `npm run dev` di terminal kedua.

Menu awal berasal dari katalog lama yang sudah ada di proyek. Skema lama tidak menyimpan HPP atau stok, jadi HPP diinisialisasi ke nol dan stok ke nol (bukan angka perkiraan). Admin dapat memperbarui katalog dan mencatat stok masuk melalui halaman **Produk**.

## Fitur yang sudah tersedia

- Login berbasis session dan endpoint token Sanctum.
- Role Super Admin, Admin, dan Kasir dengan permission middleware serta policy.
- Dashboard berbasis data transaksi dan stok aktual.
- POS responsif: kategori, pencarian nama/SKU/barcode, keranjang, diskon transaksi, pembayaran, dan cetak struk.
- Checkout atomik: harga dan stok diambil ulang dari database, stok dikunci saat transaksi, ledger diperbarui, dan idempotency key mencegah transaksi ganda.
- CRUD produk, validasi SKU/barcode unik, upload foto, filter/paginasi, dan penyesuaian stok ber-ledger.
- Migrasi untuk katalog, transaksi, role/permission, pelanggan, supplier, pembelian, refund, pengeluaran, pengaturan, notifikasi, dan audit log.
- Halaman PHP lama dipindahkan ke `storage/legacy` agar tidak lagi menjadi entry point aplikasi.

## Pengembangan berikutnya

Fondasi skema sudah mencakup modul lain, tetapi halaman dan alur lengkap untuk pelanggan/supplier, purchase order, refund, pengeluaran, laporan lanjutan, manajemen akun, pengaturan toko, serta notifikasi masih perlu dikerjakan dan diuji sebelum dianggap siap produksi.
