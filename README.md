# TemanUT API

Laravel API V1 untuk TemanUT. Kontrak produk berada di
`../teman-ut/docs/api-contract.md`; `openapi.yaml` mendokumentasikan route yang
tersedia. Panduan frontend dan batasan aktual ada di `FRONTEND-INTEGRATION.md`.
Integrasi dapat dimulai per fitur, tetapi kesiapan produksi belum diverifikasi.

## Menjalankan lokal

1. Jalankan `composer install`, salin `.env.example` ke `.env`, dan jalankan
   `php artisan key:generate`.
2. Konfigurasikan database. Contoh menggunakan SQLite; buat file
   `database/database.sqlite` jika belum ada, lalu jalankan
   `php artisan migrate --no-interaction`.
3. Jalankan `php artisan serve` dan gunakan `Accept: application/json`.
   Token login dikirim sebagai `Authorization: Bearer <token>`.
4. Jalankan pengujian dengan `php artisan test --compact`. Pengujian memakai
   SQLite in-memory dan tidak memerlukan database pengembangan.

Migration menambahkan opaque public ID pada pengguna lama tanpa mengganti
primary key internal. Sebelum migration pada database berisi data, buat
backup, hentikan penulis versi lama, dan uji pada salinan database. Backfill
berjalan dalam batch; rollback skema menghapus kolom baru dan data profilnya.
Untuk produksi gunakan forward-fix setelah mengevaluasi dampak, bukan rollback
otomatis.

## Konfigurasi

- `DB_CONNECTION` dan variabel `DB_*`: koneksi database. Contoh menggunakan SQLite.
- `API_TOKEN_TTL_MINUTES`: masa berlaku token; default 1440 menit. Token lama
  juga dibatasi berdasarkan waktu pembuatannya. Tidak ada refresh token.
- Login saat ini tidak mewajibkan verifikasi email. Tetapkan `APP_DEBUG=false`
  dan HTTPS di production; kebijakan verifikasi email memerlukan keputusan produk.
- `PASSWORD_RESET_URL`: URL aplikasi klien untuk membuka reset password; wajib
  disetel agar forgot-password tersedia dan wajib HTTPS di production. Email
  dan token dikirim sebagai query parameter. Klien harus menjaga kerahasiaan
  URL tersebut, termasuk pada log, analytics, dan referrer.
- `MAIL_*`: atur transport email nyata sebelum mengaktifkan reset password.
  `MAIL_MAILER=log` hanya untuk pengembangan dan dapat mencatat link reset yang
  sensitif; jangan gunakan di production.
- `QUEUE_CONNECTION` dan `CACHE_STORE`: contoh menggunakan driver database.
  AI memakai koneksi queue `temanut-ai` pada database aplikasi yang sama agar
  pembuatan post dan job atomik. Jalankan worker:
  `php artisan queue:work temanut-ai --queue=temanut-ai --timeout=65`.
  `CACHE_STORE` harus mendukung atomic lock bersama antar-worker.
- `UPLOAD_DISK`, `UPLOAD_MAX_KB`, `UPLOAD_QUOTA_BYTES`: gunakan disk privat.
  URL file adalah endpoint API dengan Bearer, bukan signed URL publik.
  Malware scanning, thumbnail dan orphan cleanup belum tersedia.
- `OPENAI_API_KEY`, `OPENAI_MODEL`, `AI_USER_DAILY_LIMIT`,
  `AI_GLOBAL_DAILY_LIMIT`, `AI_MAX_OUTPUT_TOKENS`: konfigurasi backend AI.
  Tanpa key worker akan gagal secara aman; provider live belum diverifikasi.
  Biaya estimasi hanya disimpan bila `AI_INPUT_COST_PER_MILLION` dan
  `AI_OUTPUT_COST_PER_MILLION` dikonfigurasi. Jangan letakkan key di frontend.
- Tidak ada scheduler aplikasi yang wajib diaktifkan saat ini.

Provisioning hanya boleh dijalankan oleh operator tepercaya melalui CLI:

```bash
php artisan temanut:account-type USERNAME official
php artisan temanut:course CODE "Course name" --enroll=USERNAME
php artisan temanut:course-item CODE material "Title" --body="Content"
php artisan temanut:moderate-post POST_ID quarantined
```

Course adalah data yang dikelola backend, bukan katalog atau integrasi resmi UT.
Perintah moderasi adalah kontrol CLI sederhana; log aplikasi bukan audit trail
operator yang lengkap.

## Batasan dan asumsi saat ini

- Profil, follow dan suggestions memerlukan Bearer token meskipun sebagian
  teks kontrak awal menyebut akses anonim. `PATCH /api/v1/me` adalah endpoint
  sementara untuk perubahan profil karena kontrak belum menetapkan path-nya.
- Suggestions mencakup program studi sama, grup bersama, pengikut bersama,
  dan akun developer/official; akun yang sudah diikuti dikecualikan.
- `full_name` masih disertakan untuk kompatibilitas client lama di samping
  `name`. `posts_count` dihitung dari post yang dapat dilihat viewer.
- Upload menerima JPEG, PNG, WebP, PDF; malware scanning, thumbnail dan
  pembersihan orphan belum tersedia. Tidak ada blokir pengguna atau undangan grup.
- Tidak ada WebSocket/push. Cursor popular discussion dapat bergeser saat
  jumlah jawaban berubah. Tes memakai SQLite; database dan concurrency
  produksi, email, object storage, dan provider live belum diverifikasi.
- AI memeriksa moderasi input/output dengan provider tetapi kebijakan PII,
  retensi data dan disclosure tetap memerlukan persetujuan sebelum produksi.
- Frontend yang diaudit masih membatasi daftar endpoint yang dapat dipanggil;
  integrasi frontend memerlukan perubahan terpisah.
