<?php
/**
 * 管理员密码复核：删除文章、进入系统设置时使用
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('admin_verify.php');

$redirect = (string)($_GET['redirect'] ?? 'glwz.php');
if (!preg_match('/^[a-z0-9_]+\.php(\?[a-zA-Z0-9_=&%\-]+)?$/i', $redirect)) {
    $redirect = 'glwz.php';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok = attempt_admin_verify((string)($_POST['password'] ?? ''));
    $isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
        || (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'error' => $ok ? '' : '管理员密码不正确'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($ok) {
        redirect($redirect);
    }
    redirect('admin_verify.php?redirect=' . rawurlencode($redirect) . '&error=1');
}
$pageTitle = '管理员验证';
$layout = 'public';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="login-wrap">
    <div class="login-card">
        <div class="login-seal"><img src="assets/seal.png?v=20261225g" alt=""></div>
        <h1>管理员密码验证</h1>
        <div class="sub">该操作需要管理员权限</div>
        <?php if (!empty($_GET['error'])): ?><div class="alert alert-error">管理员密码不正确</div><?php endif; ?>
        <form method="post" action="admin_verify.php?redirect=<?= rawurlencode($redirect) ?>">
            <input type="password" name="password" class="form-control" placeholder="请输入管理员密码" autofocus required>
            <div style="height:12px"></div>
            <button type="submit" class="btn btn-primary">确认</button>
        </form>
        <div class="login-tip"><a href="<?= h($redirect) ?>">返回上一页</a></div>
    </div>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
