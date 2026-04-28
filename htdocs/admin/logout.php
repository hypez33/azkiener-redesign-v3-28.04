<?php
/**
 * Admin Logout
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/admin_auth.php';

admin_log('logout');
admin_logout();

header('Location: /admin/login.php');
exit;
