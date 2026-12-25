<?php
/**
 * 登录页：密码登录，无注册功能
 * 登录密码默认 123，管理员密码默认 456
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = attempt_login((string)($_POST['password'] ?? ''));
    if ($result === 'admin' || $result === 'member') {
        $redir = trim((string)($_POST['redirect'] ?? 'index.php'));
        if ($redir === '' || !preg_match('/^[a-z0-9_]+\.php(\?[a-zA-Z0-9_=&%\-]+)?$/i', $redir)) {
            $redir = 'index.php';
        }
        redirect($redir);
    }
    $error = $result;
}
$pageTitle = '登录';
$navActive = '';
$layout = 'public';
$redirect = (string)($_GET['redirect'] ?? '');
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="login-wrap">
    <div class="login-card">
        <div class="login-seal"><img src="assets/seal.png?v=20261225g" alt=""></div>
        <h1><?= h(EBLOG_SITE_NAME) ?></h1>
        <div class="sub"><?= h(EBLOG_SITE_NAME) ?> · 请输入登录密码</div>
        <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
        <form method="post" action="login.php">
            <input type="hidden" name="redirect" value="<?= h($redirect) ?>">
            <div class="form-group">
                <input class="form-control" type="password" name="password" placeholder="请输入密码" autocomplete="current-password" autofocus required>
            </div>
            <button type="submit" class="btn btn-primary">登录</button>
        </form>
        <div class="login-tip">初始登录密码 123、管理员密码 456，登录后在“系统设置”中修改</div>
    </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
