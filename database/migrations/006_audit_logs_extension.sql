-- ============================================================================
-- Migration 006: Extend audit_logs.action CHECK constraint (Appointment Management Module)
-- CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
--
-- Adds appointment-specific audit actions to the existing audit_logs table.
-- Depends on: audit_logs (002).
-- Required by appointment specification §11.
-- ============================================================================

USE craftflow;

-- MariaDB 10.11 uses DROP CONSTRAINT (not DROP CHECK) for CHECK constraints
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
-- End of migration 006
-- ============================================================================
