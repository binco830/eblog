<?php
/**
 * 搜索页：按标题、正文、摘要检索已发布文章
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

$pageTitle = '搜索';
$navActive = 'search';
$layout = 'public';
$keyword = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$results = [];
$total = 0;

if ($keyword !== '') {
    $like = '%' . $keyword . '%';
    list($visSql, $visParams) = visible_articles_where('a');
    $kwSql = ' AND (a.title LIKE ? OR a.content LIKE ? OR a.summary LIKE ?)';
    $stmt = db()->prepare('SELECT COUNT(*) FROM articles a WHERE ' . $visSql . $kwSql);
    $stmt->execute(array_merge($visParams, [$like, $like, $like]));
    $total = (int)$stmt->fetchColumn();
    $stmt = db()->prepare('SELECT a.*, c.name AS category_name FROM articles a
        LEFT JOIN categories c ON c.id = a.category_id
        WHERE ' . $visSql . $kwSql . '
        ORDER BY a.published_at DESC, a.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
    $stmt->execute(array_merge($visParams, [$like, $like, $like]));
    $results = $stmt->fetchAll();
}
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">搜索文章</h2>
    <form class="search-bar" method="get" action="search.php">
        <input class="form-control" type="text" name="q" value="<?= h($keyword) ?>" placeholder="输入关键词，例如：旅行、生日、相册…" autofocus>
        <button class="btn btn-primary" type="submit">搜索</button>
    </form>
    <?php if ($keyword !== ''): ?>
        <div class="alert alert-info">关键词“<?= h($keyword) ?>”：找到 <?= $total ?> 篇文章</div>
        <?php if (!$results): ?>
            <div class="empty-tip">没有匹配的文章，换个关键词试试。</div>
        <?php endif; ?>
        <div class="timeline">
        <?php foreach ($results as $a): ?>
            <?php
            $pubTime = article_pub_time($a);
            list($pubDate, $pubClock) = timeline_date_parts($pubTime);
            ?>
            <div class="timeline-item">
                <div class="timeline-date" title="发布时间：<?= h($pubTime) ?>">
                    <strong><?= h($pubDate) ?></strong>
                    <?php if ($pubClock !== ''): ?><span><?= h($pubClock) ?></span><?php endif; ?>
                </div>
                <span class="timeline-dot" aria-hidden="true"></span>
                <article class="article-card">
                    <div class="article-cover">
                        <?php if ($a['cover'] && is_file(abs_from_rel($a['cover']))): ?>
                            <img src="<?= h(article_cover_url($a)) ?>" alt="<?= h($a['title']) ?>" loading="lazy">
                        <?php else: ?><span class="no-cover">暂无封面</span><?php endif; ?>
                    </div>
                    <div class="article-info">
                        <h2><a href="show.php?id=<?= (int)$a['id'] ?>"><?= h($a['title']) ?></a></h2>
                        <p class="article-excerpt"><?= h($a['summary'] !== '' ? $a['summary'] : article_summary($a['content'])) ?></p>
                        <div class="article-meta">
                            <span class="meta-time">发布时间：<?= h($pubTime) ?></span>
                            <span class="sep">;</span><span>作者：<?= h(article_author_name($a)) ?></span>
                            <span class="sep">;</span><span>栏目：<?= h($a['category_name'] ?: '未分类') ?></span>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
        </div>
        <?= pagination($total, $page, $perPage, ['q' => $keyword]) ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
