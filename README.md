# Gianyar Planner

Aplikasi perencanaan wisata & penyewaan travel gear Kabupaten Gianyar, Bali.

Stack: Laravel 13, Vite, Tailwind CSS 4, MySQL/MariaDB, Midtrans Sandbox.

## Prasyarat

- PHP 8.3+ (paling mudah lewat XAMPP)
- Composer
- Node.js 26.x — [Download](https://nodejs.org/en/download)
- Git — [Download](https://github.com/git-for-windows/git/releases/download/v2.56.1.windows.1/Git-2.56.1-64-bit.exe)
- MySQL/MariaDB (sudah termasuk di XAMPP)

## Langkah Instalasi

1. Clone repo, lalu masuk ke foldernya:

   ```bash
   git clone https://github.com/MadeAriya/gianyar-planner
   cd gianyar-planner
   ```

2. Minta file `.env` ke ketua kelompok (via WA), lalu taruh di folder project.

   Pastikan bagian database sesuai XAMPP:

   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=gianyar_planner
   DB_USERNAME=root
   DB_PASSWORD=
   ```

3. Install dependency PHP:

   ```bash
   composer install
   ```

4. Generate application key:

   ```bash
   php artisan key:generate
   ```

5. Buat database lewat phpMyAdmin (`http://localhost/phpmyadmin`) atau terminal MySQL:

   ```sql
   CREATE DATABASE gianyar_planner CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE gianyar_planner_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

   - `gianyar_planner` dipakai aplikasi.
   - `gianyar_planner_test` dipakai automated test. Isinya **dihapus setiap kali test jalan**, jangan pakai untuk data penting.

6. Migrasi database sekaligus isi data awal (akun demo, destinasi, kategori gear):

   ```bash
   php artisan migrate --seed
   ```

7. Install dependency frontend dan build asset:

   ```bash
   npm install
   npm run build
   ```

8. Jalankan aplikasi:

   ```bash
   php artisan serve
   ```

   Buka link yang muncul (biasanya `http://127.0.0.1:8000`).

> Jika tampilan tidak berubah atau muncul error "Unable to locate file in Vite manifest", jalankan `npm run build` lagi. Saat sedang ngoding, pakai `npm run dev` agar asset otomatis ter-reload.

## Akun Demo

Semua akun memakai password: `password123`

| Role | Email |
|---|---|
| Super Admin | admin@gianyarplanner.test |
| Wisatawan | wisatawan@gianyarplanner.test |
| Tour Guide | guide@gianyarplanner.test |
| Mitra Gear | mitra@gianyarplanner.test |

## Menjalankan Test

Pastikan database `gianyar_planner_test` sudah dibuat (langkah 5), lalu:

```bash
php artisan test
```

Atau lewat Composer:

```bash
composer test
```

## Perintah Harian

| Perintah | Fungsi |
|---|---|
| `php artisan serve` | Jalankan server lokal |
| `npm run dev` | Hot reload asset frontend |
| `npm run build` | Build asset untuk demo/produksi |
| `php artisan test` | Jalankan seluruh test |
| `vendor/bin/pint --dirty` | Rapikan format kode PHP |
