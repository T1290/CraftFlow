-- Integrity constraints
ALTER TABLE payments ADD CONSTRAINT chk_amount_positive CHECK (amount > 0);
ALTER TABLE production_tasks ADD CONSTRAINT chk_progress_range CHECK (progress_percentage BETWEEN 0 AND 100);
