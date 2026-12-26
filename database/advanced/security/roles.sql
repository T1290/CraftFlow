-- Role definitions
INSERT INTO users (full_name, username, password_hash, role, account_status) VALUES
('Workshop Manager', 'manager', 'hash', 'MANAGER', 'ACTIVE'),
('Production Worker', 'worker', 'hash', 'WORKER', 'ACTIVE'),
('Customer', 'customer', 'hash', 'CUSTOMER', 'ACTIVE');
