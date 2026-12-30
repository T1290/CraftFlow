-- ============================================================================
-- Migration 008: Email Verification and Password Reset
-- CraftFlow
-- PostgreSQL-compatible conversion of database/migrations/008_email_verification.sql
--
-- Adds email verification support and password reset token storage.
-- Apply this migration exactly once.
--
-- Notes for PostgreSQL conversion:
--   - DATETIME -> TIMESTAMP (PostgreSQL equivalent).
--   - Removed AFTER column-positioning clauses (not supported in PostgreSQL).
--   - Removed ENGINE=InnoDB and USE craftflow;.
--   - AUTO_INCREMENT -> SERIAL.
--   - Not idempotent: should be applied only once.
-- ============================================================================

-- 1. Add email verification columns to users table
ALTER TABLE users
    ADD COLUMN email_verified BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN email_verification_token VARCHAR(255) NULL,
    ADD COLUMN email_verification_expires TIMESTAMP NULL;

-- 2. Create password_reset_tokens table
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    token_id SERIAL PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    used_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_password_reset_tokens_user
        FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT chk_password_reset_tokens_amount
        CHECK (token_hash IS NOT NULL AND token_hash <> '')
);

CREATE INDEX IF NOT EXISTS idx_password_reset_tokens_user ON password_reset_tokens (user_id);
CREATE INDEX IF NOT EXISTS idx_password_reset_tokens_token ON password_reset_tokens (token_hash);
CREATE INDEX IF NOT EXISTS idx_password_reset_tokens_expires ON password_reset_tokens (expires_at);

-- 3. Extend audit_logs.action CHECK constraint for email/password actions
ALTER TABLE audit_logs
    DROP CONSTRAINT chk_audit_logs_action;

ALTER TABLE audit_logs
    ADD CONSTRAINT chk_audit_logs_action CHECK (
        action IN (
            'CREATE', 'UPDATE', 'DELETE', 'LOGIN', 'LOGOUT',
            'UPDATE_PASSWORD',
            'APPOINTMENT_CREATE', 'APPOINTMENT_APPROVE', 'APPOINTMENT_REJECT',
            'APPOINTMENT_RESCHEDULE', 'APPOINTMENT_CANCEL',
            'APPOINTMENT_COMPLETE', 'APPOINTMENT_NO_SHOW',
            'ORDER_CREATE', 'ORDER_UPDATE', 'ORDER_STATUS_UPDATE',
            'PAYMENT_SUBMIT', 'PAYMENT_APPROVE',
            'PAYMENT_REJECT', 'PAYMENT_RECORD',
            'EMAIL_VERIFY', 'PASSWORD_RESET_REQUEST', 'PASSWORD_RESET_COMPLETE'
        )
    );

-- ============================================================================
-- End of migration 008 (PostgreSQL)
-- ============================================================================
