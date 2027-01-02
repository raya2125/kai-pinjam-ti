CREATE DATABASE IF NOT EXISTS `kai_pinjam_ti`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `kai_pinjam_ti`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `loans`;
DROP TABLE IF EXISTS `devices`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nip` VARCHAR(30) DEFAULT NULL,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('pegawai', 'admin') NOT NULL DEFAULT 'pegawai',
  `unit_kerja` VARCHAR(120) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `devices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(140) NOT NULL,
  `category` VARCHAR(60) NOT NULL,
  `brand_model` VARCHAR(120) NOT NULL,
  `location` VARCHAR(100) NOT NULL,
  `total_stock` INT UNSIGNED NOT NULL DEFAULT 1,
  `available_stock` INT UNSIGNED NOT NULL DEFAULT 1,
  `condition_note` VARCHAR(200) DEFAULT 'Baik',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_devices_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `loans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_code` VARCHAR(30) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `device_id` INT UNSIGNED NOT NULL,
  `qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `borrow_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `return_date` DATE DEFAULT NULL,
  `purpose` TEXT NOT NULL,
  `status` ENUM('menunggu', 'disetujui', 'menunggu_konfirmasi', 'ditolak', 'dikembalikan') NOT NULL DEFAULT 'menunggu',
  `admin_note` VARCHAR(255) DEFAULT NULL,
  `photo_before` VARCHAR(255) DEFAULT NULL,
  `photo_after` VARCHAR(255) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loans_code` (`loan_code`),
  KEY `idx_loans_user` (`user_id`),
  KEY `idx_loans_device` (`device_id`),
  KEY `idx_loans_status` (`status`),
  CONSTRAINT `fk_loans_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_loans_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users` (`id`, `nip`, `name`, `email`, `password_hash`, `role`, `unit_kerja`) VALUES
(1, '199403122020011001', 'Rizky Pratama', 'pegawai@kai.id', 'sha256:pinjam_pegawai:f6c829a596aafadd082cdda4205e4534c53ea6a089c2131f94d5db18a5244703', 'pegawai', 'Unit Operasional Stasiun Kertapati'),
(2, '198905102016011002', 'Admin TI Divre III', 'admin@kai.id', 'sha256:pinjam_admin:d80df5d599210cadce004b0f86f9918573a76332376b6e2e53c925b727895266', 'admin', 'Unit Sistem Informasi PT KAI Divre III Palembang'),
(3, '199611042022011003', 'Budi Santoso', 'budi@kai.id', 'sha256:pinjam_budi:52a92e709a2aecaaffd8d9787b21b5758ca92969c8489c097fdff6cf076a91d3', 'pegawai', 'Unit Humas & Administrasi Divre III');

INSERT INTO `devices` (`id`, `code`, `name`, `category`, `brand_model`, `location`, `total_stock`, `available_stock`, `condition_note`) VALUES
(1, 'PJM-LPT-001', 'Laptop Operasional', 'Laptop', 'Lenovo ThinkPad E14 Gen 4', 'Kantor Divre III Palembang', 4, 3, 'Baik, lengkap charger'),
(2, 'PJM-PRJ-001', 'Proyektor Portable', 'Proyektor', 'Epson EB-E500 XGA', 'Ruang Logistik TI Divre III', 3, 2, 'Baik, termasuk tas & kabel HDMI'),
(3, 'PJM-MDM-001', 'Modem Wi-Fi Portable', 'Jaringan', 'Telkomsel Orbit Star H1', 'Kantor Divre III Palembang', 3, 2, 'Aktif, kuota dinas tersedia'),
(4, 'PJM-KBL-001', 'Kabel Konverter HDMI to Type-C', 'Aksesoris', 'UGREEN CM297 4K', 'Ruang Logistik TI Divre III', 6, 5, 'Baru & normal'),
(5, 'PJM-SCN-001', 'Barcode Scanner Cadangan', 'Scanner', 'Honeywell Voyager 1470g', 'Stasiun Kertapati', 3, 3, 'Siap pakai untuk boarding gate'),
(6, 'PJM-SWC-001', 'Switch Jaringan Portable', 'Jaringan', 'TP-Link TL-SG108 8-Port', 'Ruang Server Divre III', 2, 2, 'Baik, adaptor lengkap'),
(7, 'PJM-TAB-001', 'Tablet Inspeksi Lapangan', 'Tablet', 'Samsung Galaxy Tab A9+', 'Kantor Divre III Palembang', 3, 3, 'Terpasang casing pelindung'),
(8, 'PJM-KMR-001', 'Webcam Konferensi Rapat', 'Multimedia', 'Logitech C922 Pro Stream', 'Ruang Logistik TI Divre III', 2, 2, 'Normal dengan tripod mini');

INSERT INTO `loans` (`id`, `loan_code`, `user_id`, `device_id`, `qty`, `borrow_date`, `due_date`, `return_date`, `purpose`, `status`, `admin_note`) VALUES
(1, 'PIN-2026-0001', 1, 1, 1, '2026-12-20', '2026-12-25', NULL, 'Rapat koordinasi angkutan Nataru di Stasiun Prabumulih.', 'disetujui', 'Diserahkan lengkap dengan tas dan charger.'),
(2, 'PIN-2026-0002', 3, 2, 1, '2026-12-26', '2026-12-30', NULL, 'Presentasi evaluasi tahunan di ruang rapat lantai 2.', 'disetujui', 'Harap dikembalikan sebelum pukul 16.00 WIB.'),
(3, 'PIN-2026-0003', 1, 3, 1, '2026-12-27', '2026-12-31', NULL, 'Koneksi cadangan monitoring posko Stasiun Kertapati.', 'disetujui', 'Unit sudah diuji koneksi.'),
(4, 'PIN-2026-0004', 1, 4, 1, '2026-12-28', '2026-12-29', NULL, 'Menghubungkan laptop dinas ke layar ruang rapat.', 'menunggu', NULL),
(5, 'PIN-2026-0005', 3, 5, 1, '2026-12-10', '2026-12-14', '2026-12-14', 'Cadangan scanner saat perawatan gerbang boarding 1.', 'dikembalikan', 'Dikembalikan dalam kondisi baik.');
