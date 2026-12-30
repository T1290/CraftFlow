-- ============================================================================
-- Migration 002: Add audit_logs table (accountability / audit trail)
-- CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
-- PostgreSQL-compatible conversion of database/migrations/002_audit_logs.sql
--
-- Purpose: Maintain an accountability record of important actions performed
-- within CraftFlow (create, update, delete, login, logout).
--
-- Rules:
--   - No passwords, tokens, session identifiers, or secrets are stored.
--   - Ordinary users must not edit or delete audit records (enforced at the
--     application / database permission layer).
--   - When a user is deleted, audit_logs.user_id is set to NULL (preserves
--     audit history instead of deleting it).
--   - Useful indexes for user, action, entity, and timestamp searches.
--
-- Notes for PostgreSQL conversion:
--   - JSON -> JSONB (preferred binary JSON storage in PostgreSQL).
--   - Removed ENGINE=InnoDB and USE craftflow;.
--   - AUTO_INCREMENT -> SERIAL.
-- ============================================================================

CREATE TABLE IF NOT EXISTS audit_logs (
    id SERIAL PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(30) NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_id INT NULL,
    old_values JSONB NULL,
    new_values JSONB NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_logs_user FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_audit_logs_action CHECK (
        action IN ('CREATE', 'UPDATE', 'DELETE', 'LOGIN', 'LOGOUT')
    )
);

CREATE INDEX IF NOT EXISTS idx_audit_logs_user ON audit_logs (user_id);
CREATE INDEX IF NOT EXISTS idx_audit_logs_action ON audit_logs (action);
CREATE INDEX IF NOT EXISTS idx_audit_logs_entity ON audit_logs (entity_type, entity_id);
CREATE INDEX IF NOT EXISTS idx_audit_logs_created_at ON audit_logs (created_at);

-- ============================================================================
-- End of migration 002 (PostgreSQL)
-- ============================================================================
