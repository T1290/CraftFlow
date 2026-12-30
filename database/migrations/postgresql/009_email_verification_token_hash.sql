-- ============================================================================
-- Migration 009: Rename email_verification_token to email_verification_token_hash
-- CraftFlow
-- PostgreSQL-compatible conversion of database/migrations/009_email_verification_token_hash.sql
--
-- Renames the email_verification_token column on the users table to
-- email_verification_token_hash to explicitly communicate that only token
-- hashes are stored (never raw tokens).
--
-- Apply this migration exactly once.
--
-- Notes for PostgreSQL conversion:
--   - ALTER TABLE ... RENAME COLUMN is supported natively in PostgreSQL.
--   - Removed USE craftflow;.
-- ============================================================================

ALTER TABLE users
    RENAME COLUMN email_verification_token TO email_verification_token_hash;

-- ============================================================================
-- End of migration 009 (PostgreSQL)
-- ============================================================================
