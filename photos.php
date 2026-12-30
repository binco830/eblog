<?php
/**
 * 照片墙：按人物、地点、标签、年份查找当前账号可见的照片
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

$pageTitle = '照片墙';
$navActive = 'photos';
$layout = 'public';

$person = trim((string)($_GET['person'] ?? ''));
$place = trim((string)($_GET['place'] ?? ''));
$tagName = trim((string)($_GET['tag'] ?? ''));
$year = preg_match('/^\d{4}$/', (string)($_GET['year'] ?? '')) ? (string)$_GET['year'] : '';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;

list($visSql, $visParams) = visible_articles_where('a');
$where = [$visSql, "att.media_type = 'image'"];
$params = $visParams;
foreach (['person' => $person, 'place' => $place, 'tag' => $tagName] as $kind => $val) {
    if ($val === '') continue;
    $where[] = 'EXISTS (SELECT 1 FROM tag_links tl JOIN tags t ON t.id = tl.tag_id
        WHERE tl.article_id = a.id AND (tl.attachment_id = att.id OR tl.attachment_id = 0)
        AND t.kind = ? AND t.name = ?)';
    $params[] = $kind;
    $params[] = $val;
}
$dateExpr = "COALESCE(NULLIF(att.taken_at, ''), NULLIF(a.published_at, ''), a.created_at)";
if ($year !== '') {
    $where[] = 'substr(' . $dateExpr . ', 1, 4) = ?';
    $params[] = $year;
}
$whereSql = implode(' AND ', $where);

$cnt = db()->prepare('SELECT COUNT(*) FROM attachments att JOIN articles a ON a.id = att.article_id WHERE ' . $whereSql);
$cnt->execute($params);
$total = (int)$cnt->fetchColumn();

$stmt = db()->prepare("SELECT att.*, a.title AS article_title, a.user_id AS article_user_id
    FROM attachments att JOIN articles a ON a.id = att.article_id
    WHERE $whereSql
    ORDER BY " . $dateExpr . " DESC, att.id DESC
    LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$stmt->execute($params);
$photos = $stmt->fetchAll();

$yearStmt = db()->prepare("SELECT DISTINCT substr(" . $dateExpr . ", 1, 4) AS y
    FROM attachments att JOIN articles a ON a.id = att.article_id
    WHERE $visSql AND att.media_type = 'image' AND substr(" . $dateExpr . ", 1, 4) <> ''
    ORDER BY y DESC");
$yearStmt->execute($visParams);
$years = $yearStmt->fetchAll(PDO::FETCH_COLUMN);
$options = [
    'person' => visible_tag_options('person'),
    'place'  => visible_tag_options('place'),
    'tag'    => visible_tag_options('tag'),
];
$filterParams = array_filter(['person' => $person, 'place' => $place, 'tag' => $tagName, 'year' => $year], function ($v) { return $v !== ''; });
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">照片墙</h2>
    <form class="tag-filter-bar" method="get" action="photos.php">
        <?php foreach (['person' => '人物', 'place' => '地点', 'tag' => '标签'] as $key => $label): ?>
            <label class="tag-filter-item">
                <span><?= h($label) ?></span>
                <select class="form-control" name="<?= h($key) ?>">
                    <option value="">全部<?= h($label) ?></option>
                    <?php
                    $cur = $$key;
                    $found = false;
                    foreach ($options[$key] as $opt):
                        if ((string)$opt['name'] === $cur) $found = true;
                    ?>
                        <option value="<?= h($opt['name']) ?>" <?= (string)$opt['name'] === $cur ? 'selected' : '' ?>><?= h($opt['name']) ?> (<?= (int)$opt['photo_count'] ?>)</option>
                    <?php endforeach; ?>
                    <?php if ($cur !== '' && !$found): ?><option value="<?= h($cur) ?>" selected><?= h($cur) ?></option><?php endif; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <label class="tag-filter-item">
            <span>年份</span>
            <select class="form-control" name="year">
                <option value="">全部年份</option>
                <?php foreach ($years as $y): ?>
                    <option value="<?= h($y) ?>" <?= $year === (string)$y ? 'selected' : '' ?>><?= h($y) ?> 年</option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="tag-filter-actions">
            <button type="submit" class="btn btn-primary">筛选</button>
            <a href="photos.php" class="btn btn-outline">清除</a>
            <?php if ($filterParams): ?>
                <a href="export_album.php?<?= h(http_build_query($filterParams)) ?>" class="btn btn-outline">导出筛选结果</a>
            <?php else: ?>
                <a href="export_album.php" class="btn btn-outline">导出离线相册</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="alert alert-info">找到 <?= $total ?> 张照片（仅显示你有权查看的内容；在文章详情页可为照片添加人物、地点、标签）</div>
    <div class="photo-grid" id="photo-grid">
        <?php if ($photos): ?>
            <?php foreach ($photos as $att): ?>
                <?php
                $thumbSrc = path_to_url($att['thumb_path'] !== '' ? $att['thumb_path'] : $att['orig_path']);
                $viewSrc = path_to_url($att['view_path'] !== '' ? $att['view_path'] : $att['orig_path']);
                $shotDate = substr((string)($att['taken_at'] !== '' ? $att['taken_at'] : $att['created_at']), 0, 10);
                $ptags = attachment_effective_tags((int)$att['article_id'], (int)$att['id']);
                ?>
                <div class="photo-item" data-photo-item
                     data-attach-id="<?= (int)$att['id'] ?>"
                     data-name="<?= h($att['filename']) ?>"
                     data-orig="<?= h(path_to_url($att['orig_path'])) ?>"
                     data-view="<?= h($viewSrc) ?>"
                     data-media-type="image"
                     data-taken-at="<?= h($att['taken_at'] ?? '') ?>"
                     data-can-delete="0"
                     <?= eb_media_info_attrs($att) ?>>
                    <img src="<?= h($thumbSrc) ?>" alt="<?= h($att['filename']) ?>" loading="lazy">
                    <div class="photo-cap">
                        <span class="photo-name" title="<?= h($att['filename']) ?>"><?= h($att['filename']) ?></span>
                        <span class="photo-uploader"><?= h(attachment_uploader_name($att)) ?> · <?= h($shotDate) ?></span>
                        <a class="photo-article-link" href="show.php?id=<?= (int)$att['article_id'] ?>" title="<?= h($att['article_title']) ?>">《<?= h($att['article_title']) ?>》</a>
                        <?php if ($ptags['person'] || $ptags['place'] || $ptags['tag']): ?>
                            <div class="photo-tags"><?php foreach (array_merge($ptags['person'], $ptags['place'], $ptags['tag']) as $t): ?><span class="photo-tag-chip"><?= h($t['name']) ?></span><?php endforeach; ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-tip" style="grid-column:1/-1">没有符合条件的照片，试试调整筛选条件，或在文章详情页给照片打标签。</div>
        <?php endif; ?>
    </div>
    <?= pagination($total, $page, $perPage, $filterParams) ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
