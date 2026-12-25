<?php
/**
 * 发表评论：任何访问者均可评论，无需登录
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
$articleId = (int)($_POST['article_id'] ?? 0);
$article = get_article($articleId);
if (!$article || ($article['status'] !== 'published' && !is_logged_in())) {
    echo '<meta charset="UTF-8"><p>文章不存在。<a href="index.php">返回首页</a></p>';
    exit;
}
$author = trim((string)($_POST['author'] ?? ''));
if ($author === '') $author = '访客';
$rawContent = trim((string)($_POST['content'] ?? ''));
if (function_exists('mb_substr')) {
    $author = mb_substr($author, 0, 30, 'UTF-8');
    $rawContent = mb_substr($rawContent, 0, 1000, 'UTF-8');
} else {
    $author = substr($author, 0, 90);
    $rawContent = substr($rawContent, 0, 3000);
}
$content = sanitize_html($rawContent);
if (trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
    echo '<meta charset="UTF-8"><script>alert("评论内容不能为空");history.back();</script>';
    exit;
}
$last = (int)($_SESSION['eblog_last_comment'] ?? 0);
if (time() - $last < 3) {
    echo '<meta charset="UTF-8"><script>alert("请稍等几秒再发表评论");history.back();</script>';
    exit;
}
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
db()->prepare('INSERT INTO comments (article_id, author, content, ip, created_at) VALUES (?, ?, ?, ?, ?)')
    ->execute([$articleId, $author, $content, $ip, now()]);
$_SESSION['eblog_last_comment'] = time();
redirect('show.php?id=' . $articleId . '#comments');
