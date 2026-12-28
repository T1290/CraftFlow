-- ============================================================================
-- Migration 007: Customer Payment Submissions
-- CraftFlow
--
-- Supports customer-submitted payments and manager verification.
-- Existing payments remain unchanged.
-- Apply this migration exactly once.
-- ============================================================================

USE craftflow;

CREATE TABLE IF NOT EXISTS payment_submissions (
    submission_id INT NOT NULL AUTO_INCREMENT,
    order_id INT NOT NULL,
    customer_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(30) NOT NULL,
    transaction_reference VARCHAR(120) NULL,
    payment_type ENUM('DEPOSIT', 'PARTIAL', 'FINAL') NOT NULL,
    status ENUM('PENDING', 'APPROVED', 'REJECTED')
        NOT NULL DEFAULT 'PENDING',
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    review_notes TEXT NULL,
    payment_id INT NULL,

    PRIMARY KEY (submission_id),

    UNIQUE KEY uk_submission_payment (payment_id),
    UNIQUE KEY uk_submission_reference (
        payment_method,
        transaction_reference
    ),

    KEY idx_submission_order (order_id),
    KEY idx_submission_customer (customer_id),
    KEY idx_submission_status (status),
    KEY idx_submission_date (submitted_at),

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

    CONSTRAINT chk_submission_amount
        CHECK (amount > 0)
) ENGINE=InnoDB;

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
-- End of migration 007
-- ============================================================================


