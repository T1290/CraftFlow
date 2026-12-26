-- Transaction examples
START TRANSACTION;
UPDATE materials SET quantity_available = quantity_available - 10 WHERE material_id = 1;
INSERT INTO stock_transactions (material_id, manager_id, transaction_type, quantity) VALUES (1, 1, 'STOCK_OUT', 10);
COMMIT;
