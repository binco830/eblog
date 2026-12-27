<?php
/**
 * 离开撰写页时清理本次会话未提交的临时图片
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
cleanup_session_tmp();
$_SESSION['eblog_pending_uploads'] = [];
unset($_SESSION['eblog_tmp_token']);
header('Content-Type: application/json; charset=utf-8');
echo '{"ok":true}';
