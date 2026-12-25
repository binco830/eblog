<?php
/**
 * 系统设置：修改登录密码、管理员密码、关于页面内容
 * 站点名称固定为「e家记」，不可自定义；进入本页需要管理员密码
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_admin('siteset.php');

$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginPwd = trim((string)($_POST['login_password'] ?? ''));
    $adminPwd = trim((string)($_POST['admin_password'] ?? ''));
    $about = sanitize_html((string)($_POST['about_content'] ?? ''));
    set_setting('about_content', $about);
    if ($loginPwd !== '') set_setting('login_password', $loginPwd);
    if ($adminPwd !== '') set_setting('admin_password', $adminPwd);
    $msg = '系统设置已保存。' . (($loginPwd !== '' || $adminPwd !== '') ? '密码已更新，请牢记新密码。' : '');
}
$pageTitle = '系统设置';
$navActive = 'manage';
$layout = 'admin';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">系统设置</h2>
    <p class="help-text">站点名称固定为「<?= h(EBLOG_SITE_NAME) ?>」，当前版本 <?= h(EBLOG_VERSION) ?>。</p>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endif; ?>
    <form method="post" action="siteset.php" id="setting-form">
        <div class="form-row">
            <div class="form-group">
                <label for="login_password">登录密码</label>
                <input class="form-control" id="login_password" name="login_password" type="password" placeholder="留空表示不修改">
                <div class="help-text">家庭成员登录使用，默认 123</div>
            </div>
            <div class="form-group">
                <label for="admin_password">管理员密码</label>
                <input class="form-control" id="admin_password" name="admin_password" type="password" placeholder="留空表示不修改">
                <div class="help-text">删除文章、进入系统设置需要，默认 456</div>
            </div>
        </div>
        <div class="form-group">
            <label>关于页面内容</label>
            <div class="editor-toolbar">
                <span class="emoji-wrap"><button type="button" data-emoji-target="editor-area" title="插入表情">😊 表情</button></span>
                <span class="emoji-wrap"><button type="button" data-color-target="editor-area" data-color-mode="foreColor" title="字体颜色">A<span style="color:#e74c3c">▾</span></button></span>
                <span class="sep"></span>
                <button type="button" data-cmd="bold" title="加粗"><b>B</b></button>
                <button type="button" data-cmd="italic" title="斜体"><i>I</i></button>
                <button type="button" data-cmd="insertUnorderedList" title="列表">• 列表</button>
                <span class="sep"></span>
                <button type="button" data-cmd="formatBlock" data-val="p" title="段落">段落</button>
                <button type="button" data-cmd="removeFormat" title="清除格式">清除格式</button>
            </div>
            <div id="editor-area" class="editor-area" contenteditable="true" style="min-height:180px"><?= sanitize_html(setting('about_content')) ?></div>
            <textarea name="about_content" id="about-input" hidden></textarea>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-primary">保存设置</button>
            <a href="about.php" class="btn btn-outline" target="_blank">预览关于页面</a>
        </div>
    </form>
</div>
<script>
document.getElementById('setting-form').addEventListener('submit', function () {
    document.getElementById('about-input').value = document.getElementById('editor-area').innerHTML;
});
</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
