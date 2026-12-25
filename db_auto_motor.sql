CREATE DATABASE IF NOT EXISTS db_auto_motor CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_auto_motor;
CREATE TABLE IF NOT EXISTS users(
 id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
 phone VARCHAR(30) NOT NULL, university VARCHAR(160) DEFAULT NULL, nim VARCHAR(40) DEFAULT NULL,
 password VARCHAR(255) NOT NULL, role ENUM('admin','customer') NOT NULL DEFAULT 'customer',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS motors(
 id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL,
 brand VARCHAR(80) DEFAULT NULL, category VARCHAR(50) NOT NULL DEFAULT 'Matic', year_model SMALLINT DEFAULT NULL,
 description VARCHAR(255) DEFAULT NULL, photo VARCHAR(255) DEFAULT NULL,
 ownership_type ENUM('rental','consignment') NOT NULL DEFAULT 'rental',
 owner_name VARCHAR(120) DEFAULT NULL, owner_share_percent DECIMAL(5,2) DEFAULT 0,
 availability ENUM('available','busy','maintenance') NOT NULL DEFAULT 'available',
 is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS motor_rates(
 id INT AUTO_INCREMENT PRIMARY KEY, motor_id INT NOT NULL,
 duration_type ENUM('hour','day','month') NOT NULL, price INT NOT NULL DEFAULT 0,
 minimum_units INT NOT NULL DEFAULT 1, is_active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY unique_motor_duration(motor_id,duration_type),
 CONSTRAINT fk_rate_motor FOREIGN KEY(motor_id) REFERENCES motors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bookings(
 id INT AUTO_INCREMENT PRIMARY KEY, booking_code VARCHAR(32) NOT NULL UNIQUE,
 user_id INT NOT NULL, motor_id INT DEFAULT NULL,
 start_at DATETIME NOT NULL, end_at DATETIME NOT NULL,
 duration_type ENUM('hour','day','month','travel','moving') NOT NULL DEFAULT 'hour',
 purpose VARCHAR(100) NOT NULL, zone VARCHAR(180) DEFAULT NULL, delivery_address TEXT,
 notes TEXT, ktp_path VARCHAR(255) DEFAULT NULL, ktm_path VARCHAR(255) DEFAULT NULL,
 total_price INT NOT NULL DEFAULT 0, dp_amount INT NOT NULL DEFAULT 0, paid_amount INT NOT NULL DEFAULT 0,
 late_minutes INT NOT NULL DEFAULT 0, late_fee_amount INT NOT NULL DEFAULT 0, damage_fee_amount INT NOT NULL DEFAULT 0, final_total INT NOT NULL DEFAULT 0,
 payment_status ENUM('unpaid','dp_pending','partially_paid','paid','refund_pending','refunded') NOT NULL DEFAULT 'unpaid',
 status ENUM('pending_verification','waiting_dp','confirmed','waiting_delivery','rented','waiting_return','completed','cancelled') NOT NULL DEFAULT 'pending_verification',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_booking_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_motor FOREIGN KEY(motor_id) REFERENCES motors(id) ON DELETE SET NULL,
 INDEX idx_booking_dates(motor_id,start_at,end_at,status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments(
 id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, payment_type ENUM('dp','settlement','pelunasan','extra_fee','refund') NOT NULL,
 amount INT NOT NULL, method ENUM('manual') NOT NULL DEFAULT 'manual',
 status ENUM('pending','verified','failed','expired') NOT NULL DEFAULT 'pending',
 proof_path VARCHAR(255) DEFAULT NULL, gateway_order_id VARCHAR(100) DEFAULT NULL,
 gateway_transaction_id VARCHAR(150) DEFAULT NULL, notes TEXT, paid_at DATETIME DEFAULT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_payment_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS deliveries(
 id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL UNIQUE, delivery_address TEXT NOT NULL,
 delivery_at DATETIME DEFAULT NULL, staff_name VARCHAR(120) DEFAULT NULL,
 delivery_status ENUM('not_scheduled','scheduled','on_the_way','delivered','returned') NOT NULL DEFAULT 'not_scheduled',
 handed_over_at DATETIME DEFAULT NULL, returned_at DATETIME DEFAULT NULL,
 ktm_status ENUM('not_delivered','handed_over','returned') NOT NULL DEFAULT 'not_delivered', ktm_handed_at DATETIME DEFAULT NULL, ktm_returned_at DATETIME DEFAULT NULL,
 condition_out TEXT, condition_in TEXT, damage_notes TEXT,
 CONSTRAINT fk_delivery_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS damage_reports(
 id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, description TEXT NOT NULL,
 evidence_path VARCHAR(255) DEFAULT NULL, fee_amount INT NOT NULL DEFAULT 0,
 verified_by INT DEFAULT NULL, status ENUM('reported','reviewing','approved','rejected','settled') NOT NULL DEFAULT 'reported',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_damage_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
 CONSTRAINT fk_damage_admin FOREIGN KEY(verified_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_requests(
 id INT AUTO_INCREMENT PRIMARY KEY, request_code VARCHAR(32) NOT NULL UNIQUE, user_id INT NOT NULL,
 service_type ENUM('travel','moving') NOT NULL, pickup_location TEXT NOT NULL, destination TEXT NOT NULL,
 service_at DATETIME NOT NULL, passengers INT DEFAULT NULL, item_details TEXT DEFAULT NULL,
 notes TEXT, quote_amount INT DEFAULT NULL, status ENUM('pending','quoted','approved','completed','cancelled') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_service_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS revenue_shares(
 id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, motor_id INT NOT NULL,
 gross_amount INT NOT NULL DEFAULT 0, owner_share_amount INT NOT NULL DEFAULT 0,
 business_cost INT NOT NULL DEFAULT 0, recorded_by INT DEFAULT NULL, notes TEXT,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_share_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
 CONSTRAINT fk_share_motor FOREIGN KEY(motor_id) REFERENCES motors(id) ON DELETE RESTRICT,
 CONSTRAINT fk_share_admin FOREIGN KEY(recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings(
 setting_key VARCHAR(80) PRIMARY KEY, setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;
INSERT INTO settings(setting_key,setting_value) VALUES
('dp_percent','30'),('late_tolerance_minutes','20'),('late_fee_per_hour','12000'),
('new_customer_full_before_delivery','1'),('whatsapp_number','6287850287441')
ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value);

-- Akun admin tidak dibuat dari SQL. Buat admin pertama melalui setup_admin.php.

INSERT INTO motors(code,name,brand,category,year_model,description,ownership_type,owner_name,owner_share_percent,availability,is_active) VALUES
('AM-01','Honda PCX','Honda','Matic',NULL,'Matic premium untuk perjalanan nyaman','rental',NULL,0,'available',1),
('AM-02','Honda Vario 160','Honda','Matic',NULL,'Matic bertenaga untuk perjalanan harian','rental',NULL,0,'available',1),
('AM-03','Honda Scoopy','Honda','Matic',NULL,'Matic stylish dan praktis','rental',NULL,0,'available',1),
('AM-04','Honda Genio','Honda','Matic',NULL,'Matic ringan untuk aktivitas kampus','rental',NULL,0,'available',1),
('AM-05','Honda Beat','Honda','Matic',NULL,'Irit dan cocok untuk aktivitas harian','rental',NULL,0,'available',1),
('AM-06','Honda Beat Street','Honda','Matic',NULL,'Praktis untuk mobilitas mahasiswa','rental',NULL,0,'available',1),
('AM-07','Yamaha Gear','Yamaha','Matic',NULL,'Matic untuk perjalanan sehari-hari','rental',NULL,0,'available',1),
('AM-08','Yamaha Mio','Yamaha','Matic',NULL,'Matic sederhana dan ekonomis','rental',NULL,0,'available',1),
('AM-09','Honda Vario 125','Honda','Matic',NULL,'Nyaman untuk kegiatan kampus dan kota','rental',NULL,0,'available',1),
('AM-10','Yamaha Fazzio','Yamaha','Matic',NULL,'Matic bergaya retro modern','rental',NULL,0,'available',1),
('AM-11','Honda Scoopy Sporty','Honda','Matic',NULL,'Matic untuk jalan-jalan dan kebutuhan harian','rental',NULL,0,'available',1),
('AM-12','Honda Beat Deluxe','Honda','Matic',NULL,'Matic praktis dan hemat','rental',NULL,0,'available',1),
('AM-13','Yamaha FreeGo','Yamaha','Matic',NULL,'Matic nyaman untuk jarak menengah','rental',NULL,0,'available',1);

INSERT INTO motor_rates(motor_id,duration_type,price,minimum_units,is_active) VALUES
(1,'hour',15000,4,1),(1,'day',100000,1,1),
(2,'hour',15000,4,1),(2,'day',90000,1,1),
(3,'hour',15000,4,1),(3,'day',90000,1,1),
(4,'hour',10000,4,1),(4,'day',80000,1,1),
(5,'hour',10000,4,1),(5,'day',80000,1,1),
(6,'hour',15000,4,1),(6,'day',90000,1,1),
(7,'hour',15000,4,1),(7,'day',90000,1,1),
(8,'hour',15000,4,1),(8,'day',90000,1,1),
(9,'hour',15000,4,1),(9,'day',90000,1,1),
(10,'hour',15000,4,1),(10,'day',90000,1,1),
(11,'hour',10000,4,1),(11,'day',75000,1,1),
(12,'hour',15000,4,1),(12,'day',90000,1,1),
(13,'hour',15000,4,1),(13,'day',90000,1,1);
