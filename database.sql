-- ============================================
-- Punch Inventory System - Database Schema
-- ============================================

CREATE DATABASE IF NOT EXISTS punch_inventory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE punch_inventory;

-- Admin Users
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(150),
    email VARCHAR(150),
    role ENUM('superadmin','admin','staff') NOT NULL DEFAULT 'admin',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert default admin: admin / admin123
INSERT INTO admins (username, password, full_name, email, role)
VALUES ('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator', 'admin@punchinventory.com', 'superadmin')
ON DUPLICATE KEY UPDATE username = username;

-- Punch Items
CREATE TABLE IF NOT EXISTS punch_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code_no VARCHAR(100) NOT NULL UNIQUE,
    type_precision VARCHAR(100),
    material VARCHAR(50),       -- SKD11, SKH51, SKH40
    punch_type VARCHAR(50),     -- Standard, Lapping, F coating, TiCN
    shape CHAR(2),              -- S, L, A, AA, X shape
    b_size DECIMAL(8,3),
    d_size DECIMAL(8,3),
    l_size DECIMAL(8,3),
    p_size DECIMAL(8,3),
    r_size DECIMAL(8,3),
    h_size DECIMAL(8,3),
    hardness VARCHAR(50),
    coating VARCHAR(50),
    quantity INT NOT NULL DEFAULT 0,
    min_stock INT DEFAULT 5,
    unit_price DECIMAL(12,2) DEFAULT 0.00,
    location VARCHAR(100),
    remarks TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Inventory Transactions (add stock / deliver / adjust)
CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    punch_item_id INT NOT NULL,
    transaction_type ENUM('IN','OUT','ADJUST') NOT NULL,
    quantity INT NOT NULL,
    reference_no VARCHAR(100),
    notes TEXT,
    admin_id INT,
    transaction_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (punch_item_id) REFERENCES punch_items(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
);

-- Delivery Records
CREATE TABLE IF NOT EXISTS deliveries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    delivery_no VARCHAR(100) NOT NULL UNIQUE,
    recipient VARCHAR(200),
    destination VARCHAR(200),
    delivery_date DATE,
    status ENUM('Pending','In Transit','Delivered','Cancelled') DEFAULT 'Pending',
    notes TEXT,
    admin_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
);

-- Delivery Line Items
CREATE TABLE IF NOT EXISTS delivery_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    delivery_id INT NOT NULL,
    punch_item_id INT NOT NULL,
    quantity INT NOT NULL,
    FOREIGN KEY (delivery_id) REFERENCES deliveries(id) ON DELETE CASCADE,
    FOREIGN KEY (punch_item_id) REFERENCES punch_items(id) ON DELETE CASCADE
);

-- ============================================
-- Sample Data
-- ============================================
INSERT INTO punch_items (code_no, type_precision, material, punch_type, shape, b_size, d_size, l_size, p_size, r_size, h_size, hardness, quantity, min_stock, unit_price, location) VALUES
('SSPAL4-50-P3.00', 'Standard', 'SKD11', 'Standard', 'S', 8, 3.00, 50, 3.00, 0, 5, '60~63HRC', 25, 5, 450.00, 'Rack A-1'),
('SSPAL4-50-P4.00', 'Standard', 'SKD11', 'Standard', 'S', 8, 4.00, 50, 4.00, 0, 7, '60~63HRC', 18, 5, 480.00, 'Rack A-1'),
('SSPAL4-60-P5.00', 'Standard', 'SKH51', 'Standard', 'S', 8, 5.00, 60, 5.00, 0, 9, '61~64HRC', 3, 5, 520.00, 'Rack A-2'),
('SSPAL4-60-P6.00', 'Standard', 'SKH51', 'Standard', 'S', 13, 6.00, 60, 6.00, 0, 11, '61~64HRC', 0, 5, 560.00, 'Rack A-2'),
('LLPAL4-50-P3.00', 'Lapping', 'SKD11', 'Lapping', 'L', 8, 3.00, 50, 3.00, 0, 5, '60~63HRC', 12, 5, 490.00, 'Rack B-1'),
('LLPAL4-60-P5.00', 'Lapping', 'SKH51', 'Lapping', 'L', 13, 5.00, 60, 5.00, 0, 9, '61~64HRC', 7, 5, 550.00, 'Rack B-2'),
('HFSPDL4-50-P3.00-W2.00', 'F Coating', 'SKD11', 'F coating', 'S', 8, 3.00, 50, 3.00, 0, 5, '60~63HRC', 20, 5, 680.00, 'Rack C-1'),
('HHSPDL4-50-P3.00', 'TiCN', 'SKH51', 'TiCN', 'S', 8, 3.00, 50, 3.00, 0, 5, '61~64HRC', 9, 5, 750.00, 'Rack C-2'),
('AASPAL4-50-P3.00', 'Standard', 'SKD11', 'Standard', 'A', 8, 3.00, 50, 3.00, 0, 5, '60~63HRC', 4, 5, 500.00, 'Rack D-1'),
('XSPAL4-50-P3.00', 'Standard', 'SKH40', 'Standard', 'X', 30, 3.00, 60, 3.00, 0, 5, '64~67HRC', 2, 5, 820.00, 'Rack D-3');

