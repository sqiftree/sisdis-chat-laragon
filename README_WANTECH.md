# Layanan Backup Storage (`backup-service`) - Bagian Wantech

Dokumentasi ini menjelaskan rancangan, konfigurasi, cara penggunaan endpoint API, dan skenario pengujian untuk komponen **Backup Storage** pada tugas Sistem Terdistribusi (Adaptasi Arsitektur WhatsApp).

---

## 1. Peran & Arsitektur Komponen

Dalam arsitektur sistem yang dibangun, **Backup Storage** berperan sebagai penyimpanan cadangan eksternal yang berjalan pada perangkat PC/Desktop lokal menggunakan lingkungan Laragon (PHP + MySQL Client), tanpa bergantung pada layanan cloud storage pihak ketiga seperti Google Drive.

```text
[Client / Application Server] 
        │  HTTP Request (Header: X-Shared-Secret)
        ▼
[PC Backup Storage (backup-service/)]
        ├── backup.php  ──► Eksekusi mysqldump (SSL) ──► Simpan ke HDD Lokal (.sql)
        │               └── Catat riwayat ke tabel `backup_logs` (TiDB Cloud)
        ├── list.php    ──► Baca daftar file `.sql` lokal & riwayat log
        └── restore.php ──► Eksekusi mysql import (SSL) ──► Pulihkan TiDB Cloud
```

### Tanggung Jawab Utama:
1. Menerima permintaan pencadangan (*backup*) dan pemulihan (*restore*) melalui protokol **HTTP**.
2. Memvalidasi autentikasi antar-layanan menggunakan `shared_secret`.
3. Menarik salinan data dari **Cloud Database (TiDB Cloud Serverless)** menggunakan `mysqldump` dengan koneksi terenkripsi (**SSL/TLS**) ke direktori HDD PC lokal.
4. Mencatat setiap aktivitas backup dan restore ke tabel `backup_logs` pada Cloud Database dengan acuan waktu server cloud.

---

## 2. Struktur Direktori

```text
backup-service/
├── config.example.php   # Template konfigurasi (aman untuk di-commit ke Git)
├── config.local.php     # Konfigurasi kredensial aktif (diabaikan oleh .gitignore)
├── backup.php           # Endpoint untuk menjalankan proses backup database
├── list.php             # Endpoint untuk melihat daftar file backup & riwayat log
├── restore.php          # Endpoint untuk memulihkan database dari file backup lokal
└── README.md            # Dokumentasi layanan backup
```

---

## 3. Dokumentasi Endpoint API

Setiap request wajib menyertakan header `X-Shared-Secret: SISDIS_BACKUP_SECRET_2026` (atau parameter `shared_secret`).

### 1. Eksekusi Backup (`POST /backup-service/backup.php`)
Menjalankan `mysqldump` dari Cloud Database dan menyimpannya ke HDD lokal dengan format nama `backup_[db]_[YYYYMMDD_HHMMSS].sql`.

* **Contoh Request (cURL):**
  ```bash
  curl -X POST http://IP_PC_BACKUP:8000/backup-service/backup.php \
       -H "X-Shared-Secret: SISDIS_BACKUP_SECRET_2026" \
       -d "user=client_1"
  ```
* **Contoh Response Sukses (`200 OK`):**
  ```json
  {
    "status": "success",
    "message": "Backup database berhasil disimpan ke HDD PC lokal.",
    "file_name": "backup_sisdis_chat_20261129_231500.sql",
    "size_kb": 14.52,
    "path": "D:\\Sisdis_Backup_Storage\\backup_sisdis_chat_20261129_231500.sql"
  }
  ```

### 2. Daftar Cadangan & Log (`GET /backup-service/list.php`)
Menampilkan daftar file `.sql` yang tersimpan secara fisik di HDD lokal beserta 20 riwayat log terakhir dari tabel `backup_logs`.

* **Contoh Request:**
  ```bash
  curl -X GET http://IP_PC_BACKUP:8000/backup-service/list.php \
       -H "X-Shared-Secret: SISDIS_BACKUP_SECRET_2026"
  ```

### 3. Pemulihan Database (`POST /backup-service/restore.php`)
Mengimpor kembali file `.sql` terpilih dari HDD lokal ke Cloud Database saat terjadi gangguan atau kehilangan data.

* **Parameter Body:**
  * `file_name` *(wajib)*: Nama file `.sql` yang ingin dipulihkan.
  * `user` *(opsional)*: Identitas pemicu restore.
* **Contoh Request:**
  ```bash
  curl -X POST http://IP_PC_BACKUP:8000/backup-service/restore.php \
       -H "X-Shared-Secret: SISDIS_BACKUP_SECRET_2026" \
       -d "file_name=backup_sisdis_chat_20261129_231500.sql&user=admin_recovery"
  ```
