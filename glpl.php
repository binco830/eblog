<?php
/**
 * 管理评论：查看并删除评论
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_admin('glpl.php');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    db()->prepare('DELETE FROM comments WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
    $msg = '评论已删除。';
}
$pageTitle = '管理评论';
$navActive = 'manage';
$layout = 'admin';
$comments = db()->query('SELECT cm.*, a.title AS article_title FROM comments cm
    LEFT JOIN articles a ON a.id = cm.article_id ORDER BY cm.id DESC')->fetchAll();
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">管理评论（<?= count($comments) ?> 条）</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if (!$comments): ?>
        <div class="empty-tip">暂无评论。</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>ID</th><th>评论者</th><th>所属文章</th><th>内容</th><th>时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($comments as $cm): ?>
                    <tr>
                        <td><?= (int)$cm['id'] ?></td>
                        <td><?= h(comment_author_name($cm)) ?></td>
                        <td><a href="show.php?id=<?= (int)$cm['article_id'] ?>"><?= h($cm['article_title'] ?: '已删除文章') ?></a></td>
                        <td style="max-width:420px;word-break:break-word"><?= sanitize_html($cm['content']) ?></td>
                        <td><?= h($cm['created_at']) ?></td>
                        <td>
                            <form method="post" onsubmit="return confirm('确定删除这条评论吗？')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$cm['id'] ?>">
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
