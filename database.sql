CREATE DATABASE IF NOT EXISTS db_pemetaan_sampah
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE db_pemetaan_sampah;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS user_badges;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS report_confirmations;
DROP TABLE IF EXISTS collection_records;
DROP TABLE IF EXISTS waste_reports;
DROP TABLE IF EXISTS waste_locations;
DROP TABLE IF EXISTS waste_types;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    user_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    phone_number VARCHAR(20) NOT NULL,
    role ENUM('masyarakat', 'petugas', 'admin') NOT NULL,
    password VARCHAR(255) NOT NULL,
    points INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_phone_number (phone_number)
) ENGINE=InnoDB;

CREATE TABLE waste_types (
    type_id INT NOT NULL AUTO_INCREMENT,
    type_name VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    PRIMARY KEY (type_id)
) ENGINE=InnoDB;

CREATE TABLE waste_locations (
    location_id INT NOT NULL AUTO_INCREMENT,
    type_id INT NOT NULL,
    location_name VARCHAR(100) NOT NULL,
    address TEXT NOT NULL,
    waste_volume DECIMAL(10,2) NOT NULL,
    status ENUM('belum_ditangani', 'proses', 'selesai') NOT NULL DEFAULT 'belum_ditangani',
    location POINT NOT NULL,
    before_photo VARCHAR(255) NULL,
    after_photo VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (location_id),
    SPATIAL INDEX spx_waste_locations_location (location),
    CONSTRAINT fk_waste_locations_type
        FOREIGN KEY (type_id) REFERENCES waste_types (type_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE waste_reports (
    report_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    location_id INT NOT NULL,
    report_description TEXT NOT NULL,
    report_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    report_status ENUM('menunggu', 'diverifikasi', 'ditolak') NOT NULL DEFAULT 'menunggu',
    submission_points_awarded TINYINT(1) NOT NULL DEFAULT 0,
    completion_bonus_awarded TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (report_id),
    KEY idx_waste_reports_user (user_id),
    KEY idx_waste_reports_location (location_id),
    KEY idx_waste_reports_status (report_status),
    CONSTRAINT fk_waste_reports_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_waste_reports_location
        FOREIGN KEY (location_id) REFERENCES waste_locations (location_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE report_confirmations (
    report_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (report_id, user_id),
    KEY idx_report_confirmations_user (user_id),
    CONSTRAINT fk_report_confirmations_report
        FOREIGN KEY (report_id) REFERENCES waste_reports (report_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_report_confirmations_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
    notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    report_id INT NOT NULL,
    status VARCHAR(30) NOT NULL,
    message VARCHAR(255) NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    KEY idx_notifications_user_unread (user_id, is_read, created_at),
    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_notifications_report
        FOREIGN KEY (report_id) REFERENCES waste_reports (report_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE user_badges (
    user_id INT NOT NULL,
    badge_key VARCHAR(40) NOT NULL,
    awarded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, badge_key),
    CONSTRAINT fk_user_badges_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE collection_records (
    record_id INT NOT NULL AUTO_INCREMENT,
    location_id INT NOT NULL,
    user_id INT NOT NULL,
    collection_date DATETIME NOT NULL,
    description TEXT NOT NULL,
    status ENUM('proses', 'selesai') NOT NULL,
    PRIMARY KEY (record_id),
    KEY idx_collection_records_location (location_id),
    KEY idx_collection_records_user (user_id),
    CONSTRAINT fk_collection_records_location
        FOREIGN KEY (location_id) REFERENCES waste_locations (location_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_collection_records_user
        FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO users (user_id, full_name, phone_number, role, password) VALUES
(1, 'Ayu Lestari', '081200000001', 'masyarakat', '$2y$10$VYjJTWJUyIZepE..QG8R1uzlQa083gOk1PVTx/WOBH0.rTfODWspu'),
(2, 'Rizky Pratama', '081200000002', 'petugas', '$2y$10$VYjJTWJUyIZepE..QG8R1uzlQa083gOk1PVTx/WOBH0.rTfODWspu'),
(3, 'Admin TitikBersih', '081200000003', 'admin', '$2y$10$VYjJTWJUyIZepE..QG8R1uzlQa083gOk1PVTx/WOBH0.rTfODWspu');

INSERT INTO waste_types (type_id, type_name, description) VALUES
(1, 'Organic', 'Food scraps, leaves, and other biodegradable waste.'),
(2, 'Inorganic', 'Plastic, glass, metal, and other non-biodegradable waste.'),
(3, 'Hazardous (B3)', 'Household or commercial hazardous materials requiring special handling.'),
(4, 'Mixed', 'Mixed waste that has not been separated by material.');

INSERT INTO waste_locations
    (location_id, type_id, location_name, address, waste_volume, status, location)
VALUES
(1, 4, 'Alun-Alun Taman Merdeka', 'Around Taman Merdeka, Batin Tikal, Taman Sari', 2.40, 'belum_ditangani', ST_GeomFromText('POINT(106.1092 -2.1323)')),
(2, 2, 'Pasar Pagi', 'Pasar Pagi area, Pasir Putih, Taman Sari', 1.80, 'proses', ST_GeomFromText('POINT(106.1095 -2.1271)')),
(3, 1, 'Gabek Community Point', 'Gabek I neighborhood, Gabek', 0.90, 'selesai', ST_GeomFromText('POINT(106.1042 -2.0824)')),
(4, 4, 'Bukit Intan Collection Point', 'Bukit Intan district, Bukit Intan', 3.20, 'belum_ditangani', ST_GeomFromText('POINT(106.1140 -2.1550)')),
(5, 2, 'Pangkalbalam Harbor Road', 'Pangkalbalam area, Pangkalbalam', 1.35, 'proses', ST_GeomFromText('POINT(106.1265 -2.0950)')),
(6, 1, 'Kampung Bintang Greenway', 'Kampung Bintang, Rangkui', 0.65, 'selesai', ST_GeomFromText('POINT(106.1055 -2.1390)'));

INSERT INTO waste_reports (report_id, user_id, location_id, report_description, report_status) VALUES
(1, 1, 1, 'Several bags of mixed waste have accumulated beside the public garden entrance.', 'menunggu'),
(2, 1, 2, 'Plastic packaging and food waste are building up near the market loading area.', 'diverifikasi'),
(3, 1, 4, 'A pile of household waste has been left beside the roadside for several days.', 'menunggu'),
(4, 1, 3, 'Sampah organik sudah diangkut dan area perlu dipantau kembali.', 'diverifikasi'),
(5, 1, 5, 'Sampah kemasan menumpuk di tepi jalan kawasan pelabuhan.', 'diverifikasi'),
(6, 1, 6, 'Sampah rumah tangga ditemukan di jalur hijau Kampung Bintang.', 'diverifikasi');

INSERT INTO collection_records (record_id, location_id, user_id, collection_date, description, status) VALUES
(1, 2, 2, '2026-11-18 09:30:00', 'Initial collection crew dispatched; sorting and loading in progress.', 'proses'),
(2, 3, 2, '2026-11-16 08:15:00', 'Organic waste removed and the collection area swept clean.', 'selesai'),
(3, 5, 2, '2026-11-20 10:00:00', 'Collection crew assigned and access coordinated with the harbor team.', 'proses'),
(4, 6, 2, '2026-11-14 07:45:00', 'Waste removed and the greenway cleared.', 'selesai');
