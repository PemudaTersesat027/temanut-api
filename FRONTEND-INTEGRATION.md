# Integrasi frontend TemanUT API V1

Dokumen ini menjelaskan perilaku backend yang tersedia saat ini. Untuk daftar
endpoint mesin-terbaca lihat `openapi.yaml`; kontrak produk lengkap berada di
`../teman-ut/docs/api-contract.md`. Frontend tidak diubah oleh pekerjaan ini.

**Status:** integrasi dapat dimulai per fitur, tetapi belum dinyatakan siap
produksi. Lihat bagian batasan sebelum mengaktifkan fitur untuk pengguna.

## Koneksi dan sesi

- Base path: `/api/v1`; gunakan HTTPS di production dan `Accept: application/json`.
- Selain register, login, forgot/reset password dan health, semua endpoint wajib
  `Authorization: Bearer <token>`. Tidak ada guest mode atau refresh token.
- Register mengembalikan `data.user`, **bukan** token. Setelah itu panggil
  login dengan `{ "login": "username-or-email", "password": "...", "device_name": "..." }`.
- Login mengembalikan `data.token`, `data.token_type`, `data.expires_at` dan
  `data.user`. Simpan token di penyimpanan aman platform; jangan log token.
  Saat `401`, hapus sesi dan minta login ulang. Logout mencabut token aktif.
- Forgot password menerima `{email}` dan selalu mengembalikan pesan generik.
  Reset menerima `{email,token,password,password_confirmation}` dan juga
  merespons generik: respons `200` tidak membuktikan token benar atau password
  berubah. URL reset harus dikonfigurasi operator backend.

Sukses berbentuk `{ "data": ..., "meta": {} }`. Error berbentuk
`{ "message": "...", "code": "VALIDATION_ERROR", "errors": null, "request_id": "req_..." }`.
Gunakan `request_id` saat melapor masalah. `errors` dapat berisi daftar error
per field; `429` menyertakan `Retry-After`. Jangan tampilkan detail internal
atau menganggap setiap `404` membuktikan resource tidak ada: resource privat
juga disamarkan.

Semua ID adalah string opaque; jangan parse atau membandingkan urutan ID.
Timestamp adalah ISO 8601 UTC. Untuk koleksi gunakan `limit` 1–50 (default 20)
dan kirim kembali `meta.next_cursor` saat `meta.has_more=true`. Cursor terikat
viewer dan filter; buang cursor ketika filter berubah. Beberapa daftar bersifat
dinamis: item yang dihapus, dimoderasi atau berubah izin dapat hilang saat
pengguna menelusuri halaman.

## Profil dan akun

| Method | Path | Keterangan |
| --- | --- | --- |
| GET/PATCH | `/me` | User sendiri; PATCH: `name`, `bio`, `study_program`, `cohort`, `location` |
| GET | `/users/{username}` | Profil; email user lain tidak disertakan |
| PUT/DELETE | `/users/{userId}/follow` | Idempotent; gunakan opaque **ID**, bukan username |
| GET | `/users/{username}/followers`, `/following` | Koleksi User |
| GET | `/users/suggestions` | Rekomendasi dengan `user` dan `reason` |

`account_type` hanya `student`, `developer`, `official` untuk akun manusia;
client tidak dapat menetapkannya. `followers_count`, `following_count`,
`posts_count`, dan `viewer_is_following` berasal dari server. `full_name` masih
disertakan sebagai kompatibilitas lama; gunakan `name` untuk integrasi baru.
Suggestions menggunakan alasan program studi sama, grup bersama, pengikut
bersama, atau akun resmi/developer.

## Feed dan post

- `GET /feed?filter=for_you|latest|following|groups&limit=20&cursor=...`.
  `group_id` hanya dapat dipakai bersama `filter=groups`. `for_you` saat ini
  memakai urutan kronologis, bukan skor personalisasi. Akun developer/official
  tetap melewati seluruh halaman `for_you`, `latest`, `following`, tetapi
  tidak melewati privacy atau moderasi.
- `GET /posts` menyediakan daftar dengan aturan filter dan pagination yang
  sama; cursor-nya tidak dapat dipertukarkan dengan cursor `/feed`.
- `POST /posts` menerima:

```json
{
  "body": "Materi yang ingin dibahas",
  "kind": "general",
  "category": "general",
  "visibility": "public",
  "group_id": null,
  "attachment_ids": [],
  "poll": null
}
```

`body` wajib nonkosong, maksimum 500 karakter. `kind`: `general`, `question`,
`achievement`, `resource`, `poll`; `category`: `general`, `discussion`,
`achievement`, `material`, `information`, `community_news`; `visibility`:
`public`, `followers`, `group`. `group_id` wajib hanya untuk `group`, dan
pengirim harus anggota aktif. `kind=poll` memerlukan
`poll: {question, options: ["A","B"], closes_at?}`; 2–6 opsi. Jenis lain
tidak boleh mengirim poll non-null.

