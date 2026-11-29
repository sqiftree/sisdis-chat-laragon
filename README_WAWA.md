# Modul UI — Bagian Wawa

## Daftar File

- `app/public/login.php` — Form Masuk (username/email + password) dan Daftar. Kalau sudah login, langsung ke chat.
- `app/public/chat.php` — Daftar kontak di kiri, percakapan di kanan. Polling HTTP tiap 2,5 detik, badge pesan belum dibaca, scroll ke atas untuk riwayat lama.
- `app/public/profile.php` — Profil pribadi (anti-IDOR), ubah nama/password, tombol **Backup Sekarang**, tabel riwayat `backup_logs`, dan panel **Pemulihan Database** (khusus admin, konfirmasi 2 langkah).
- `app/public/status.php` — Status Sistem: waktu Cloud DB, jam perangkat, selisih, latensi, backup terakhir.
- `app/api/backup_restore.php` — Endpoint admin: daftar file & restore, diteruskan ke PC backup.
- `app/public/assets/app.js` — Helper `fetch` (cookie sesi + header `X-CSRF-Token`), format waktu UTC → WIB, toast.
- `app/public/assets/app.css` — Tampilan ala WhatsApp.
- `app/public/index.php` — Diarahkan ke `login.php` (Status Sistem tetap di `status.php`).

## Poin Sistem Terdistribusi di UI

1. **App server sendiri-sendiri:** header menampilkan `server: <node_name>`, dan tiap gelembung chat menampilkan `origin_node` pengirim.
2. **Waktu dari cloud:** jam pesan diambil dari `created_at_utc` (Cloud DB), bukan dari jam laptop. Arahkan kursor ke jam pesan untuk melihat waktu lengkapnya.
3. **Privasi:** isi pesan dirender dengan `textContent` sehingga aman dari XSS. Data profil hanya diambil dari `me.php` milik sendiri.
4. **Backup lewat HTTP:** tombol mengirim permintaan ke app server, lalu app server meneruskannya ke PC backup. Status `success`/`failed` tampil di tabel.

## Skenario Live Demo (±7 menit)

1. Tampilkan slide arsitektur: WhatsApp asli vs versi kelompok + Backup Storage.
2. Laura, Giska, dan Wawa membuka `http://localhost/sisdis-wa-arch/app/public/` di laptop masing-masing, lalu login. Tunjukkan label `server: laptop-…` yang berbeda.
3. Kirim pesan silang. Pesan muncul dalam 2–3 detik dengan `origin_node` laptop pengirim. Tunjukkan baris baru di tabel `messages` Cloud DB (Yashif).
4. Ubah jam salah satu laptop. Halaman **Status** menunjukkan selisihnya, tapi jam pesan baru tetap mengikuti Cloud DB.
5. Buka `chat.php?with=<id laura>` dari akun Wawa. Percakapan Giska–Laura tidak muncul. Buka `api/profile.php?user_id=<id lain>` → 403.
6. Buka **Profil & Backup** → **Backup Sekarang**. Status `success` + nama file `.sql` muncul. Tunjukkan file di PC backup (Wantech).
7. Matikan Apache di PC backup lalu backup lagi. Status `failed` tercatat beserta alasannya.
8. Restore: kosongkan tabel `messages` di Cloud DB → login sebagai `wantech`/`yashif` (admin) → **Profil & Backup → Pemulihan Database** → pilih file → **Restore** → ketik `RESTORE`. Buka chat lagi, pesan kembali.
