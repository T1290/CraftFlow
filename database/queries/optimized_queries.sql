-- Optimized queries for CraftFlow
SELECT o.order_id, u.full_name AS customer, o.agreed_price, o.order_status
FROM orders o
JOIN users u ON o.customer_id = u.user_id
WHERE o.order_status = 'pending';

SELECT m.material_name, m.quantity_available, m.minimum_stock_level
FROM materials m
WHERE m.quantity_available <= m.minimum_stock_level;
