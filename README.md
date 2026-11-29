# Mini Chat Sistem Terdistribusi

Chat ala WhatsApp: tiap anggota menjalankan app server sendiri (Laragon), semua terhubung ke satu Cloud DB (TiDB), dan ada Backup Storage di PC anggota. Komunikasi memakai HTTP dan waktu sistem mengikuti Cloud DB.

| Bagian | Isi | Dokumen |
|---|---|---|
| Laura | Login/register/logout, sesi, anti-IDOR | [README_LAURA](README_LAURA.md) |
| Giska | API kontak, pesan (polling), permintaan backup | [README_GISKA](README_GISKA.md) |
| Wawa | UI login, chat, profil & backup, restore admin, status | [README_WAWA](README_WAWA.md) |
| Yashif | Cloud DB TiDB, schema, seed, migrasi | [README_YASHIF](README_YASHIF.md) |
| Wantech | Backup Storage (`backup-service/`) | [README_WANTECH](README_WANTECH.md) |

Halaman utama: `app/public/` → login → chat. Akun seed: `laura`, `giska`, `wawa`, `yashif` (admin), `wantech` (admin), `ayu`, `bima`, `citra`, dengan password `sisdis123`.

## Jalankan di Laragon

1. Tempatkan proyek di `C:\laragon\www\sisdis-wa-arch` dan aktifkan Apache, MySQL serta ekstensi PHP `pdo_mysql` dan `openssl`.
2. Buat database `sisdis_dev` dengan charset `utf8mb4`. Pilih database tersebut di HeidiSQL, lalu jalankan `database/schema.sql` dan `database/seed.sql` secara berurutan.
3. Salin `app/config/config.example.php` menjadi `app/config/config.local.php` pada tiap laptop. Isi konfigurasi database, nama node dan base URL. Untuk cloud, isi host provider dan `ssl_ca` dengan path sertifikat CA. Setiap laptop harus menunjuk ke database yang sama.
4. Buka [aplikasi](http://localhost/sisdis-wa-arch/app/public/) untuk login, atau [Status Sistem](http://localhost/sisdis-wa-arch/app/public/status.php) untuk cek koneksi DB, waktu cloud, selisih jam perangkat, dan backup terakhir.
5. Khusus Cloud DB TiDB yang sudah berisi data: jalankan sekali `database/migrations/001_tidb_auto_id_cache.sql` (lihat README_YASHIF).

Panduan instalasi dan jaringan tersedia di [Setup Laragon](SETUP_Laragon_Docker_WSL.md). Urutan pengembangan dan kriteria demo ada di [PRD](PRD_Sisdis_WhatsApp_Architecture.md).

## Sinkronisasi pada laptop pengembangan

Edit kode di `~/SISTER/TUBES`. Selama WSL aktif, timer pengguna memeriksa perubahan sekitar setiap lima detik dan menyalin kode aplikasi, schema, dan dokumen proyek ke `C:\laragon-sisdis\www\sisdis-wa-arch`. File aplikasi baru ikut tersalin sebelum commit. Penghapusan file yang sebelumnya disalin juga diterapkan. Konfigurasi lokal, sertifikat dan backup dikelola terpisah di tiap lingkungan.

Untuk memasang ulang timer dari root repo pada laptop ini:

```bash
mkdir -p ~/.config/systemd/user
cp scripts/systemd/sisdis-laragon-sync.* ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user enable --now sisdis-laragon-sync.timer
```

Jalankan `scripts/sync-laragon.sh` untuk sinkronisasi langsung. Cek hasil terakhir dengan `systemctl --user status sisdis-laragon-sync.service`. Jalankan Laragon (`C:\laragon-sisdis\laragon.exe` → **Start All**), lalu buka [Status Sistem lokal](http://localhost:8080/sisdis-wa-arch/app/public/status.php). Commit dan push ke GitHub dilakukan terpisah.
