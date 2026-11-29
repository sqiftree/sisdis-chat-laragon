# Layanan Backup Storage (`backup-service`) - Bagian Wantech

Dokumentasi ini menjelaskan rancangan, konfigurasi, dan cara penggunaan endpoint API untuk komponen **Backup Storage** pada tugas Sistem Terdistribusi.

## 1. Struktur Direktori

```text
backup-service/
├── config/
│   ├── config.example.php   # Template konfigurasi resmi
│   └── config.local.php     # Konfigurasi aktif di PC Backup (diabaikan Git)
├── public/
│   ├── backup.php           # Wrapper endpoint POST backup
│   ├── list.php             # Wrapper endpoint GET daftar backup
│   └── restore.php          # Wrapper endpoint POST restore
├── common.php               # Helper config, token, PDO SSL, dan proc_open
├── backup.php               # Eksekusi mysqldump ke penyimpanan lokal
├── list.php                 # Daftar file .sql lokal dan riwayat backup_logs
└── restore.php              # Import file .sql lokal ke Cloud DB
```

## 2. Konfigurasi

Salin `backup-service/config/config.example.php` menjadi `backup-service/config/config.local.php`, lalu isi:
- `mysqldump_path`: path ke `mysqldump.exe` Laragon
- `mysql_cli_path`: path ke `mysql.exe` Laragon
- `backup_dir`: folder penyimpanan `.sql` lokal (di luar document root)
- `shared_secret`: token rahasia yang sama dengan `backup_token` di `app/config/config.local.php`
- `db`: kredensial Cloud DB dan path sertifikat CA (`ssl_ca`)

## 3. Kontrak Endpoint API

Setiap request wajib menyertakan header `X-Backup-Token: <shared_secret>` (header `X-Shared-Secret` juga tetap diterima untuk kompatibilitas).

### 1. Eksekusi Backup (`POST /backup-service/public/backup.php`)
Dipanggil oleh `app/api/backup_request.php` dengan body JSON `{log_id, requested_by, origin_node}`.

Contoh response sukses (`200 OK`):
```json
{
  "ok": true,
  "data": {
    "filename": "backup_20261129_161500.sql",
    "size_bytes": 14868,
    "size_kb": 14.52,
    "message": "Backup database berhasil disimpan ke HDD PC lokal."
  }
}
```

### 2. Daftar Cadangan & Log (`GET /backup-service/public/list.php`)
Mengembalikan daftar file `.sql` lokal dan 20 riwayat terakhir dari tabel `backup_logs`.

### 3. Pemulihan Database (`POST /backup-service/public/restore.php`)
Mengimpor file `.sql` terpilih ke Cloud Database. Nama file divalidasi dengan pola `^backup_\d{8}_\d{6}\.sql$`.

Body JSON:
```json
{
  "filename": "backup_20261129_161500.sql",
  "requested_by": 5
}
```

## Catatan Integrasi (sinkronisasi dengan UI Wawa)

- **Opsi mysqldump untuk TiDB:** `common.php` memakai default `--single-transaction --skip-add-locks --no-tablespaces --column-statistics=0 --set-gtid-purged=OFF`. Kalau memakai mysqldump MariaDB, timpa lewat `'dump_options'` di `config.local.php`.
- **`backup_logs` tidak ikut di-dump** (`--ignore-table`), supaya riwayat backup/restore tidak ikut mundur saat restore.
- **Restore dari aplikasi:** admin (`yashif`/`wantech`) membuka **Profil & Backup → Pemulihan Database** → pilih file → konfirmasi 2 langkah. App server (`app/api/backup_restore.php`) meneruskan ke `public/list.php` dan `public/restore.php` dengan `requested_by` = id admin.
- `backup_service_url` di config app tiap laptop: `http://<IP-PC-BACKUP>/sisdis-wa-arch/backup-service/public/backup.php`.
