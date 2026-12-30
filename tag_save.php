<?php
/**
 * 保存文章或单张照片的人物/地点/标签（AJAX，仅文章作者或可编辑者）
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
header('Content-Type: application/json; charset=utf-8');

if (!eb_csrf_check()) {
    echo json_encode(['ok' => false, 'error' => '页面已过期，请刷新后重试'], JSON_UNESCAPED_UNICODE);
    exit;
}
$articleId = (int)($_POST['article_id'] ?? 0);
$attachmentId = (int)($_POST['attachment_id'] ?? 0);
$article = $articleId > 0 ? get_article($articleId) : null;
if (!$article || !can_edit_article($article)) {
    echo json_encode(['ok' => false, 'error' => '无权编辑该文章'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($attachmentId > 0) {
    $stmt = db()->prepare('SELECT 1 FROM attachments WHERE id = ? AND article_id = ? LIMIT 1');
    $stmt->execute([$attachmentId, $articleId]);
    if (!$stmt->fetchColumn()) {
        echo json_encode(['ok' => false, 'error' => '图片不属于该文章'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
$readList = function (string $key): array {
    $raw = $_POST[$key] ?? '';
    if (is_array($raw)) {
        $out = [];
        foreach ($raw as $v) {
            foreach (parse_tag_input((string)$v) as $name) $out[] = $name;
        }
        return $out;
    }
    return parse_tag_input((string)$raw);
};
try {
    save_entity_tags(
        $articleId,
        $attachmentId,
        $readList('persons'),
        $readList('places'),
        $readList('tags')
    );
    $tags = entity_tags($articleId, $attachmentId);
} catch (Throwable $e) {
    error_log('[eblog] tag_save failed: ' . $e->getMessage());
    echo json_encode(['ok' => false, 'error' => '保存失败，请刷新后重试'], JSON_UNESCAPED_UNICODE);
    exit;
}
echo json_encode(['ok' => true, 'tags' => $tags], JSON_UNESCAPED_UNICODE);
