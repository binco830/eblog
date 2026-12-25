<?php
/**
 * 登录与管理员权限校验
 * e家记不设注册；登录密码默认 123，管理员密码默认 456
 */
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

function attempt_login(string $password): string
{
    $password = trim($password);
    if ($password === '') {
        return '请输入密码';
    }
    $loginPwd = setting('login_password', '123');
    $adminPwd = setting('admin_password', '456');
    if (hash_equals($adminPwd, $password)) {
        $_SESSION['eblog_login'] = true;
        $_SESSION['eblog_admin'] = true;
        return 'admin';
    }
    if (hash_equals($loginPwd, $password)) {
        $_SESSION['eblog_login'] = true;
        $_SESSION['eblog_admin'] = false;
        return 'member';
    }
    return '密码不正确，请重试';
}

function attempt_admin_verify(string $password): bool
{
    $adminPwd = setting('admin_password', '456');
    if (hash_equals($adminPwd, trim($password))) {
        $_SESSION['eblog_login'] = true;
        $_SESSION['eblog_admin'] = true;
        return true;
    }
    return false;
}

function do_logout(): void
{
    cleanup_session_tmp();
    $_SESSION['eblog_login'] = false;
    $_SESSION['eblog_admin'] = false;
    $_SESSION['eblog_pending_uploads'] = [];
    unset($_SESSION['eblog_tmp_token']);
}
