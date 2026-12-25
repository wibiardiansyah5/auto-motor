-- AUTO MOTOR V2 - MIGRATION REVISI
-- Backup database terlebih dahulu. Jalankan file ini SATU KALI melalui phpMyAdmin.
-- Semua perubahan bersifat additive/modify enum dan tidak menghapus baris data lama.

USE db_auto_motor;

SET @sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bookings' AND COLUMN_NAME='late_minutes')=0,
  'ALTER TABLE bookings ADD COLUMN late_minutes INT NOT NULL DEFAULT 0',
  'SELECT ''late_minutes sudah tersedia'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bookings' AND COLUMN_NAME='late_fee_amount')=0,
  'ALTER TABLE bookings ADD COLUMN late_fee_amount INT NOT NULL DEFAULT 0',
  'SELECT ''late_fee_amount sudah tersedia'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bookings' AND COLUMN_NAME='damage_fee_amount')=0,
  'ALTER TABLE bookings ADD COLUMN damage_fee_amount INT NOT NULL DEFAULT 0',
  'SELECT ''damage_fee_amount sudah tersedia'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bookings' AND COLUMN_NAME='final_total')=0,
  'ALTER TABLE bookings ADD COLUMN final_total INT NOT NULL DEFAULT 0',
  'SELECT ''final_total sudah tersedia'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='deliveries' AND COLUMN_NAME='ktm_status')=0,
  'ALTER TABLE deliveries ADD COLUMN ktm_status ENUM(''not_delivered'',''handed_over'',''returned'') NOT NULL DEFAULT ''not_delivered''',
  'SELECT ''ktm_status sudah tersedia'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='deliveries' AND COLUMN_NAME='ktm_handed_at')=0,
  'ALTER TABLE deliveries ADD COLUMN ktm_handed_at DATETIME NULL',
  'SELECT ''ktm_handed_at sudah tersedia'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='deliveries' AND COLUMN_NAME='ktm_returned_at')=0,
  'ALTER TABLE deliveries ADD COLUMN ktm_returned_at DATETIME NULL',
  'SELECT ''ktm_returned_at sudah tersedia'''
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Tambahkan nilai pelunasan ke ENUM lama (nilai lama tetap dipertahankan).
ALTER TABLE payments
  MODIFY payment_type ENUM('dp','settlement','pelunasan','extra_fee','refund') NOT NULL;

-- Isi nilai total awal untuk booking lama tanpa menimpa total yang sudah ada.
UPDATE bookings SET final_total = total_price WHERE final_total = 0;

INSERT INTO settings(setting_key, setting_value)
VALUES ('late_tolerance_minutes','20'), ('late_fee_per_hour','12000')
ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key);
