-- FICTIONAL demo data only. Sunrise Public School, Malegaon does not exist
-- in this project; every student, phone number and the VPA below are invented.
-- Demo VPA sunriseschool@okhdfcbank is fictional — replace it in Settings
-- before any real use. Import once, on a fresh install.

INSERT INTO settings (id, school_name, address, phone, upi_vpa, receipt_prefix)
VALUES (1, 'Sunrise Public School', 'Demo Road, Malegaon (fictional demo school)', '9000000001', 'sunriseschool@okhdfcbank', 'SFR')
ON DUPLICATE KEY UPDATE school_name = VALUES(school_name), address = VALUES(address),
    phone = VALUES(phone), upi_vpa = VALUES(upi_vpa), receipt_prefix = VALUES(receipt_prefix);

INSERT INTO students (name, class_section, roll_no, guardian_phone) VALUES
('Aarav Demo Patil', '5-A', 'ADM-1001', '9000000101'),
('Meera Demo Sharma', '5-A', 'ADM-1002', '9000000102'),
('Kabir Demo Khan', '6-B', 'ADM-1003', '9000000103'),
('Ananya Demo Desai', '6-B', 'ADM-1004', '9000000104'),
('Rohan Demo Jadhav', '7-A', 'ADM-1005', '9000000105'),
('Sana Demo Shaikh', '7-A', 'ADM-1006', '9000000106'),
('Vivaan Demo Kulkarni', '8-C', 'ADM-1007', '9000000107'),
('Isha Demo Pawar', '8-C', 'ADM-1008', '9000000108'),
('Arjun Demo More', '9-A', 'ADM-1009', '9000000109'),
('Priya Demo Nair', '9-A', 'ADM-1010', '9000000110'),
('Dev Demo Chavan', '10-B', 'ADM-1011', '9000000111'),
('Zoya Demo Ansari', '10-B', 'ADM-1012', '9000000112');

INSERT INTO fee_heads (label, default_amount_paise) VALUES
('Tuition Fee', 150000),
('Transport Fee', 60000),
('Exam Fee', 25000),
('Library Fee', 10000);

-- Sample receipts, FY 26-27. Amounts in paise.
INSERT INTO receipts (receipt_number, fy_label, sequence_no, student_id, receipt_date, mode, subtotal_paise, discount_paise, total_paise, balance_note, balance_amount_paise, received_by, status) VALUES
('SFR/26-27/0001', '26-27', 1, 1, '2026-06-05', 'cash', 160000, 0, 160000, NULL, NULL, 'Demo Clerk', 'active'),
('SFR/26-27/0002', '26-27', 2, 2, '2026-06-05', 'upi', 210000, 10000, 200000, 'Balance for Term 1 to be paid by 30 June (demo note)', 50000, 'Demo Clerk', 'active'),
('SFR/26-27/0003', '26-27', 3, 3, '2026-06-06', 'cash', 175000, 0, 175000, NULL, NULL, 'Demo Clerk', 'active'),
('SFR/26-27/0004', '26-27', 4, 4, '2026-06-08', 'cheque', 150000, 0, 150000, NULL, NULL, 'Demo Clerk', 'active'),
('SFR/26-27/0005', '26-27', 5, 5, '2026-07-02', 'upi', 235000, 0, 235000, 'Transport balance pending (demo note)', 60000, 'Demo Clerk', 'active'),
('SFR/26-27/0006', '26-27', 6, 6, '2026-07-02', 'cash', 160000, 5000, 155000, NULL, NULL, 'Demo Clerk', 'active'),
('SFR/26-27/0007', '26-27', 7, 7, '2026-07-03', 'other', 25000, 0, 25000, NULL, NULL, 'Demo Clerk', 'active'),
('SFR/26-27/0008', '26-27', 8, 8, '2026-07-03', 'cash', 150000, 0, 150000, NULL, NULL, 'Demo Clerk', 'void');

UPDATE receipts SET void_reason = 'Demo void example — wrong amount entered', voided_at = CURRENT_TIMESTAMP
WHERE receipt_number = 'SFR/26-27/0008';

INSERT INTO receipt_lines (receipt_id, fee_head_label, amount_paise) VALUES
(1, 'Tuition Fee', 150000), (1, 'Library Fee', 10000),
(2, 'Tuition Fee', 150000), (2, 'Transport Fee', 60000),
(3, 'Tuition Fee', 150000), (3, 'Exam Fee', 25000),
(4, 'Tuition Fee', 150000),
(5, 'Tuition Fee', 150000), (5, 'Transport Fee', 60000), (5, 'Exam Fee', 25000),
(6, 'Tuition Fee', 150000), (6, 'Library Fee', 10000),
(7, 'Exam Fee', 25000),
(8, 'Tuition Fee', 150000);