Sukses create `201` mengembalikan `data.post`. Detail/update/delete:
`GET/PATCH/DELETE /posts/{postId}`; PATCH hanya `body`, `category`,
`visibility`, dan visibilitas post grup tidak dapat diubah. DELETE mengembalikan
`data.deleted`. ID author, moderation, counters, timestamps dan viewer flags
ditentukan server; nilai yang dikirim client tidak dipakai.

- Like: `PUT/DELETE /posts/{postId}/like` → `viewer_has_liked`, `likes_count`.
- Bookmark: `PUT/DELETE /posts/{postId}/bookmark` → `viewer_has_saved`.
- Vote: `PUT /posts/{postId}/poll-vote` dengan `{option_id}` → `data.poll`.
  Satu vote aktif per user; mengganti pilihan diperbolehkan. Vote ditolak setelah
  `closes_at`.
- Share: `POST /posts/{postId}/share` dengan `{"target":"copy_link"}`.
  `share_url` saat ini adalah URL **API** post yang tetap memerlukan Bearer,
  bukan universal/deep link frontend; atur routing aplikasi secara terpisah.
- Komentar: `GET/POST /posts/{postId}/comments`, body POST `{body,parent_id?}`.
  `PATCH/DELETE /comments/{commentId}` dan `PUT/DELETE /comments/{commentId}/like`.
  `parent_id` harus berasal dari post yang sama.

## Grup dan diskusi

- `GET /groups?scope=joined|discover&category=&q=`; discover hanya menampilkan
  grup publik. `POST /groups`: `{name,description?,category,privacy}`.
  Category: `study_program`, `course`, `cohort`, `interest`, `general`;
  privacy: `public`, `private`.
- `GET/PATCH/DELETE /groups/{groupId}`: update oleh owner/admin, delete
  mengarsipkan grup dan hanya owner. Arsip menutup akses ke post dan media grup.
- `PUT /groups/{groupId}/membership`: join grup publik atau request grup
  privat (`202`, `request_status=pending`). ID grup privat harus diketahui
  melalui kanal tepercaya; detail dan daftar tetap disamarkan untuk nonanggota.
  `DELETE` membatalkan/meninggalkan membership; owner tidak bisa keluar.
- `GET /groups/{groupId}/members`, `/posts`; anggota aktif diperlukan untuk
  membaca post grup, termasuk grup publik. `GET /groups/{groupId}/requests`
  serta `PUT /groups/{groupId}/requests/{userId}` untuk owner/admin.
  Owner dapat `PUT /groups/{groupId}/members/{userId}/role` dengan
  `{"role":"admin"}` atau `{"role":"member"}`.
- Avatar/cover grup: upload gambar milik sendiri, lalu PATCH grup memakai
  `avatar_attachment_id` atau `cover_attachment_id`; `null` melepasnya.
- `GET /discussions?sort=latest|popular|unanswered&category=&q=`;
  `POST /discussions` memakai `{title,body,category,visibility,group_id?}`.
  `GET /discussions/{id}` mengembalikan `data.discussion`, halaman pertama
  `data.answers` dan pagination di `meta`.
  `GET/POST /discussions/{id}/answers` memakai `{body,parent_id?}`;
  `PUT /discussions/{id}/best-answer` memakai `{answer_id}`. Saat ini hanya
  author diskusi yang dapat memilih jawaban utama.
- `GET /search?q=...&type=users|posts|groups|discussions` selalu terautentikasi
  dan hanya mengembalikan resource yang dapat dilihat viewer.

## Pesan dan notifikasi

- `GET/POST /conversations`; POST direct `{participant_id}`. Pasangan yang sama
  menghasilkan conversation yang sama (`201` baru, `200` sudah ada).
- `POST /groups/{groupId}/conversation` membuat/mengambil percakapan grup;
  hanya anggota aktif yang dapat mengaksesnya.
- `GET/POST /conversations/{id}/messages`: POST `{body,attachment_ids:[]}`.
  `PUT /conversations/{id}/read` menerima `{through_message_id?}` dan tidak
  memundurkan posisi baca. Pesan diurutkan terbaru dahulu; `status` adalah
  `sent` atau `read`, tidak ada realtime delivery/WebSocket di V1.
- `GET /notifications?type=...` menyertakan `meta.unread_count`.
  `GET /notifications/unread-count`, `PUT /notifications/{id}/read`, dan
  `PUT /notifications/read-all` hanya mengakses notifikasi milik token.
  Implementasi saat ini menghasilkan notifikasi untuk follow, like post,
  komentar, jawaban diskusi, permintaan bergabung, pesan, dan hasil AI.

## Upload

