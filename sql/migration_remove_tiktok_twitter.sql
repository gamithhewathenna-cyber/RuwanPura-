-- =====================================================================
-- Migration: Footer social links — remove Twitter, set the TikTok link
-- Run this once against the live database (phpMyAdmin > SQL tab).
-- Safe to run more than once.
-- =====================================================================

-- Twitter is no longer shown in the footer
DELETE FROM `content_blocks` WHERE `block_key` = 'footer_twitter';

-- TikTok: create the field if it was removed, otherwise just update its link
INSERT INTO `content_blocks` (`block_key`, `block_value`, `block_group`, `block_label`, `block_type`, `sort_order`)
VALUES ('footer_tiktok', 'https://www.tiktok.com/@ruwanpuragems', 'footer', 'TikTok Link', 'link', 8)
ON DUPLICATE KEY UPDATE `block_value` = VALUES(`block_value`), `block_label` = VALUES(`block_label`);
