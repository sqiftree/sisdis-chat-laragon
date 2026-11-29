-- Migrasi Cloud DB (TiDB) yang SUDAH berisi data: pasang AUTO_ID_CACHE=1
-- pada tabel messages dan backup_logs. Opsi ini hanya bisa dipasang saat CREATE TABLE,
-- jadi tabel dibuat ulang lalu datanya disalin (ID lama tetap sama).
-- Jalankan SEKALI oleh pengelola Cloud DB, saat aplikasi tidak sedang dipakai.
-- Cek dulu: SHOW CREATE TABLE messages;  -> jika sudah ada AUTO_ID_CACHE=1, tidak perlu.

SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE messages_new (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sender_id    INT UNSIGNED NOT NULL,
  receiver_id  INT UNSIGNED NOT NULL,
  body         TEXT         NOT NULL,
  created_at   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  delivered_at DATETIME(3)  NULL,
  read_at      DATETIME(3)  NULL,
  origin_node  VARCHAR(50)  NULL,
  FOREIGN KEY (sender_id)   REFERENCES users(id),
  FOREIGN KEY (receiver_id) REFERENCES users(id),
  INDEX idx_conv (sender_id, receiver_id, id),
  INDEX idx_inbox (receiver_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 /*T![auto_id_cache] AUTO_ID_CACHE=1 */;

INSERT INTO messages_new (id, sender_id, receiver_id, body, created_at, delivered_at, read_at, origin_node)
SELECT id, sender_id, receiver_id, body, created_at, delivered_at, read_at, origin_node FROM messages ORDER BY id;

CREATE TABLE backup_logs_new (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  requested_by  INT UNSIGNED NOT NULL,
  type          ENUM('backup','restore') NOT NULL,
  filename      VARCHAR(255) NULL,
  status        ENUM('pending','success','failed') NOT NULL,
  size_bytes    BIGINT UNSIGNED NULL,
  message       VARCHAR(255) NULL,
  created_at    DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  FOREIGN KEY (requested_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 /*T![auto_id_cache] AUTO_ID_CACHE=1 */;

INSERT INTO backup_logs_new (id, requested_by, type, filename, status, size_bytes, message, created_at)
SELECT id, requested_by, type, filename, status, size_bytes, message, created_at FROM backup_logs ORDER BY id;

RENAME TABLE messages TO messages_old;
RENAME TABLE messages_new TO messages;
RENAME TABLE backup_logs TO backup_logs_old;
RENAME TABLE backup_logs_new TO backup_logs;
DROP TABLE messages_old;
DROP TABLE backup_logs_old;

SET FOREIGN_KEY_CHECKS = 1;

-- Verifikasi: kedua baris harus memuat AUTO_ID_CACHE=1
SHOW CREATE TABLE messages;
SHOW CREATE TABLE backup_logs;
