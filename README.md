# SECONDTECH

Marketplace barang elektronik second-hand berbasis web. Proyek kelompok mata kuliah (Laravel).

## Fitur

- **Pembeli:** daftar/login, katalog dengan pencarian dan filter, checkout (ekspedisi/COD), riwayat pembelian, konfirmasi barang diterima, rating dan ulasan.
- **Penjual:** kelola produk (tambah, ubah, sembunyikan, hapus, foto), pesanan masuk, proses pesanan, nomor resi, kesepakatan COD.
- **Admin (monitoring):** dashboard, kelola pengguna (aktif/nonaktif), moderasi produk beserta log aktivitas, pengaturan biaya layanan, laporan transaksi, verifikasi pembayaran.

## Kebutuhan Sistem

- PHP 8.3 atau lebih baru
- Composer 2
- SQLite (bawaan, paling mudah untuk presentasi) atau MySQL 8
- Node.js 22 LTS (atau lebih baru) dan npm
- Git

## Instalasi

```bash
git clone https://github.com/iraagustin889/secondtech.git
cd secondtech
composer install
cp .env.example .env        # Windows CMD: copy .env.example .env
php artisan key:generate
```

Untuk presentasi, gunakan SQLite bawaan (tidak perlu membuat database di aplikasi lain):

```bash
touch database/database.sqlite
```

Jika ingin menggunakan MySQL, buat database kosong bernama `secondtech`, lalu atur `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=secondtech
DB_USERNAME=root
DB_PASSWORD=
```

Lanjutkan:

```bash
npm install
php artisan migrate --seed
php artisan storage:link
```

### Ongkir resmi (RajaOngkir)

Checkout memakai API RajaOngkir langsung, bukan tarif simulasi. Buat API key di RajaOngkir/Komerce lalu isi file `.env` lokal setiap anggota tim (jangan commit key):

```dotenv
RAJAONGKIR_API_KEY=isi_api_key_milik_tim
RAJAONGKIR_DEFAULT_ORIGIN_ID=isi_id_lokasi_asal_penjual
RAJAONGKIR_COURIERS=jne:jnt:sicepat:pos
```

Tanpa `RAJAONGKIR_API_KEY`, pencarian lokasi dan tarif ekspedisi memang tidak dapat dijalankan. COD tetap dapat digunakan.

### Payment gateway (Midtrans Snap)

Pembayaran ekspedisi terhubung ke Midtrans Snap. Gunakan key **Sandbox** untuk tugas/presentasi:

```dotenv
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_SERVER_KEY=SB-Mid-server-...
MIDTRANS_CLIENT_KEY=SB-Mid-client-...
```

Di dashboard Midtrans, atur *Payment Notification URL* ke alamat publik HTTPS:

```text
https://domain-kamu.com/payments/midtrans/notification
```

Pada komputer lokal, gunakan tunnel HTTPS saat menguji webhook (misalnya ngrok). Jangan commit Server Key. Status pembayaran hanya diterima setelah signature webhook Midtrans tervalidasi.

Pengembalian dana QRIS yang disetujui admin akan diteruskan ke Refund API Midtrans.

Untuk mengulang dari awal (data lama dihapus):

```bash
php artisan migrate:fresh --seed
```

> Perhatian: perintah ini **menghapus seluruh isi database** `secondtech`, lalu membuatnya ulang beserta data contoh.

## Menjalankan Aplikasi

Buka dua terminal:

```bash
npm run dev
```

```bash
php artisan serve
```

Buka `http://127.0.0.1:8000`.

### Setelah teman menjalankan `git pull`

Jalankan perintah berikut sekali agar tabel fitur baru (foto refund, galeri produk, dan notifikasi chat) tersedia:

```bash
php artisan migrate
php artisan storage:link
npm run build
```

## Akun Demo

Dibuat otomatis oleh `php artisan migrate --seed`. Password semua akun: `password`.

| Peran | Email |
|---|---|
| Admin | admin@secondtech.test |
| Penjual | seller@secondtech.test |
| Pembeli | buyer@secondtech.test |

Seeder juga membuat kategori dan beberapa data pesanan contoh.

## Menjalankan Tes

Tes memakai SQLite in-memory (lihat `phpunit.xml`), jadi tidak menyentuh database lokal.

```bash
php artisan test
```

## Alur Kerja Tim

- Satu fitur = satu branch (`feature/...`), dibuat dari `main` terbaru.
- Merge ke `main` lewat Pull Request, sertakan `Refs #nomor`; PR terakhir sebuah issue memakai `Closes #nomor`.
- Daftar test case ada di [docs/test-cases.md](docs/test-cases.md).

## Tim

- Anggota 1: akun, produk, katalog
- Anggota 2: checkout, pembayaran, pengiriman, riwayat pesanan
- Anggota 3: admin, biaya layanan, laporan, ulasan, pengujian
