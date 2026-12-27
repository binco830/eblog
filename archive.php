<?php
/**
 * 归档页：按年月列出全部已发布文章
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

$pageTitle = '归档';
$navActive = 'archive';
$layout = 'public';
list($visSql, $visParams) = visible_articles_where('a');
$stmt = db()->prepare('SELECT a.id, a.title, a.author, a.user_id, a.published_at, a.created_at FROM articles a
    WHERE ' . $visSql . ' ORDER BY a.published_at DESC, a.id DESC');
$stmt->execute($visParams);
$rows = $stmt->fetchAll();
$groups = [];
foreach ($rows as $r) {
    $date = $r['published_at'] !== '' ? $r['published_at'] : $r['created_at'];
    $ym = substr($date, 0, 7);
    $groups[$ym][] = $r;
}
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">文章归档</h2>
    <?php if (!$groups): ?>
        <div class="empty-tip">暂无已发布文章。</div>
    <?php endif; ?>
    <?php foreach ($groups as $ym => $items): ?>
        <div class="archive-group">
            <div class="archive-month"><?= h($ym) ?> <small style="color:#95a0aa;font-weight:400">(<?= count($items) ?> 篇)</small></div>
            <div class="timeline timeline-compact">
                <?php foreach ($items as $it): ?>
                    <?php
                    $pubTime = article_pub_time($it);
                    list($pubDate, $pubClock) = timeline_date_parts($pubTime);
                    ?>
                    <div class="timeline-item">
                        <div class="timeline-date" title="发布时间：<?= h($pubTime) ?>">
                            <strong><?= h($pubDate) ?></strong>
                            <?php if ($pubClock !== ''): ?><span><?= h($pubClock) ?></span><?php endif; ?>
                        </div>
                        <span class="timeline-dot" aria-hidden="true"></span>
                        <div class="archive-list-item">
                            <a href="show.php?id=<?= (int)$it['id'] ?>"><?= h($it['title']) ?></a>
                            <span><?= h(article_author_name($it)) ?> · <?= h($pubTime) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
