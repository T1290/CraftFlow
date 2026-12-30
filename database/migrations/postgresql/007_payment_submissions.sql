-- ============================================================================
-- Migration 007: Customer Payment Submissions
-- CraftFlow
-- PostgreSQL-compatible conversion of database/migrations/007_payment_submissions.sql
--
-- Supports customer-submitted payments and manager verification.
-- Existing payments remain unchanged.
-- Apply this migration exactly once.
--
-- Notes for PostgreSQL conversion:
--   - Reuses payment_type ENUM type from migration 001.
--   - status ENUM replaced with VARCHAR + CHECK constraint.
--   - Removed ENGINE=InnoDB and USE craftflow;.
--   - AUTO_INCREMENT -> SERIAL.
--   - KEY -> INDEX, UNIQUE KEY -> UNIQUE constraint.
--   - Not idempotent: should be applied only once.
-- ============================================================================

CREATE TABLE IF NOT EXISTS payment_submissions (
    submission_id SERIAL PRIMARY KEY,
    order_id INT NOT NULL,
    customer_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(30) NOT NULL,
    transaction_reference VARCHAR(120) NULL,
    payment_type payment_type NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    review_notes TEXT NULL,
    payment_id INT NULL,

    UNIQUE (payment_id),
    UNIQUE (payment_method, transaction_reference),

    CONSTRAINT fk_submission_order
        FOREIGN KEY (order_id)
        REFERENCES orders (order_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT fk_submission_customer
        FOREIGN KEY (customer_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT fk_submission_reviewer
        FOREIGN KEY (reviewed_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT fk_submission_payment
        FOREIGN KEY (payment_id)
        REFERENCES payments (payment_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT chk_submission_status CHECK (
        status IN ('PENDING', 'APPROVED', 'REJECTED')
    ),

    CONSTRAINT chk_submission_amount CHECK (amount > 0)
);

CREATE INDEX IF NOT EXISTS idx_submission_order ON payment_submissions (order_id);
CREATE INDEX IF NOT EXISTS idx_submission_customer ON payment_submissions (customer_id);
CREATE INDEX IF NOT EXISTS idx_submission_status ON payment_submissions (status);
CREATE INDEX IF NOT EXISTS idx_submission_date ON payment_submissions (submitted_at);

-- Extend audit actions for order and payment operations.
ALTER TABLE audit_logs
    DROP CONSTRAINT chk_audit_logs_action;

ALTER TABLE audit_logs
    ADD CONSTRAINT chk_audit_logs_action CHECK (
        action IN (
           'CREATE', 'UPDATE', 'DELETE', 'LOGIN', 'LOGOUT',
           'UPDATE_PASSWORD',
           'APPOINTMENT_CREATE', 'APPOINTMENT_APPROVE',
           'APPOINTMENT_REJECT', 'APPOINTMENT_RESCHEDULE',
           'APPOINTMENT_CANCEL', 'APPOINTMENT_COMPLETE',
           'APPOINTMENT_NO_SHOW',
           'ORDER_CREATE', 'ORDER_UPDATE', 'ORDER_STATUS_UPDATE',
           'PAYMENT_SUBMIT', 'PAYMENT_APPROVE',
           'PAYMENT_REJECT', 'PAYMENT_RECORD'
        )
    );

-- ============================================================================
-- End of migration 007 (PostgreSQL)
-- ============================================================================
