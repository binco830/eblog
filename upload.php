<?php
/**
 * 批量图片上传接口：5MB 以内原图保留，超过 5MB 高画质压缩至约 70%，生成缩略图和预览大图
 */
declare(strict_types=1);
@ini_set('memory_limit', '512M');
@ini_set('max_execution_time', '120');
require_once __DIR__ . '/inc/auth.php';
header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    echo json_encode(['ok' => false, 'error' => '请先登录', 'results' => []], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['images'])) {
    echo json_encode(['ok' => false, 'error' => '没有收到上传文件', 'results' => []], JSON_UNESCAPED_UNICODE);
    exit;
}
$articleId = (int)($_POST['article_id'] ?? 0);
if ($articleId > 0) {
    $article = get_article($articleId);
    if (!$article || !can_view_article($article)) {
        echo json_encode(['ok' => false, 'error' => '你无权向该文章上传图片', 'results' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
try {
    $results = save_uploaded_images($_FILES['images'], $articleId, is_admin());
    echo json_encode(['ok' => true, 'results' => $results], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage(), 'results' => []], JSON_UNESCAPED_UNICODE);
}
