-- =====================================================================
-- Migration: Product details table (Out on Memo status + certificates)
-- Run this once against the live database (phpMyAdmin > SQL tab).
-- =====================================================================

ALTER TABLE `products`
  MODIFY COLUMN `status` ENUM('available','reserved','sold','out_on_memo','unavailable') NOT NULL DEFAULT 'available',
  ADD COLUMN `certificate_lab` VARCHAR(100) NULL DEFAULT NULL COMMENT 'e.g. AGL, GIA, GRS' AFTER `certificate_info`,
  ADD COLUMN `certificate_file` VARCHAR(255) NULL DEFAULT NULL COMMENT 'Uploaded certificate (PDF or image)' AFTER `certificate_lab`;
