-- Migration 010: Dashboard feature columns
-- Adds task priority and material active flag required by the
-- manager task-management and inventory-management modules.
-- Existing rows are preserved: priority defaults to 'normal',
-- is_active defaults to 1 (all current materials stay active).
-- Rollback: ALTER TABLE production_tasks DROP COLUMN priority;
--           ALTER TABLE materials DROP COLUMN is_active;

ALTER TABLE production_tasks
    ADD COLUMN priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal' AFTER task_status;

ALTER TABLE materials
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER description;
