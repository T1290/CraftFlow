-- ============================================================================
-- Migration 008: Email Verification and Password Reset
-- CraftFlow
--
-- Adds email verification support and password reset token storage.
-- Apply this migration exactly once.
-- ============================================================================

USE craftflow;

-- ----------------------------------------------------------------------------
-- 1. Add email verification columns to users table
-- ----------------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN email_verified BOOLEAN NOT NULL DEFAULT FALSE AFTER account_status,
    ADD COLUMN email_verification_token VARCHAR(255) NULL AFTER email_verified,
    ADD COLUMN email_verification_expires DATETIME NULL AFTER email_verification_token;

-- ----------------------------------------------------------------------------
-- 2. Create password_reset_tokens table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    token_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    token_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (token_id),

    KEY idx_password_reset_tokens_user (user_id),
    KEY idx_password_reset_tokens_token (token_hash),
    KEY idx_password_reset_tokens_expires (expires_at),

    CONSTRAINT fk_password_reset_tokens_user
        FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    CONSTRAINT chk_password_reset_tokens_amount
        CHECK (token_hash IS NOT NULL AND token_hash <> '')
) ENGINE=InnoDB;

-- ----------------------------------------------------------------------------
-- 3. Extend audit_logs.action CHECK constraint for email/password actions
-- ----------------------------------------------------------------------------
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
-- End of migration 008
-- ============================================================================
