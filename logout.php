<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
do_logout();
redirect('index.php');
