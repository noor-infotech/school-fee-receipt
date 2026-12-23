-- school-fee-receipt schema (MySQL 5.7+ / MariaDB 10.2+, InnoDB, utf8mb4)
-- Money columns are integer paise. No dues ledger by design:
-- balance is an operator-entered note on each receipt only.

CREATE TABLE IF NOT EXISTS settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    school_name VARCHAR(190) NOT NULL,
    address VARCHAR(500) NULL,
    phone VARCHAR(32) NULL,
    upi_vpa VARCHAR(128) NULL,
    receipt_prefix VARCHAR(12) NOT NULL DEFAULT 'SFR',
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    class_section VARCHAR(64) NULL,
    roll_no VARCHAR(64) NULL,
    guardian_phone VARCHAR(32) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_students_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fee_heads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(120) NOT NULL,
    default_amount_paise INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS receipts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    receipt_number VARCHAR(40) NOT NULL UNIQUE,
    fy_label VARCHAR(5) NOT NULL,
    sequence_no INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    receipt_date DATE NOT NULL,
    mode VARCHAR(16) NOT NULL,
    subtotal_paise INT UNSIGNED NOT NULL,
    discount_paise INT UNSIGNED NOT NULL DEFAULT 0,
    total_paise INT UNSIGNED NOT NULL,
    balance_note VARCHAR(500) NULL,
    balance_amount_paise INT UNSIGNED NULL,
    received_by VARCHAR(120) NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    void_reason VARCHAR(500) NULL,
    voided_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_receipt_fy_seq (fy_label, sequence_no),
    INDEX idx_receipts_date (receipt_date),
    INDEX idx_receipts_student (student_id),
    CONSTRAINT fk_receipts_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS receipt_lines (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    receipt_id INT UNSIGNED NOT NULL,
    fee_head_label VARCHAR(120) NOT NULL,
    amount_paise INT UNSIGNED NOT NULL,
    INDEX idx_lines_receipt (receipt_id),
    CONSTRAINT fk_lines_receipt FOREIGN KEY (receipt_id) REFERENCES receipts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
