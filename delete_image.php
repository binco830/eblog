<?php
/**
 * 删除相册图片及对应文件（原图、预览大图、缩略图）
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    echo json_encode(['ok' => false, 'error' => '请先登录'], JSON_UNESCAPED_UNICODE);
    exit;
}
$id = (int)($_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM attachments WHERE id = ?');
$stmt->execute([$id]);
$att = $stmt->fetch();
if (!$att) {
    echo json_encode(['ok' => false, 'error' => '图片不存在或已删除'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!can_delete_attachment($att)) {
    echo json_encode(['ok' => false, 'error' => '你无权删除这张图片'], JSON_UNESCAPED_UNICODE);
    exit;
}
$paths = array_filter([$att['orig_path'], $att['view_path'], $att['thumb_path']]);
db()->prepare('DELETE FROM tag_links WHERE attachment_id = ?')->execute([$id]);
db()->prepare('DELETE FROM attachments WHERE id = ?')->execute([$id]);
foreach ($paths as $rel) {
    $abs = abs_from_rel($rel);
    if ($abs && is_file($abs)) {
        @unlink($abs);
    }
}
// 若删除的是封面，自动改用该文章剩余第一张图作为封面
$art = get_article((int)$att['article_id']);
if ($art && $art['cover'] === $att['orig_path']) {
    $next = db()->prepare("SELECT orig_path FROM attachments WHERE article_id = ? AND media_type = 'image' ORDER BY id ASC LIMIT 1");
    $next->execute([(int)$att['article_id']]);
    $cover = (string)($next->fetchColumn() ?: '');
    db()->prepare('UPDATE articles SET cover = ? WHERE id = ?')->execute([$cover, (int)$att['article_id']]);
    db()->prepare('UPDATE attachments SET is_cover = 0 WHERE article_id = ?')->execute([(int)$att['article_id']]);
    if ($cover !== '') {
        db()->prepare('UPDATE attachments SET is_cover = 1 WHERE orig_path = ? AND article_id = ?')
            ->execute([$cover, (int)$att['article_id']]);
    }
}
echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
