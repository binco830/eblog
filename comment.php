<?php
/**
 * 发表评论：仅登录用户可评论，署名自动取当前账号昵称
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
if (($_POST['action'] ?? '') === 'delete') {
    $cmId = (int)($_POST['id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM comments WHERE id = ? LIMIT 1');
    $stmt->execute([$cmId]);
    $cm = $stmt->fetch();
    $backId = (int)($_POST['article_id'] ?? ($cm['article_id'] ?? 0));
    if (!$cm || !can_delete_comment($cm)) {
        echo '<meta charset="UTF-8"><script>alert("你无权删除这条评论");history.back();</script>';
        exit;
    }
    db()->prepare('DELETE FROM comments WHERE id = ?')->execute([$cmId]);
    redirect('show.php?id=' . $backId . '#comments');
}
$articleId = (int)($_POST['article_id'] ?? 0);
$article = get_article($articleId);
if (!$article || !can_view_article($article)) {
    echo '<meta charset="UTF-8"><p>文章不存在或无权访问。<a href="index.php">返回首页</a></p>';
    exit;
}
$author = current_author();
$rawContent = trim((string)($_POST['content'] ?? ''));
if (function_exists('mb_substr')) {
    $rawContent = mb_substr($rawContent, 0, 1000, 'UTF-8');
} else {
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
db()->prepare('INSERT INTO comments (article_id, author, user_id, content, ip, created_at) VALUES (?, ?, ?, ?, ?, ?)')
    ->execute([$articleId, $author, (int)current_user()['id'], $content, $ip, now()]);
$_SESSION['eblog_last_comment'] = time();
redirect('show.php?id=' . $articleId . '#comments');
