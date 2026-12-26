-- Rollback tests
START TRANSACTION;
INSERT INTO users (full_name, username, password_hash, role, account_status) VALUES ('Test', 'testuser', 'hash', 'CUSTOMER', 'ACTIVE');
ROLLBACK;
