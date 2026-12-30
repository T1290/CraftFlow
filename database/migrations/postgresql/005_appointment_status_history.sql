-- ============================================================================
-- Migration 005: Add appointment_status_history table (Appointment Management Module)
-- CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
-- PostgreSQL-compatible conversion of database/migrations/005_appointment_status_history.sql
--
-- Preserves appointment status and scheduling change history.
-- Depends on: appointments (004), users (001).
-- Required by appointment specification §10.B.
--
-- Notes for PostgreSQL conversion:
--   - Removed ENGINE=InnoDB and USE craftflow;.
--   - AUTO_INCREMENT -> SERIAL.
-- ============================================================================

CREATE TABLE IF NOT EXISTS appointment_status_history (
    id SERIAL PRIMARY KEY,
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
    CONSTRAINT fk_history_appointment FOREIGN KEY (appointment_id)
        REFERENCES appointments (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_history_changed_by FOREIGN KEY (changed_by)
        REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_history_appointment ON appointment_status_history (appointment_id);
CREATE INDEX IF NOT EXISTS idx_history_created_at ON appointment_status_history (created_at);
CREATE INDEX IF NOT EXISTS idx_history_changed_by ON appointment_status_history (changed_by);

-- ============================================================================
-- End of migration 005 (PostgreSQL)
-- ============================================================================
