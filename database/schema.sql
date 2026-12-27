-- ============================================================================
-- CraftFlow Database Schema (MariaDB 10.11, InnoDB, utf8mb4)
-- CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
--
-- Core domain entities (SRS Section 8.2):
--   users, orders, materials, stock_transactions, production_tasks,
--   payments, notifications
--
-- Supporting accountability entity:
--   audit_logs
--
-- All relationships are one-to-many. Referential integrity is enforced with
-- FOREIGN KEY constraints. CHECK constraints enforce data integrity rules
-- DR-01 to DR-12 (SRS Section 8.4).
-- ============================================================================

CREATE DATABASE IF NOT EXISTS craftflow
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE craftflow;

-- ----------------------------------------------------------------------------
-- 1. users
-- Stores account information for Administrators/Workshop Managers,
-- Production Workers, and Customers. (SRS 8.2.1)
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    user_id INT NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NULL,
    phone_number VARCHAR(20) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('MANAGER', 'WORKER', 'CUSTOMER') NOT NULL,
    account_status ENUM('ACTIVE', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uk_users_username (username),
    UNIQUE KEY uk_users_email (email)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 2. orders
-- Stores customer order requests and confirmed order information.
-- A customer-submitted request is initially stored as 'pending'; after
-- manager confirmation it becomes a confirmed order. (SRS 8.2.2, BR-06, BR-07)
-- ----------------------------------------------------------------------------
CREATE TABLE orders (
    order_id INT NOT NULL AUTO_INCREMENT,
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
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (order_id),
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
) ENGINE=InnoDB;

CREATE INDEX idx_orders_customer ON orders (customer_id);
CREATE INDEX idx_orders_status ON orders (order_status);
CREATE INDEX idx_orders_created_at ON orders (created_at);

-- ----------------------------------------------------------------------------
-- 3. materials
-- Stores information about raw materials used in workshop production.
-- (SRS 8.2.3, BR-12, BR-13)
-- ----------------------------------------------------------------------------
CREATE TABLE materials (
    material_id INT NOT NULL AUTO_INCREMENT,
    material_name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    quantity_available DECIMAL(10,2) NOT NULL DEFAULT 0,
    unit VARCHAR(30) NOT NULL,
    minimum_stock_level DECIMAL(10,2) NOT NULL DEFAULT 0,
    unit_cost DECIMAL(10,2) NULL,
    last_updated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (material_id),
    CONSTRAINT chk_materials_quantity_non_negative CHECK (quantity_available >= 0),
    CONSTRAINT chk_materials_min_stock_non_negative CHECK (minimum_stock_level >= 0)
) ENGINE=InnoDB;

CREATE INDEX idx_materials_name ON materials (material_name);
CREATE INDEX idx_materials_low_stock ON materials (quantity_available, minimum_stock_level);

-- ----------------------------------------------------------------------------
-- 4. stock_transactions
-- Stores records of materials received (STOCK_IN) and materials used in
-- production (STOCK_OUT). (SRS 8.2.4, FR-23 to FR-25)
-- ----------------------------------------------------------------------------
CREATE TABLE stock_transactions (
    transaction_id INT NOT NULL AUTO_INCREMENT,
    material_id INT NOT NULL,
    manager_id INT NOT NULL,
    transaction_type ENUM('STOCK_IN', 'STOCK_OUT') NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    transaction_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    notes TEXT NULL,
    PRIMARY KEY (transaction_id),
    CONSTRAINT fk_stock_transactions_material FOREIGN KEY (material_id)
        REFERENCES materials (material_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_stock_transactions_manager FOREIGN KEY (manager_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_stock_transactions_quantity_positive CHECK (quantity > 0)
) ENGINE=InnoDB;

CREATE INDEX idx_stock_transactions_material ON stock_transactions (material_id);
CREATE INDEX idx_stock_transactions_date ON stock_transactions (transaction_date);
CREATE INDEX idx_stock_transactions_type ON stock_transactions (transaction_type);

-- ----------------------------------------------------------------------------
-- 5. production_tasks
-- Stores production tasks assigned to individual workers.
-- (SRS 8.2.5, FR-28 to FR-35)
-- ----------------------------------------------------------------------------
CREATE TABLE production_tasks (
    task_id INT NOT NULL AUTO_INCREMENT,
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
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (task_id),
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
) ENGINE=InnoDB;

CREATE INDEX idx_production_tasks_order ON production_tasks (order_id);
CREATE INDEX idx_production_tasks_worker ON production_tasks (worker_id);
CREATE INDEX idx_production_tasks_status ON production_tasks (task_status);

-- ----------------------------------------------------------------------------
-- 6. payments
-- Stores deposits and additional payments made by customers for their orders.
-- Used to calculate total paid and outstanding balance. (SRS 8.2.6, BR-14, BR-15)
-- ----------------------------------------------------------------------------
CREATE TABLE payments (
    payment_id INT NOT NULL AUTO_INCREMENT,
    order_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    payment_method VARCHAR(30) NULL,
    payment_type ENUM('DEPOSIT', 'PARTIAL', 'FINAL') NOT NULL,
    recorded_by INT NOT NULL,
    notes TEXT NULL,
    PRIMARY KEY (payment_id),
    CONSTRAINT fk_payments_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_payments_recorded_by FOREIGN KEY (recorded_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_payments_amount_positive CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE INDEX idx_payments_order ON payments (order_id);
CREATE INDEX idx_payments_date ON payments (payment_date);

-- ----------------------------------------------------------------------------
-- 7. notifications
-- Stores in-application notifications for system users.
-- (SRS 8.2.7, BR-17)
-- ----------------------------------------------------------------------------
CREATE TABLE notifications (
    notification_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(50) NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE INDEX idx_notifications_user ON notifications (user_id);
CREATE INDEX idx_notifications_read ON notifications (is_read);
CREATE INDEX idx_notifications_created_at ON notifications (created_at);

-- ----------------------------------------------------------------------------
-- 8. audit_logs
-- Accountability record of important actions performed within CraftFlow.
-- No passwords, tokens, session identifiers, or secrets are stored.
-- Ordinary users must not edit or delete audit records.
-- (Required by implementation task; supports NFR-25 data integrity)
-- ----------------------------------------------------------------------------
CREATE TABLE audit_logs (
    id INT NOT NULL AUTO_INCREMENT,
    user_id INT NULL,
    action VARCHAR(30) NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_id INT NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_audit_logs_user FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_audit_logs_action CHECK (
        action IN ('CREATE', 'UPDATE', 'DELETE', 'LOGIN', 'LOGOUT')
    )
) ENGINE=InnoDB;

CREATE INDEX idx_audit_logs_user ON audit_logs (user_id);
CREATE INDEX idx_audit_logs_action ON audit_logs (action);
CREATE INDEX idx_audit_logs_entity ON audit_logs (entity_type, entity_id);
CREATE INDEX idx_audit_logs_created_at ON audit_logs (created_at);

-- ----------------------------------------------------------------------------
-- 9. services (NEW — Appointment Management Module)
-- Available workshop services that appointments can reference.
-- (Required by appointment specification §10.A)
-- ----------------------------------------------------------------------------
CREATE TABLE services (
    service_id INT NOT NULL AUTO_INCREMENT,
    service_name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    duration_minutes INT NOT NULL DEFAULT 60,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (service_id),
    CONSTRAINT chk_services_duration_positive CHECK (duration_minutes > 0)
) ENGINE=InnoDB;

CREATE INDEX idx_services_name ON services (service_name);
CREATE INDEX idx_services_active ON services (is_active);

-- ----------------------------------------------------------------------------
-- 10. appointments (NEW — Appointment Management Module)
-- Appointment records for customer consultations.
-- (Required by appointment specification §10.A)
-- ----------------------------------------------------------------------------
CREATE TABLE appointments (
    id INT NOT NULL AUTO_INCREMENT,
    customer_id INT NOT NULL,
    service_id INT NOT NULL,
    assigned_user_id INT NULL,
    created_by INT NOT NULL,
    creation_source ENUM('CUSTOMER', 'MANAGER') NOT NULL,
    appointment_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    purpose VARCHAR(200) NOT NULL,
    description TEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    manager_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_appointments_customer FOREIGN KEY (customer_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_appointments_service FOREIGN KEY (service_id)
        REFERENCES services (service_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_appointments_assigned_user FOREIGN KEY (assigned_user_id)
        REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_appointments_created_by FOREIGN KEY (created_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_appointments_end_after_start CHECK (end_time > start_time),
    CONSTRAINT chk_appointments_status CHECK (
        status IN ('PENDING', 'CONFIRMED', 'REJECTED', 'RESCHEDULE_REQUESTED', 'CANCELLED', 'COMPLETED', 'NO_SHOW')
    ),
    CONSTRAINT chk_appointments_creation_source CHECK (
        creation_source IN ('CUSTOMER', 'MANAGER')
    )
) ENGINE=InnoDB;

CREATE INDEX idx_appointments_customer ON appointments (customer_id);
CREATE INDEX idx_appointments_service ON appointments (service_id);
CREATE INDEX idx_appointments_assigned_user ON appointments (assigned_user_id);
CREATE INDEX idx_appointments_created_by ON appointments (created_by);
CREATE INDEX idx_appointments_status ON appointments (status);
CREATE INDEX idx_appointments_date ON appointments (appointment_date);
CREATE INDEX idx_appointments_date_time ON appointments (appointment_date, start_time);

-- ----------------------------------------------------------------------------
-- 11. appointment_status_history (NEW — Appointment Management Module)
-- Preserves appointment status and scheduling change history.
-- (Required by appointment specification §10.B)
-- ----------------------------------------------------------------------------
CREATE TABLE appointment_status_history (
    id INT NOT NULL AUTO_INCREMENT,
    appointment_id INT NOT NULL,
    changed_by INT NULL,
    old_status VARCHAR(30) NULL,
    new_status VARCHAR(30) NOT NULL,
    change_reason VARCHAR(255) NULL,
    old_date DATE NULL,
    new_date DATE NULL,
    old_start_time TIME NULL,
    new_start_time TIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_history_appointment FOREIGN KEY (appointment_id)
        REFERENCES appointments (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_history_changed_by FOREIGN KEY (changed_by)
        REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE INDEX idx_history_appointment ON appointment_status_history (appointment_id);
CREATE INDEX idx_history_created_at ON appointment_status_history (created_at);
CREATE INDEX idx_history_changed_by ON appointment_status_history (changed_by);

-- ----------------------------------------------------------------------------
-- 12. Extend audit_logs.action CHECK constraint (Appointment Management)
-- Add appointment-specific audit actions to the existing audit_logs table.
-- (Required by appointment specification §11)
-- ----------------------------------------------------------------------------

ALTER TABLE audit_logs
    DROP CONSTRAINT chk_audit_logs_action;

ALTER TABLE audit_logs
    ADD CONSTRAINT chk_audit_logs_action CHECK (
        action IN (
            'CREATE', 'UPDATE', 'DELETE', 'LOGIN', 'LOGOUT',
            'APPOINTMENT_CREATE', 'APPOINTMENT_APPROVE', 'APPOINTMENT_REJECT',
            'APPOINTMENT_RESCHEDULE', 'APPOINTMENT_CANCEL',
            'APPOINTMENT_COMPLETE', 'APPOINTMENT_NO_SHOW'
        )
    );

-- ============================================================================
-- End of schema.sql
-- ============================================================================
