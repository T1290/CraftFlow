-- ============================================================================
-- Migration 001: Initial schema (7 core domain entities)
-- CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
-- PostgreSQL-compatible conversion of database/migrations/001_initial_schema.sql
--
-- Creates the seven core tables defined in SRS Section 8.2:
--   users, orders, materials, stock_transactions, production_tasks,
--   payments, notifications
--
-- All relationships are one-to-many with FOREIGN KEY referential integrity.
-- CHECK constraints enforce data integrity rules DR-01 to DR-12 (SRS 8.4).
--
-- Notes for PostgreSQL conversion:
--   - Removed ENGINE=InnoDB (PostgreSQL has no table engines).
--   - Removed USE craftflow; (database selected via connection parameters).
--   - AUTO_INCREMENT -> SERIAL (backed by PostgreSQL sequences).
--   - ENUM(...) -> CREATE TYPE ... AS ENUM(...) + column reference.
--   - Removed CHARACTER SET/COLLATE (PostgreSQL UTF8 is default).
--   - Removed ON UPDATE CURRENT_TIMESTAMP (handled in application code).
-- ============================================================================

-- Custom ENUM types for PostgreSQL (inline ENUM is not supported).
CREATE TYPE user_role AS ENUM ('MANAGER', 'WORKER', 'CUSTOMER');
CREATE TYPE account_status AS ENUM ('ACTIVE', 'INACTIVE');
CREATE TYPE payment_type AS ENUM ('DEPOSIT', 'PARTIAL', 'FINAL');

-- 1. users
CREATE TABLE IF NOT EXISTS users (
    user_id SERIAL PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NULL,
    phone_number VARCHAR(20) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role user_role NOT NULL,
    account_status account_status NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (username),
    UNIQUE (email)
);

-- 2. orders
CREATE TABLE IF NOT EXISTS orders (
    order_id SERIAL PRIMARY KEY,
    customer_id INT NOT NULL,
    created_by INT NULL,
    product_name VARCHAR(100) NOT NULL,
    quantity INT NOT NULL,
    order_description TEXT NULL,
    design_details TEXT NULL,
    dimensions VARCHAR(255) NULL,
    material_requirements TEXT NULL,
    color VARCHAR(100) NULL,
    special_requests TEXT NULL,
    agreed_price DECIMAL(10,2) NULL,
    expected_delivery_date DATE NULL,
    actual_delivery_date DATE NULL,
    order_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    delivery_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_orders_created_by FOREIGN KEY (created_by)
        REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_orders_quantity_positive CHECK (quantity > 0),
    CONSTRAINT chk_orders_order_status CHECK (
        order_status IN ('pending', 'confirmed', 'cancelled', 'in_progress', 'completed')
    ),
    CONSTRAINT chk_orders_delivery_status CHECK (
        delivery_status IN ('pending', 'scheduled', 'delivered', 'cancelled')
    ),
    CONSTRAINT chk_orders_agreed_price_non_negative CHECK (agreed_price IS NULL OR agreed_price >= 0)
);

CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders (customer_id);
CREATE INDEX IF NOT EXISTS idx_orders_status ON orders (order_status);
CREATE INDEX IF NOT EXISTS idx_orders_created_at ON orders (created_at);

-- 3. materials
CREATE TABLE IF NOT EXISTS materials (
    material_id SERIAL PRIMARY KEY,
    material_name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    quantity_available DECIMAL(10,2) NOT NULL DEFAULT 0,
    unit VARCHAR(30) NOT NULL,
    minimum_stock_level DECIMAL(10,2) NOT NULL DEFAULT 0,
    unit_cost DECIMAL(10,2) NULL,
    last_updated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_materials_quantity_non_negative CHECK (quantity_available >= 0),
    CONSTRAINT chk_materials_min_stock_non_negative CHECK (minimum_stock_level >= 0)
);

CREATE INDEX IF NOT EXISTS idx_materials_name ON materials (material_name);
CREATE INDEX IF NOT EXISTS idx_materials_low_stock ON materials (quantity_available, minimum_stock_level);

-- 4. stock_transactions
CREATE TYPE stock_transaction_type AS ENUM ('STOCK_IN', 'STOCK_OUT');

CREATE TABLE IF NOT EXISTS stock_transactions (
    transaction_id SERIAL PRIMARY KEY,
    material_id INT NOT NULL,
    manager_id INT NOT NULL,
    transaction_type stock_transaction_type NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    transaction_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes TEXT NULL,
    CONSTRAINT fk_stock_transactions_material FOREIGN KEY (material_id)
        REFERENCES materials (material_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_stock_transactions_manager FOREIGN KEY (manager_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_stock_transactions_quantity_positive CHECK (quantity > 0)
);

CREATE INDEX IF NOT EXISTS idx_stock_transactions_material ON stock_transactions (material_id);
CREATE INDEX IF NOT EXISTS idx_stock_transactions_date ON stock_transactions (transaction_date);
CREATE INDEX IF NOT EXISTS idx_stock_transactions_type ON stock_transactions (transaction_type);

-- 5. production_tasks
CREATE TABLE IF NOT EXISTS production_tasks (
    task_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL,
    worker_id INT NOT NULL,
    task_description TEXT NOT NULL,
    production_instructions TEXT NULL,
    start_date DATE NULL,
    due_date DATE NULL,
    task_status VARCHAR(30) NOT NULL DEFAULT 'assigned',
    progress_percentage INT NOT NULL DEFAULT 0,
    problem_report TEXT NULL,
    completion_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_production_tasks_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_production_tasks_worker FOREIGN KEY (worker_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_production_tasks_progress_range CHECK (progress_percentage BETWEEN 0 AND 100),
    CONSTRAINT chk_production_tasks_status CHECK (
        task_status IN ('assigned', 'in_progress', 'completed', 'delayed', 'cancelled')
    )
);

CREATE INDEX IF NOT EXISTS idx_production_tasks_order ON production_tasks (order_id);
CREATE INDEX IF NOT EXISTS idx_production_tasks_worker ON production_tasks (worker_id);
CREATE INDEX IF NOT EXISTS idx_production_tasks_status ON production_tasks (task_status);

-- 6. payments
CREATE TABLE IF NOT EXISTS payments (
    payment_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    payment_method VARCHAR(30) NULL,
    payment_type payment_type NOT NULL,
    recorded_by INT NOT NULL,
    notes TEXT NULL,
    CONSTRAINT fk_payments_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_payments_recorded_by FOREIGN KEY (recorded_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_payments_amount_positive CHECK (amount > 0)
);

CREATE INDEX IF NOT EXISTS idx_payments_order ON payments (order_id);
CREATE INDEX IF NOT EXISTS idx_payments_date ON payments (payment_date);

-- 7. notifications
CREATE TABLE IF NOT EXISTS notifications (
    notification_id SERIAL PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(50) NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_notifications_user ON notifications (user_id);
CREATE INDEX IF NOT EXISTS idx_notifications_read ON notifications (is_read);
CREATE INDEX IF NOT EXISTS idx_notifications_created_at ON notifications (created_at);

-- ============================================================================
-- End of migration 001 (PostgreSQL)
-- ============================================================================
