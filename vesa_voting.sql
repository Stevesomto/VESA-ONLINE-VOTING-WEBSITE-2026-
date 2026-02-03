CREATE DATABASE IF NOT EXISTS vesa_voting;
USE vesa_voting;

CREATE TABLE eligible_students (
    matric_no VARCHAR(11) PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL
);

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100),
    email VARCHAR(100) UNIQUE,
    department VARCHAR(100),
    matric_no VARCHAR(11) UNIQUE,
    level VARCHAR(20),
    password_hash VARCHAR(255),
    has_voted BOOLEAN DEFAULT FALSE,
    FOREIGN KEY (matric_no) REFERENCES eligible_students(matric_no)
);

CREATE TABLE candidates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100),
    department VARCHAR(100),
    position VARCHAR(50),
    image_path VARCHAR(255) DEFAULT 'uploads/default.png',
    vote_count INT DEFAULT 0
);

CREATE TABLE settings (
    id INT PRIMARY KEY,
    results_visible BOOLEAN DEFAULT FALSE,
    reg_start DATETIME,
    reg_end DATETIME
);
INSERT IGNORE INTO settings (id, results_visible, reg_start, reg_end) VALUES (1, 0, '2026-01-01 00:00:00', '2026-01-20 23:59:59');

CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE,
    password_hash VARCHAR(255),
    role VARCHAR(20)
);
-- Pass: VESA_Admin_2026
INSERT IGNORE INTO admins (username, password_hash, role) VALUES ('vesa_head', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'super');

CREATE TABLE password_resets (
    email VARCHAR(100) PRIMARY KEY,
    otp_code VARCHAR(6),
    expires_at DATETIME
);

CREATE TABLE vote_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip_address VARCHAR(45),
    vote_time DATETIME
);