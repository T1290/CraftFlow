-- Migration 010: Dashboard feature columns
-- CraftFlow
-- PostgreSQL-compatible conversion of database/migrations/010_dashboard_features.sql
--
-- Adds task priority and material active flag required by the
-- manager task-management and inventory-management modules.
-- Existing rows are preserved: priority defaults to 'normal',
-- is_active defaults to true (all current materials stay active).
-- Rollback: ALTER TABLE production_tasks DROP COLUMN priority;
--           ALTER TABLE materials DROP COLUMN is_active;
--
-- Notes for PostgreSQL conversion:
--   - ENUM -> CREATE TYPE ... AS ENUM(...) + column reference.
--   - TINYINT(1) -> BOOLEAN.
--   - Removed AFTER column-positioning clauses (not supported in PostgreSQL).

CREATE TYPE task_priority AS ENUM ('low', 'normal', 'high', 'urgent');

ALTER TABLE production_tasks
    ADD COLUMN priority task_priority NOT NULL DEFAULT 'normal';

ALTER TABLE materials
    ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT TRUE;

-- ============================================================================
-- End of migration 010 (PostgreSQL)
-- ============================================================================
