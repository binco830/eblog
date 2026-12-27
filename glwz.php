<?php
/**
 * 管理文章页：列出所有文章，每条含修改、删除按钮
 * 删除文章需要管理员密码，并同步删除正文、插图、附件图片、图片目录及评论
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/functions.php';
require_login('glwz.php');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $delId = (int)($_POST['id'] ?? 0);
    $delArticle = get_article($delId);
    if (!$delArticle || !can_edit_article($delArticle)) {
        $msg = '删除失败：你无权删除该文章。';
    } elseif (delete_article_cascade($delId)) {
        $msg = '文章及关联图片、评论已全部删除。';
    } else {
        $msg = '删除失败：文章不存在。';
    }
}
$pageTitle = '管理文章';
$navActive = 'manage';
$layout = 'admin';
$status = (string)($_GET['status'] ?? '');
$catId = (int)($_GET['cat'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$where = [];
$params = [];
if (is_admin()) {
    // 管理员同样按分享范围过滤：未分享给管理员的指定账号文章、他人「仅自己可见」文章一律不出现
    list($visSql, $visParams) = visible_articles_where('a');
    $where[] = $visSql;
    $params = array_merge($params, $visParams);
} else {
    $where[] = 'a.user_id = ?';
    $params[] = (int)current_user()['id'];
}
if ($status === 'published' || $status === 'draft') {
    $where[] = 'a.status = ?';
    $params[] = $status;
}
if ($catId > 0) {
    $where[] = 'a.category_id = ?';
    $params[] = $catId;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$cnt = db()->prepare('SELECT COUNT(*) FROM articles a ' . $whereSql);
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();
$stmt = db()->prepare('SELECT a.*, c.name AS category_name,
    (SELECT COUNT(*) FROM attachments att WHERE att.article_id = a.id) AS photo_count,
    (SELECT COUNT(*) FROM comments cm WHERE cm.article_id = a.id) AS comment_count
    FROM articles a LEFT JOIN categories c ON c.id = a.category_id
    ' . $whereSql . ' ORDER BY a.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
$stmt->execute($params);
$articles = $stmt->fetchAll();
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">管理文章</h2>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <form class="search-bar" method="get" action="glwz.php">
        <select class="form-control" name="status" style="max-width:160px">
            <option value="">全部状态</option>
            <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>已发布</option>
            <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>草稿</option>
        </select>
        <select class="form-control" name="cat" style="max-width:180px">
            <option value="">全部栏目</option>
            <?php foreach (get_categories() as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $catId === (int)$c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-outline" type="submit">筛选</button>
        <a href="add.php" class="btn btn-primary" style="margin-left:auto">撰写文章</a>
    </form>
    <?php if (!$articles): ?>
        <div class="empty-tip">暂无文章。</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>ID</th><th>文章标题</th><th>作者</th><th>分享范围</th><th>栏目</th><th>状态</th><th>发布时间</th><th>图片/评论</th><th>操作</th></tr>
            </thead>
            <tbody>
                <?php foreach ($articles as $a): ?>
                    <tr>
                        <td><?= (int)$a['id'] ?></td>
                        <td><a href="<?= can_view_article($a) ? 'show.php?id=' . (int)$a['id'] : 'xgwz.php?id=' . (int)$a['id'] ?>"><?= h($a['title']) ?></a></td>
                        <td><?= h(article_author_name($a)) ?></td>
                        <td><?= h(share_scope_label($a)) ?></td>
                        <td><?= h($a['category_name'] ?: '未分类') ?></td>
                        <td><span class="badge <?= $a['status'] === 'published' ? 'badge-published' : 'badge-draft' ?>"><?= $a['status'] === 'published' ? '已发布' : '草稿' ?></span></td>
                        <td><?= h(substr($a['published_at'] !== '' ? $a['published_at'] : $a['created_at'], 0, 16)) ?></td>
                        <td><?= (int)$a['photo_count'] ?> 图 / <?= (int)$a['comment_count'] ?> 评</td>
                        <td class="actions">
                            <a href="xgwz.php?id=<?= (int)$a['id'] ?>" class="btn btn-outline btn-sm">修改</a>
                            <?php if ((int)$a['photo_count'] > 0 && can_view_article($a)): ?>
                                <a href="download_article.php?id=<?= (int)$a['id'] ?>" class="btn btn-outline btn-sm" title="打包下载该文章的全部相片">下载图片</a>
                            <?php else: ?>
                                <span class="btn btn-outline btn-sm disabled" title="该文章暂无图片或你无权查看">下载图片</span>
                            <?php endif; ?>
                            <form method="post" action="glwz.php" style="display:inline" data-delete-article data-title="<?= h($a['title']) ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?= pagination($total, $page, $perPage, array_filter(['status' => $status, 'cat' => $catId])) ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
