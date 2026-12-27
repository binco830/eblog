<?php
/**
 * 系统设置（仅管理员）：开放注册开关、一键备份
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_admin('siteset.php');

$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!eb_csrf_check()) {
        $err = '页面已过期，请刷新后重试';
    } else {
        set_setting('allow_register', !empty($_POST['allow_register']) ? '1' : '0');
        $msg = '系统设置已保存。';
    }
}
$pageTitle = '系统设置';
$navActive = 'manage';
$layout = 'admin';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">系统设置</h2>
    <p class="help-text">当前版本 <?= h(EBLOG_VERSION) ?>。关于页面内容为官方固定说明，如需反馈意见请发邮件至官方邮箱。</p>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endif; ?>
    <form method="post" action="siteset.php" id="setting-form">
        <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
        <div class="form-group">
            <label class="check-line"><input type="checkbox" name="allow_register" value="1" <?= allow_register() ? 'checked' : '' ?>> 开放新用户注册</label>
            <div class="help-text">关闭后仅管理员可在「管理账号」中统一开通账号。</div>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">保存设置</button>
            <a href="about.php" class="btn btn-outline" target="_blank">查看关于页面</a>
            <a href="backup.php" class="btn btn-outline">一键备份（下载数据库与照片）</a>
        </div>
    </form>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
