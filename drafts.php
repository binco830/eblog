<?php
/**
 * 草稿箱：未发布的文章，可继续修改、发布或删除
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('drafts.php');

$msg = isset($_GET['saved']) ? '草稿已保存，不会在首页展示。' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $a = get_article($id);
    if (!$a || !can_edit_article($a)) {
        $msg = '草稿不存在或无权操作。';
    } elseif ($action === 'publish') {
        $date = date('Y-m-d');
        db()->prepare('UPDATE articles SET status = "published", published_at = ?, updated_at = ? WHERE id = ?')
            ->execute([$date . ' ' . date('H:i:s'), now(), $id]);
        $msg = '草稿已发布，展示范围按文章分享设置生效。';
    } elseif ($action === 'delete') {
        delete_article_cascade($id);
        $msg = '草稿及其图片已删除。';
    }
}
$pageTitle = '草稿箱';
$navActive = 'manage';
$layout = 'admin';
$draftWhere = 'a.status = "draft" AND a.user_id = ?';
$draftParams = [(int)current_user()['id']];
$stmt = db()->prepare('SELECT a.*, c.name AS category_name FROM articles a
    LEFT JOIN categories c ON c.id = a.category_id
    WHERE ' . $draftWhere . ' ORDER BY a.updated_at DESC, a.id DESC');
$stmt->execute($draftParams);
$drafts = $stmt->fetchAll();
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">草稿箱</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if (!$drafts): ?>
        <div class="empty-tip">草稿箱是空的。</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>ID</th><th>草稿标题</th><th>栏目</th><th>最后保存</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($drafts as $d): ?>
                    <tr>
                        <td><?= (int)$d['id'] ?></td>
                        <td><a href="xgwz.php?id=<?= (int)$d['id'] ?>"><?= h($d['title']) ?></a></td>
                        <td><?= h($d['category_name'] ?: '未分类') ?></td>
                        <td><?= h($d['updated_at']) ?></td>
                        <td class="actions">
                            <a href="xgwz.php?id=<?= (int)$d['id'] ?>" class="btn btn-outline btn-sm">修改</a>
                            <form method="post" style="display:inline">
                                <input type="hidden" name="action" value="publish">
                                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                <button type="submit" class="btn btn-primary btn-sm">发布</button>
                            </form>
                            <form method="post" style="display:inline" data-delete-article data-title="<?= h($d['title']) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
