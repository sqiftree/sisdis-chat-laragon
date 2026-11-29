# Layanan Backup Storage (`backup-service`) — Bagian Wantech

Backup Storage adalah PC/desktop anggota (Laragon) yang menyimpan salinan Cloud Database (TiDB Cloud) di HDD lokal, tanpa Google Drive. Komunikasi dengan app server lewat **HTTP** dengan token rahasia.

```text
[App server tiap laptop]  app/api/backup_request.php   (tombol "Backup Sekarang")
        │  POST JSON + header X-Backup-Token
        ▼
[PC Backup]  backup-service/backup.php  ──► mysqldump (TLS) ──► C:/laragon/backup-sisdis/backup_YYYYMMDD_HHMMSS.sql
             backup-service/list.php    ──► daftar file .sql + 20 log terakhir
             backup-service/restore.php ──► mysql import (TLS) ──► Cloud DB pulih + catat log 'restore'
        ▲
[App server, admin]  app/api/backup_restore.php   (panel "Pemulihan Database" di Profil & Backup)
```

## Struktur

```text
backup-service/
├── _lib.php                    # helper bersama: config, token, koneksi, opsi mysqldump
├── backup.php                  # POST: buat file backup
├── list.php                    # GET : daftar file backup + log
├── restore.php                 # POST: pulihkan Cloud DB dari file
└── config/
    ├── config.example.php      # template (di-commit)
    ├── config.local.php        # kredensial asli (di-ignore Git)
    └── certs/ca.pem            # sertifikat TiDB (di-ignore Git)
```

## Setup di PC Backup

1. `git pull origin main`, repo berada di `C:\laragon\www\sisdis-wa-arch`.
2. Salin `backup-service\config\config.example.php` → `config.local.php`, lalu isi:
   - `mysqldump_path`, `mysql_cli_path` → `C:/laragon/bin/mysql/<versi>/bin/...exe` (MySQL 8 client).
   - `backup_dir` → folder **di luar** `www`, mis. `C:/laragon/backup-sisdis`.
   - `shared_secret` → string acak panjang. **Jangan ditulis di README/Git**, bagikan lewat chat privat.
   - blok `db` → kredensial TiDB dari Yashif + `ssl_ca` ke `config/certs/ca.pem`.
3. Pastikan ekstensi PHP `pdo_mysql`, `openssl` aktif dan fungsi `exec` tidak diblokir.
4. Buka akses jaringan (Tailscale disarankan, atau firewall port 80 profil Private).
5. Bagikan ke grup: `backup_service_url = http://<IP-PC-BACKUP>/sisdis-wa-arch/backup-service/backup.php` dan `shared_secret`. Setiap laptop mengisi keduanya di `app/config/config.local.php` (`backup_service_url`, `backup_token`).

## Kontrak HTTP

Semua endpoint wajib header `X-Backup-Token: <shared_secret>` (header lama `X-Shared-Secret` juga diterima). Balasan selalu `{"ok": true, "data": {...}}` atau `{"ok": false, "error": "..."}`.

| Endpoint | Method | Body | Data balasan |
|---|---|---|---|
| `backup.php` | POST | `{log_id, requested_by, origin_node}` | `filename`, `size_bytes`, `size_kb` |
| `list.php` | GET | – | `files[]` (`filename`, `size_bytes`, `modified_utc`), `backup_logs[]`, `cloud_db_status` |
| `restore.php` | POST | `{filename, requested_by}` | `restored_from` |

Aturan:
- `backup.php` **tidak** menulis ke `backup_logs`. App server sudah membuat baris `pending` lalu meng-update `success`/`failed` dari balasan ini.
- Tabel `backup_logs` tidak ikut di-dump, supaya riwayat backup/restore tidak ikut mundur saat restore.
- `restore.php` hanya menerima nama file berpola `backup_YYYYMMDD_HHMMSS.sql` (anti path traversal) dan mencatat baris `restore` ke `backup_logs`.
- Password DB dikirim ke mysqldump lewat variabel lingkungan, jadi tidak muncul di command line dan tidak masuk ke file `.sql`.

## Uji Manual (PowerShell/cURL)

```bash
curl -X POST http://IP_PC_BACKUP/sisdis-wa-arch/backup-service/backup.php -H "X-Backup-Token: <secret>"
curl http://IP_PC_BACKUP/sisdis-wa-arch/backup-service/list.php -H "X-Backup-Token: <secret>"
```

## Skenario Demo

1. Dari laptop mana pun: **Profil & Backup → Backup Sekarang** → status `success`, file muncul di `C:/laragon/backup-sisdis`.
2. Matikan Apache PC backup → backup lagi → status `failed` tercatat.
3. Hapus isi tabel `messages` di Cloud DB → login sebagai admin (`wantech`/`yashif`) → panel **Pemulihan Database** → pilih file → **Restore** (konfirmasi 2 langkah) → pesan kembali.
