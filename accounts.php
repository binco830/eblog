<?php
/**
 * 管理账号（仅管理员）：注销账号（保留数据）、清空账号数据、重置密码、修改账号/昵称、删除账号及数据、设置管理员权限
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_admin('accounts.php');

$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!eb_csrf_check()) {
        $err = '页面已过期，请刷新后重试';
    } else {
        $action = (string)($_POST['action'] ?? '');
        $id = (int)($_POST['id'] ?? 0);
        if ($action === 'create') {
            $nick = trim((string)($_POST['nickname'] ?? ''));
            $result = admin_create_user(
                (string)($_POST['username'] ?? ''),
                (string)($_POST['password'] ?? ''),
                (string)($_POST['email'] ?? ''),
                $nick,
                !empty($_POST['is_admin'])
            );
            $msg = '账号已创建。';
        } elseif ($action === 'delete') {
            $mode = (string)($_POST['mode'] ?? 'deactivate');
            $result = admin_delete_user($id, $mode);
            $msg = $mode === 'purge'
                ? '该账号及其创建的全部数据已彻底删除。'
                : '账号已注销，其文章、照片和评论已保留；可在管理列表中点击「清空该账号数据」彻底删除。';
        } elseif ($action === 'purge') {
            $result = admin_purge_user($id);
            $msg = '该账号及其创建的全部数据已彻底删除。';
        } elseif ($action === 'save') {
            $result = admin_update_user(
                $id,
                (string)($_POST['username'] ?? ''),
                (string)($_POST['nickname'] ?? ''),
                trim((string)($_POST['new_password'] ?? '')),
                !empty($_POST['is_admin'])
            );
            $msg = '账号信息已保存。';
        } else {
            $result = [false, '未知操作'];
        }
        if ($result[0]) {
            // 消息已按操作设定
        } else {
            $err = $result[1];
            $msg = '';
        }
    }
}
$users = all_users();
$activeTotal = count(active_users());
$deactivatedTotal = count($users) - $activeTotal;
$adminTotal = admin_count();
$me = current_user();
$pageTitle = '管理账号';
$navActive = 'manage';
$layout = 'admin';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">管理账号</h2>
    <p class="help-text">有效账号 <?= $activeTotal ?> 个<?= $deactivatedTotal > 0 ? '，已注销（数据保留）' . $deactivatedTotal . ' 个' : '' ?>，其中管理员 <?= $adminTotal ?> 位。系统至少保留一位管理员；删除账号时可选择「仅注销账号保留数据」或「同时删除该账号创建的全部数据」。</p>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endif; ?>
    <div class="table-wrap">
    <table class="data-table">
        <thead>
        <tr><th>账号</th><th>昵称</th><th>邮箱</th><th>角色</th><th>注册时间</th><th>操作</th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $row): ?>
            <?php
            $isMe = (int)$row['id'] === (int)$me['id'];
            $deactivated = !empty($row['is_deactivated']);
            $onlyAdmin = !$deactivated && !empty($row['is_admin']) && $adminTotal <= 1;
            ?>
            <tr>
                <td><?= h($row['username']) ?><?= $isMe ? ' <span class="help-text">(本人)</span>' : '' ?><?= $deactivated ? ' <span class="badge badge-deactivated">账号已注销但数据保留</span>' : '' ?></td>
                <td><?= h($row['nickname']) ?></td>
                <td><?= h($row['email']) ?></td>
                <td><?= !empty($row['is_admin']) ? '管理员' : '家庭成员' ?></td>
                <td><?= h($row['created_at']) ?></td>
                <td>
                    <?php if ($deactivated): ?>
                        <form method="post" action="accounts.php" class="inline-del">
                            <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
                            <input type="hidden" name="action" value="purge">
                            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm"
                                    data-purge-user
                                    data-username="<?= h($row['username']) ?>">清空该账号数据</button>
                        </form>
                    <?php else: ?>
                        <details>
                            <summary class="btn btn-outline btn-sm">编辑</summary>
                            <form method="post" action="accounts.php" class="inline-edit">
                                <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
                                <input type="hidden" name="action" value="save">
                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                <div class="form-group"><label>账号</label><input class="form-control" name="username" value="<?= h($row['username']) ?>" maxlength="30" pattern="[A-Za-z0-9]{3,30}" required></div>
                                <div class="form-group"><label>昵称</label><input class="form-control" name="nickname" value="<?= h($row['nickname']) ?>" maxlength="30" required></div>
                                <div class="form-group"><label>重置密码（留空不改）</label><input class="form-control" name="new_password" type="password" autocomplete="new-password" placeholder="至少 6 位"></div>
                                <?php if ($onlyAdmin): ?>
                                    <input type="hidden" name="is_admin" value="1">
                                    <label class="check-line"><input type="checkbox" checked disabled> 设为管理员 <span class="help-text">（仅剩一位管理员，不可取消）</span></label>
                                <?php else: ?>
                                    <label class="check-line"><input type="checkbox" name="is_admin" value="1" <?= !empty($row['is_admin']) ? 'checked' : '' ?>> 设为管理员</label>
                                <?php endif; ?>
                                <button type="submit" class="btn btn-primary btn-sm">保存</button>
                            </form>
                        </details>
                        <?php if (!$isMe): ?>
                        <button type="button" class="btn btn-danger btn-sm" style="margin-left:6px"
                                data-delete-user
                                data-id="<?= (int)$row['id'] ?>"
                                data-username="<?= h($row['username']) ?>">删除账号</button>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <hr style="border:0;border-top:1px solid var(--line);margin:20px 0">
    <h2 class="panel-title">新增账号</h2>
    <form method="post" action="accounts.php">
        <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="form-row">
            <div class="form-group"><label for="new-username">账号</label><input class="form-control" id="new-username" name="username" maxlength="30" pattern="[A-Za-z0-9]{3,30}" placeholder="3~30 位字母或数字" required></div>
            <div class="form-group"><label for="new-nickname">昵称（可留空，默认同账号）</label><input class="form-control" id="new-nickname" name="nickname" maxlength="30"></div>
        </div>
        <div class="form-row">
            <div class="form-group"><label for="new-password">密码</label><input class="form-control" id="new-password" name="password" type="password" autocomplete="new-password" minlength="6" placeholder="至少 6 位" required></div>
            <div class="form-group"><label for="new-email">邮箱</label><input class="form-control" id="new-email" name="email" type="email" required></div>
        </div>
        <label class="check-line"><input type="checkbox" name="is_admin" value="1"> 设为管理员</label>
        <div class="btn-row"><button type="submit" class="btn btn-primary">创建账号</button></div>
    </form>
</div>

<!-- 删除账号二选一弹窗 -->
<div class="modal" id="user-delete-modal" hidden>
    <div class="modal-mask" data-close-modal></div>
    <div class="modal-box">
        <h3>处理账号 <span id="udm-name"></span></h3>
        <p>请选择处理方式：</p>
        <form method="post" action="accounts.php" id="udm-form">
            <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="0">
            <div class="udm-options">
                <label class="check-line"><input type="radio" name="mode" value="deactivate" checked> <span>只注销账号，保留数据<br><small class="help-text">账号无法登录、不再出现在分享列表；其文章、上传的图片和评论全部保留，日后仍可清空数据。</small></span></label>
                <label class="check-line"><input type="radio" name="mode" value="purge"> <span>同时删除该账号创建的所有数据<br><small class="help-text">彻底删除其撰写的文章、照片包、上传的图片和评论，并删除账号，不可恢复。</small></span></label>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-outline" data-close-modal>取消</button>
                <button type="submit" class="btn btn-danger">确认处理</button>
            </div>
        </form>
    </div>
</div>

<!-- 已注销账号「清空该账号数据」二次确认弹窗 -->
<div class="modal" id="user-purge-modal" hidden>
    <div class="modal-mask" data-close-modal></div>
    <div class="modal-box">
        <h3>清空账号 <span id="upm-name"></span> 的数据</h3>
        <p>将删除该账号撰写的全部文章及照片包、上传的图片和评论，并彻底移除该账号，不可恢复。确定继续吗？</p>
        <form method="post" action="accounts.php" id="upm-form" class="modal-actions">
            <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
            <input type="hidden" name="action" value="purge">
            <input type="hidden" name="id" value="0">
            <button type="button" class="btn btn-outline" data-close-modal>取消</button>
            <button type="submit" class="btn btn-danger">清空该账号数据</button>
        </form>
    </div>
</div>
<script>
(function () {
    var delModal = document.getElementById('user-delete-modal');
    var purModal = document.getElementById('user-purge-modal');
    function openModal(modal) { if (modal) modal.hidden = false; }
    function closeAll() { delModal.hidden = true; purModal.hidden = true; }
    document.querySelectorAll('[data-delete-user]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('udm-name').textContent = btn.getAttribute('data-username') || '';
            document.getElementById('udm-form').querySelector('input[name="id"]').value = btn.getAttribute('data-id') || '0';
            openModal(delModal);
        });
    });
    document.querySelectorAll('[data-purge-user]').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            document.getElementById('upm-name').textContent = btn.getAttribute('data-username') || '';
            document.getElementById('upm-form').querySelector('input[name="id"]').value = btn.closest('form').querySelector('input[name="id"]').value;
            openModal(purModal);
        });
    });
    document.querySelectorAll('[data-close-modal]').forEach(function (el) {
        el.addEventListener('click', closeAll);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll();
    });
})();
</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
