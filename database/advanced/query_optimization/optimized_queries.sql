-- Optimized queries with indexes and EXPLAIN
EXPLAIN SELECT o.order_id, u.full_name FROM orders o JOIN users u ON o.customer_id = u.user_id WHERE o.order_status = 'pending';
CREATE INDEX idx_orders_customer ON orders(customer_id);
CREATE INDEX idx_orders_status ON orders(order_status);
