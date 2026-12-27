<?php
/**
 * 注册页：账号（字母/数字）、密码、邮箱；首位注册者自动成为管理员并关闭开放注册
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';

$error = '';
$first = user_count() === 0;
$open = $first || allow_register();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!eb_csrf_check()) {
        $error = '页面已过期，请刷新后重试';
    } else {
        $result = register_user(
            (string)($_POST['username'] ?? ''),
            (string)($_POST['password'] ?? ''),
            (string)($_POST['email'] ?? '')
        );
        if ($result[0]) {
            redirect('login.php?registered=1');
        }
        $error = $result[1];
    }
}
$pageTitle = '注册账号';
$navActive = '';
$layout = 'public';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="login-wrap">
    <div class="login-card">
        <div class="login-seal"><img src="assets/seal.png?v=20261225g" alt=""></div>
        <h1>注册账号</h1>
        <div class="sub"><?= h(EBLOG_SITE_NAME) ?> · 创建家庭空间账号</div>
        <?php if (!$open): ?>
            <div class="alert alert-error">当前未开放注册，请联系管理员开通账号。</div>
            <div class="login-tip"><a href="login.php">返回登录</a></div>
        <?php else: ?>
            <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
            <form method="post" action="register.php">
                <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
                <div class="form-group">
                    <input class="form-control" type="text" name="username" placeholder="账号（3~30 位字母或数字）" autocomplete="username" value="<?= h((string)($_POST['username'] ?? '')) ?>" maxlength="30" pattern="[A-Za-z0-9]{3,30}" autofocus required>
                </div>
                <div class="form-group">
                    <input class="form-control" type="password" name="password" placeholder="密码（至少 6 位）" autocomplete="new-password" minlength="6" required>
                </div>
                <div class="form-group">
                    <input class="form-control" type="email" name="email" placeholder="邮箱（后期用于找回密码）" autocomplete="email" value="<?= h((string)($_POST['email'] ?? '')) ?>" required>
                </div>
                <button type="submit" class="btn btn-primary">注册</button>
            </form>
            <div class="login-tip"><a href="login.php">已有账号？返回登录</a></div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
