<?php
/**
 * 用户信息：修改本人账号、昵称、邮箱、密码
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('userinfo.php');

$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!eb_csrf_check()) {
        $err = '页面已过期，请刷新后重试';
    } else {
        $result = update_own_profile(
            (string)($_POST['username'] ?? ''),
            (string)($_POST['nickname'] ?? ''),
            trim((string)($_POST['new_password'] ?? '')),
            (string)($_POST['old_password'] ?? ''),
            (string)($_POST['email'] ?? '')
        );
        if ($result[0]) {
            $msg = '我的账号信息已保存。';
        } else {
            $err = $result[1];
        }
    }
}
$u = current_user();
$pageTitle = '我的账号';
$navActive = 'manage';
$layout = 'admin';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">我的账号</h2>
    <p class="help-text">修改昵称后，你在文章、评论和照片上的署名会同步更新。</p>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endif; ?>
    <form method="post" action="userinfo.php">
        <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
        <div class="form-row">
            <div class="form-group">
                <label for="username">账号</label>
                <input class="form-control" id="username" name="username" value="<?= h((string)($_POST['username'] ?? $u['username'])) ?>" maxlength="30" pattern="[A-Za-z0-9]{3,30}" required>
                <div class="help-text">3~30 位字母或数字</div>
            </div>
            <div class="form-group">
                <label for="nickname">昵称</label>
                <input class="form-control" id="nickname" name="nickname" value="<?= h((string)($_POST['nickname'] ?? $u['nickname'])) ?>" maxlength="30" required>
                <div class="help-text">默认与账号相同，用于文章、评论、照片署名</div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="email">邮箱地址</label>
                <input class="form-control" id="email" name="email" type="email" value="<?= h((string)($_POST['email'] ?? $u['email'])) ?>" maxlength="120" required>
                <div class="help-text">用于后期找回密码，请填写有效邮箱</div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="old_password">原密码（修改密码时必填）</label>
                <input class="form-control" id="old_password" name="old_password" type="password" autocomplete="current-password" placeholder="不修改密码可留空">
            </div>
            <div class="form-group">
                <label for="new_password">新密码</label>
                <input class="form-control" id="new_password" name="new_password" type="password" autocomplete="new-password" placeholder="留空表示不修改，至少 6 位">
            </div>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">保存</button>
        </div>
    </form>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