-- Sample transactions
INSERT INTO transactions (punch_item_id, transaction_type, quantity, reference_no, notes, admin_id, transaction_date) VALUES
(1, 'IN', 30, 'PO-2025-001', 'Initial stock receipt', 1, DATE_SUB(NOW(), INTERVAL 60 DAY)),
(1, 'OUT', 5, 'DO-2025-001', 'Dispatch to factory A', 1, DATE_SUB(NOW(), INTERVAL 45 DAY)),
(2, 'IN', 20, 'PO-2025-002', 'Initial stock receipt', 1, DATE_SUB(NOW(), INTERVAL 55 DAY)),
(2, 'OUT', 2, 'DO-2025-002', 'Dispatch to factory B', 1, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 'IN', 10, 'PO-2025-003', 'Stock replenishment', 1, DATE_SUB(NOW(), INTERVAL 90 DAY)),
(3, 'OUT', 7, 'DO-2025-003', 'Dispatch to factory A', 1, DATE_SUB(NOW(), INTERVAL 85 DAY)),
(5, 'IN', 15, 'PO-2025-004', 'Initial stock', 1, DATE_SUB(NOW(), INTERVAL 40 DAY)),
(5, 'OUT', 3, 'DO-2025-004', 'Dispatch', 1, DATE_SUB(NOW(), INTERVAL 10 DAY)),
(7, 'IN', 25, 'PO-2025-005', 'Initial stock', 1, DATE_SUB(NOW(), INTERVAL 20 DAY)),
(7, 'OUT', 5, 'DO-2025-006', 'Dispatch', 1, DATE_SUB(NOW(), INTERVAL 5 DAY)),
(8, 'IN', 12, 'PO-2025-006', 'Initial stock', 1, DATE_SUB(NOW(), INTERVAL 100 DAY)),
(8, 'OUT', 3, 'DO-2025-007', 'Dispatch', 1, DATE_SUB(NOW(), INTERVAL 95 DAY)),
(4, 'IN', 5, 'PO-2025-007', 'Initial stock', 1, DATE_SUB(NOW(), INTERVAL 120 DAY)),
(4, 'OUT', 5, 'DO-2025-008', 'Dispatch all', 1, DATE_SUB(NOW(), INTERVAL 118 DAY));

-- Sample deliveries
INSERT INTO deliveries (delivery_no, recipient, destination, delivery_date, status, notes, admin_id) VALUES
('DEL-2025-001', 'Factory A - Tanaka Corp', 'Calamba Industrial Zone', CURDATE() - INTERVAL 5 DAY, 'Delivered', 'Rush order', 1),
('DEL-2025-002', 'Factory B - Mold Works Inc', 'Santa Rosa, Laguna', CURDATE() - INTERVAL 2 DAY, 'In Transit', 'Standard delivery', 1),
('DEL-2025-003', 'Factory C - Precision Tools', 'Biñan, Laguna', CURDATE() + INTERVAL 1 DAY, 'Pending', 'Scheduled delivery', 1);

INSERT INTO delivery_items (delivery_id, punch_item_id, quantity) VALUES
(1, 1, 3), (1, 2, 2),
(2, 5, 2), (2, 7, 3),
(3, 8, 1), (3, 9, 2);
