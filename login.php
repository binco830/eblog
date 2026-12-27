<?php
/**
 * 登录页：V6 账号密码登录（无全站共享密码）
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';

$error = '';
$notice = !empty($_GET['registered']) ? '注册成功，请输入账号和密码登录。' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!eb_csrf_check()) {
        $error = '页面已过期，请刷新后重试';
    } else {
        $result = attempt_login(
            (string)($_POST['username'] ?? ''),
            (string)($_POST['password'] ?? '')
        );
        if ($result[0]) {
            $redir = trim((string)($_POST['redirect'] ?? 'index.php'));
            if ($redir === '' || !preg_match('/^[a-z0-9_]+\.php(\?[a-zA-Z0-9_=&%\-]+)?$/i', $redir)) {
                $redir = 'index.php';
            }
            redirect($redir);
        }
        $error = $result[1];
    }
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
        <div class="sub"><?= h(EBLOG_SITE_NAME) ?> · 请输入账号和密码</div>
        <?php if ($notice): ?><div class="alert alert-success"><?= h($notice) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
        <form method="post" action="login.php">
            <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
            <input type="hidden" name="redirect" value="<?= h($redirect) ?>">
            <div class="form-group">
                <input class="form-control" type="text" name="username" placeholder="账号" autocomplete="username" value="<?= h((string)($_POST['username'] ?? '')) ?>" autofocus required>
            </div>
            <div class="form-group">
                <input class="form-control" type="password" name="password" placeholder="密码" autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn btn-primary">登录</button>
        </form>
        <?php if (user_count() === 0 || allow_register()): ?>
        <div class="login-tip"><a href="register.php">还没有账号？立即注册</a></div>
        <?php else: ?>
        <div class="login-tip">当前未开放注册，请联系管理员开通账号</div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
