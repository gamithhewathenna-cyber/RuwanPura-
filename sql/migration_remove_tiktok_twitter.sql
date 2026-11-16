-- =====================================================================
-- Migration: Remove TikTok and Twitter links from the footer
-- Run this once against the live database (phpMyAdmin > SQL tab).
-- Removes the two fields from Admin > Footer (the website no longer shows them).
-- =====================================================================

DELETE FROM `content_blocks` WHERE `block_key` IN ('footer_tiktok', 'footer_twitter');
