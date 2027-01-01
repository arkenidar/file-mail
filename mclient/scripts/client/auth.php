<?php
/**
 * Backward-compatible shim: the shared manager now lives in lib/file_mail.php.
 * Kept so existing `require_once __DIR__ . '/auth.php'` calls keep working.
 */
require_once dirname(__DIR__, 3) . '/lib/file_mail.php';
