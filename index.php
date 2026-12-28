<?php
/**
 * 首页：站点标题、导航、栏目分类、文章列表
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

$pageTitle = '首页';
$navActive = 'home';
$layout = 'public';

$pdo = db();
$catId = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$keyword = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;

list($visibleSql, $visibleParams) = visible_articles_where('a');
$where = [$visibleSql];
$params = $visibleParams;
if ($catId > 0) {
    $where[] = 'a.category_id = ?';
    $params[] = $catId;
}
if ($keyword !== '') {
    $where[] = '(a.title LIKE ? OR a.content LIKE ? OR a.summary LIKE ?)';
    $like = '%' . $keyword . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
}
$whereSql = implode(' AND ', $where);

$cntStmt = $pdo->prepare('SELECT COUNT(*) FROM articles a WHERE ' . $whereSql);
$cntStmt->execute($params);
$total = (int)$cntStmt->fetchColumn();

$offset = ($page - 1) * $perPage;
$sql = 'SELECT a.*, c.name AS category_name,
        (SELECT COUNT(*) FROM comments cm WHERE cm.article_id = a.id) AS comment_count
        FROM articles a LEFT JOIN categories c ON c.id = a.category_id
        WHERE ' . $whereSql . '
        ORDER BY a.published_at DESC, a.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$articles = $stmt->fetchAll();

$cats = get_categories();
$catCounts = [];
$allVisStmt = $pdo->prepare('SELECT a.id, a.category_id, a.title, a.published_at, a.created_at
    FROM articles a WHERE ' . $visibleSql . ' ORDER BY a.published_at DESC, a.id DESC');
$allVisStmt->execute($visibleParams);
$allVisible = $allVisStmt->fetchAll();
foreach ($allVisible as $r) {
    $cid = (int)$r['category_id'];
    $catCounts[$cid] = ($catCounts[$cid] ?? 0) + 1;
}
$sideArticles = array_slice($allVisible, 0, 20);
?>
<?php require __DIR__ . '/inc/header.php'; ?>

<aside class="sidebar">
    <h3 class="side-title">栏目分类</h3>
    <ul class="cat-list">
        <li><a href="index.php" class="<?= $catId === 0 ? 'active' : '' ?>">全部文章 <span class="cat-count"><?= array_sum($catCounts) ?></span></a></li>
        <?php foreach ($cats as $c): ?>
            <li><a href="index.php?cat=<?= (int)$c['id'] ?>" class="<?= $catId === (int)$c['id'] ? 'active' : '' ?>"><?= h($c['name']) ?> <span class="cat-count"><?= $catCounts[(int)$c['id']] ?? 0 ?></span></a></li>
        <?php endforeach; ?>
    </ul>
    <h3 class="side-title small">文章时间轴</h3>
    <ul class="side-timeline">
        <?php foreach ($sideArticles as $sa): ?>
            <?php list($sd, $st) = timeline_date_parts(article_pub_time($sa)); ?>
            <li>
                <a href="show.php?id=<?= (int)$sa['id'] ?>" title="<?= h(article_pub_time($sa)) ?>">
                    <span class="st-date"><?= h($sd) ?><?= $st !== '' ? ' ' . h($st) : '' ?></span>
                    <span class="st-title"><?= h($sa['title']) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
        <?php if (!$sideArticles): ?><li class="empty-tip">暂无已发布文章</li><?php endif; ?>
    </ul>
</aside>

<main class="main-column">
    <div class="panel">
        <form class="search-bar" method="get" action="index.php">
            <input class="form-control" type="text" name="q" value="<?= h($keyword) ?>" placeholder="搜索文章标题或内容…">
            <button class="btn btn-primary" type="submit">搜索</button>
            <?php if ($catId > 0 || $keyword !== ''): ?><a href="index.php" class="btn btn-outline">清除筛选</a><?php endif; ?>
        </form>

        <?php if ($keyword !== ''): ?>
            <div class="alert alert-info">搜索“<?= h($keyword) ?>”，共找到 <?= $total ?> 篇文章。</div>
        <?php elseif ($catId > 0): ?>
            <div class="alert alert-info">栏目：<?= h(get_category_name($catId)) ?>，共 <?= $total ?> 篇文章。</div>
        <?php endif; ?>

        <?php if (!$articles): ?>
            <div class="empty-tip">还没有文章，点击上方导航“撰写文章”记录家庭点滴吧。</div>
        <?php endif; ?>

        <div class="timeline">
        <?php foreach ($articles as $a): ?>
            <?php
            $cover = $a['cover'];
            if ($cover === '') {
                $first = $pdo->prepare("SELECT thumb_path, orig_path FROM attachments WHERE article_id = ? AND media_type = 'image' ORDER BY is_cover DESC, id ASC LIMIT 1");
                $first->execute([(int)$a['id']]);
                $fa = $first->fetch();
                if ($fa) $cover = $fa['thumb_path'] !== '' ? $fa['thumb_path'] : $fa['orig_path'];
            }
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
                        <?php if ($cover && is_file(abs_from_rel($cover))): ?>
                            <a href="show.php?id=<?= (int)$a['id'] ?>" class="cover-link" title="<?= h($a['title']) ?>"><img src="<?= h(article_cover_url($a)) ?>" alt="<?= h($a['title']) ?>" loading="lazy"></a>
                        <?php else: ?>
                            <span class="no-cover">暂无封面</span>
                        <?php endif; ?>
                    </div>
                    <div class="article-info">
                        <h2><a href="show.php?id=<?= (int)$a['id'] ?>"><?= h($a['title']) ?></a></h2>
                        <p class="article-excerpt"><?= h($a['summary'] !== '' ? $a['summary'] : article_summary($a['content'])) ?></p>
                        <div class="article-meta">
                            <span class="meta-time">发布时间：<?= h($pubTime) ?></span>
                            <span class="sep">;</span>
                            <span>作者：<?= h(article_author_name($a)) ?></span>
                            <span class="sep">;</span>
                            <span>栏目：<?= h($a['category_name'] ?: '未分类') ?></span>
                            <span class="sep">;</span>
                            <span>评论：<?= (int)$a['comment_count'] ?>条</span>
                            <span class="card-upload" data-upload-group data-article-id="<?= (int)$a['id'] ?>" data-mode="album" data-on-upload="reload">
                                <button type="button" class="mini-btn" data-upload-trigger>添加图片</button>
                                <input type="file" name="images[]" multiple accept="image/*,video/*,.gif,.webp,.heic,.heif,.mp4,.mov,.webm,.m4v,.ogg" class="upload-input" data-upload-input>
                                <span data-upload-status></span>
                            </span>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
        </div>

        <?= pagination($total, $page, $perPage, array_filter(['cat' => $catId, 'q' => $keyword])) ?>
    </div>
</main>

<?php require __DIR__ . '/inc/footer.php'; ?>
