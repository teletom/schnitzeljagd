<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

// Initialize SQLite DB & opportunistic cleanup of expired session selfies
$db = get_db();
cleanup_expired_selfies($db);
