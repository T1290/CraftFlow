-- ============================================================================
-- Migration 004: Add appointments table (Appointment Management Module)
-- CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
-- PostgreSQL-compatible conversion of database/migrations/004_appointments.sql
--
-- Creates the appointments table for customer consultations.
-- Depends on: users (001), services (003).
-- Required by appointment specification §10.A.
--
-- Notes for PostgreSQL conversion:
--   - Removed ENGINE=InnoDB and USE craftflow;.
--   - AUTO_INCREMENT -> SERIAL.
--   - creation_source ENUM replaced with VARCHAR + CHECK constraint.
--   - Removed ON UPDATE CURRENT_TIMESTAMP.
-- ============================================================================

CREATE TABLE IF NOT EXISTS appointments (
    id SERIAL PRIMARY KEY,
    customer_id INT NOT NULL,
    service_id INT NOT NULL,
    assigned_user_id INT NULL,
    created_by INT NOT NULL,
    creation_source VARCHAR(20) NOT NULL DEFAULT 'CUSTOMER',
    appointment_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    purpose VARCHAR(200) NOT NULL,
    description TEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'PENDING',
    manager_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
);

CREATE INDEX IF NOT EXISTS idx_appointments_customer ON appointments (customer_id);
CREATE INDEX IF NOT EXISTS idx_appointments_service ON appointments (service_id);
CREATE INDEX IF NOT EXISTS idx_appointments_assigned_user ON appointments (assigned_user_id);
CREATE INDEX IF NOT EXISTS idx_appointments_created_by ON appointments (created_by);
CREATE INDEX IF NOT EXISTS idx_appointments_status ON appointments (status);
CREATE INDEX IF NOT EXISTS idx_appointments_date ON appointments (appointment_date);
CREATE INDEX IF NOT EXISTS idx_appointments_date_time ON appointments (appointment_date, start_time);

-- ============================================================================
-- End of migration 004 (PostgreSQL)
-- ============================================================================