`POST /uploads` memakai `multipart/form-data` dengan field `file`. Jangan set
header `Content-Type` secara manual ketika mengirim `FormData`: browser harus
mengisi boundary. Default backend menerima JPEG, PNG, WebP dan PDF, maksimum
10 MiB per file dan kuota 100 MiB per user; operator dapat mengubah batas.
Backend memeriksa isi file dan ekstensi. Upload yang tidak valid dapat
menghasilkan `413`, `415`, atau `422`.

`data.attachment` berisi `id`, `name`, `mime_type`, `size_bytes`, `url`,
`thumbnail_url`, `uploaded_by`, `created_at`. URL adalah endpoint privat
`/uploads/{id}/file` dan **memerlukan Bearer**: untuk preview gunakan `fetch`
dengan token, lalu buat object URL dari Blob di frontend dan revoke setelah
dipakai. Jangan simpan object URL tersebut ke API. Attachment harus milik
pengunggah dan belum terpasang pada resource lain. Akses file mengikuti izin
post, grup atau conversation induk.

## TemanUT AI

Mention token `@teman-ut` pada post baru membuat paling banyak satu job. URL
dan teks yang hanya mengandung substring bukan mention. `201` tetap mengembalikan
post dan `data.ai_reply` dengan status `queued` atau `failed` bila kuota habis.
Poll `GET /posts/{postId}/ai-reply`: `queued`, `processing`, `completed`,
`failed`. Jawaban final adalah komentar dengan `author.account_type: "ai"` dan
`source: "ai_assistant"`. Menambah mention melalui edit tidak memicu job.
Jika mention dihapus sebelum worker berjalan, atau isi post berubah selama
pemrosesan, job gagal tanpa menerbitkan jawaban yang sudah tidak sesuai.

Worker memanggil provider dari backend, melakukan pemeriksaan moderasi input
dan output, dan menyimpan usage secara privat. Pengguna harus mengetahui bahwa
isi post yang menyebut AI, termasuk pada grup privat, dikirim ke provider.
Tanpa API key/worker yang dikonfigurasi, job tidak akan menghasilkan jawaban
aktif; frontend harus menangani state gagal. Jangan pernah mengirim API key,
prompt sistem atau identitas AI dari frontend.

## Learning dan agenda

- `GET /courses?scope=enrolled`, `GET /courses/{id}`,
  `/courses/{id}/tasks`, `/courses/{id}/materials`: hanya course yang diikuti.
  Detail course memaginasi `data.modules` melalui `meta.next_cursor`. Data
  dikelola backend, bukan integrasi LMS/katalog resmi UT.
- `GET/POST /notes`; `PATCH/DELETE /notes/{id}`. Create `{course_id?,title,body}`;
  course opsional harus merupakan course yang diikuti.
- `GET/POST /agenda`; `PATCH/DELETE /agenda/{id}`. Create
  `{title,type,starts_at,ends_at?,notes?,course_id?}` dengan type `study`,
  `deadline`, `personal`. Rentang GET `from` inklusif, `to` eksklusif,
  berdasarkan `starts_at`; waktu harus ISO 8601 dengan timezone.
- `POST /reports` memakai `{target_type,target_id,reason,details?}` untuk
  `post`, `comment`, `user`, `group`. Resource target harus dapat diakses;
  laporan duplikat menghasilkan `409`. Status moderasi internal tidak disajikan.

## Batasan yang masih perlu ditangani

- Pemindaian malware, thumbnail, pembersihan orphan file dan DOC/DOCX belum ada.
- Notifikasi `group_invite` belum dihasilkan karena alur undangan belum ada;
  tidak ada push/WebSocket. Tidak ada fitur block terpisah.
- Laporan tersimpan untuk review; kontrol karantina CLI saat ini hanya untuk
  post, bukan moderasi comment/user/group atau sistem triase lengkap.
- Cursor `popular` mengikuti jumlah jawaban saat ini; perubahan ranking selama
  pagination dapat menggeser item. Perubahan izin selalu didahulukan.
- Email reset perlu transport dan URL frontend nyata; hasil `200` generik.
- AI memerlukan kredensial, worker dan validasi kebijakan privacy/retensi
  produksi. Test memakai fake; panggilan OpenAI live belum diverifikasi.
  Retry menjamin tidak ada komentar duplikat, tetapi tidak menjamin provider
  tidak menagih permintaan ulang setelah timeout.
- Infrastruktur database target, concurrency multi-worker, penyimpanan cloud,
  email delivery dan pemeriksaan keamanan independen belum diverifikasi.
- Peserta conversation grup saat ini dikirim sebagai array penuh; grup besar
  memerlukan batas dan pengujian beban sebelum production.
- Beberapa response action di `openapi.yaml` masih memakai schema object
  generik; gunakan contoh dan rincian perilaku di dokumen ini.
