-- ============================================================================
-- Migration 003: Add services table (Appointment Management Module)
-- CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
--
-- Creates the services lookup table that appointments reference.
-- Required by appointment specification §10.A.
-- ============================================================================

USE craftflow;

CREATE TABLE IF NOT EXISTS services (
    service_id INT NOT NULL AUTO_INCREMENT,
    service_name VARCHAR(100) NOT NULL,
    description TEXT NULL,
    duration_minutes INT NOT NULL DEFAULT 60,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (service_id),
    CONSTRAINT chk_services_duration_positive CHECK (duration_minutes > 0)
) ENGINE=InnoDB;

CREATE INDEX IF NOT EXISTS idx_services_name ON services (service_name);
CREATE INDEX IF NOT EXISTS idx_services_active ON services (is_active);

-- ============================================================================
-- End of migration 003
-- ============================================================================
