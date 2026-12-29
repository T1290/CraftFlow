-- ============================================================================
-- Migration 009: Rename email_verification_token to email_verification_token_hash
-- CraftFlow
--
-- Renames the email_verification_token column on the users table to
-- email_verification_token_hash to explicitly communicate that only token
-- hashes are stored (never raw tokens).
--
-- Apply this migration exactly once.
-- ============================================================================

USE craftflow;

-- ----------------------------------------------------------------------------
-- Rename email_verification_token to email_verification_token_hash
-- Preserves existing data (NULL values remain NULL).
-- ----------------------------------------------------------------------------
ALTER TABLE users
    RENAME COLUMN email_verification_token TO email_verification_token_hash;

-- ============================================================================
-- End of migration 009
-- ============================================================================
