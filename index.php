<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
redirect(current_user() ? 'app/dashboard.php' : 'app/login.php');
