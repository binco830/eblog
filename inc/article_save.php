<?php
/**
 * 文章保存（新增/修改/草稿）共用逻辑，含封面图选择与标题/日期联动
 */
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

/** 校验用户选择的封面路径是否属于本文图片目录或本次会话临时目录 */
function resolve_selected_cover(string $raw, string $photoDir, int $articleId): string
{
    $raw = trim(str_replace('\\', '/', $raw));
    if ($raw === '') {
        return '';
    }
    $allowedPrefixes = ['photo/' . $photoDir . '/'];
    if ($articleId === 0) {
        $allowedPrefixes[] = 'photo/_tmp/' . ($_SESSION['eblog_tmp_token'] ?? '') . '/';
    }
    $ok = false;
    foreach ($allowedPrefixes as $prefix) {
        if (strpos($raw, $prefix) === 0 && basename_strip($raw) !== '') {
            $ok = true;
            break;
        }
    }
    if (!$ok || strpos($raw, '..') !== false) {
        return '';
    }
    return is_file(abs_from_rel($raw)) ? $raw : '';
}

function basename_strip(string $path): string
{
    return eb_basename($path);
}

/** 新文章本次会话已上传的第一张图片（按上传顺序） */
function first_pending_cover_path(): string
{
    foreach (($_SESSION['eblog_pending_uploads'] ?? []) as $item) {
        if (($item['media_type'] ?? 'image') === 'video') {
            continue;
        }
        $rel = (string)($item['orig_path'] ?? '');
        if ($rel !== '' && is_file(abs_from_rel($rel))) {
            return $rel;
        }
    }
    return '';
}

/** 文章附件中的第一张图片（按上传顺序） */
function first_attachment_cover_path(int $articleId): string
{
    $stmt = db()->prepare("SELECT orig_path FROM attachments WHERE article_id = ? AND media_type = 'image' ORDER BY id ASC");
    $stmt->execute([$articleId]);
    foreach ($stmt->fetchAll() as $row) {
        $rel = (string)$row['orig_path'];
        if ($rel !== '' && is_file(abs_from_rel($rel))) {
            return $rel;
        }
    }
    return '';
}

/** 保证有图片时必有封面，且 is_cover 标记与 articles.cover 一致 */
function enforce_article_cover(int $articleId): void
{
    $pdo = db();
    $first = first_attachment_cover_path($articleId);
    $cover = '';
    if ($first !== '') {
        $stmt = $pdo->prepare('SELECT cover FROM articles WHERE id = ?');
        $stmt->execute([$articleId]);
        $current = (string)($stmt->fetchColumn() ?: '');
        $exists = false;
        if ($current !== '' && is_file(abs_from_rel($current))) {
            $chk = $pdo->prepare("SELECT 1 FROM attachments WHERE article_id = ? AND orig_path = ? AND media_type = 'image' LIMIT 1");
            $chk->execute([$articleId, $current]);
            $exists = (bool)$chk->fetchColumn();
        }
        $cover = $exists ? $current : $first;
    }
    $pdo->prepare('UPDATE articles SET cover = ? WHERE id = ?')->execute([$cover, $articleId]);
    $pdo->prepare('UPDATE attachments SET is_cover = CASE WHEN orig_path = ? THEN 1 ELSE 0 END WHERE article_id = ?')
        ->execute([$cover, $articleId]);
}

function save_article_from_post(array $post): array
{
    $id = isset($post['id']) ? (int)$post['id'] : 0;
    $title = trim((string)($post['title'] ?? ''));
    if ($title === '') {
        return [0, '请填写文章标题'];
    }
    $status = (($post['status'] ?? '') === 'draft') ? 'draft' : 'published';
    $categoryId = !empty($post['category_id']) ? (int)$post['category_id'] : null;
    if ($categoryId !== null) {
        $stmt = db()->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([$categoryId]);
        if (!$stmt->fetch()) $categoryId = null;
    }
    $author = trim((string)($post['author'] ?? ''));
    if ($author === '') $author = current_author();
    $content = sanitize_html((string)($post['content'] ?? ''));
    $dateInput = trim((string)($post['publish_date'] ?? ''));
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateInput) ? $dateInput : date('Y-m-d');
    $now = now();
    $publishedAt = $status === 'published' ? $date . ' ' . date('H:i:s') : '';
    $summary = article_summary($content, 130);
    $coverRaw = (string)($post['cover'] ?? '');

    $pdo = db();
    if ($id > 0) {
        $old = get_article($id);
        if (!$old) return [0, '要修改的文章不存在'];
        $oldDir = $old['photo_dir'];
        $newDir = article_photo_dir($title, $date, $id);
        $cover = array_key_exists('cover', $post)
            ? resolve_selected_cover($coverRaw, $oldDir, $id)
            : (string)$old['cover'];
        if ($oldDir !== $newDir) {
            sync_article_photo_dir($id, $title, $date);
            $content = replace_photo_prefix($content, 'photo/' . $oldDir . '/', 'photo/' . $newDir . '/');
            $cover = replace_photo_prefix($cover, 'photo/' . $oldDir . '/', 'photo/' . $newDir . '/');
            $summary = article_summary($content, 130);
        }
        $stmt = $pdo->prepare('UPDATE articles SET
            title = ?, summary = ?, content = ?, author = ?, category_id = ?, cover = ?,
            status = ?, published_at = ?, updated_at = ?, photo_dir = ?
            WHERE id = ?');
        $stmt->execute([
            $title, $summary, $content, $author, $categoryId, $cover,
            $status, $publishedAt !== '' ? $publishedAt : $old['published_at'], $now, $newDir, $id,
        ]);
        // 有图片必须保留封面（未指定或失效时取第一张）；完全没有图片才允许无封面
        enforce_article_cover($id);
        return [$id, ''];
    }

    $dir = article_photo_dir($title, $date);
    // 未选择封面时默认取本次上传的第一张；尚未上传图片则留空
    $cover = resolve_selected_cover($coverRaw, $dir, 0);
    if ($cover === '') {
        $cover = first_pending_cover_path();
    }
    $stmt = $pdo->prepare('INSERT INTO articles
        (title, summary, content, author, category_id, cover, photo_dir, status, views, created_at, updated_at, published_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)');
    $stmt->execute([
        $title, $summary, $content, $author, $categoryId, $cover, $dir, $status, $now, $now, $publishedAt,
    ]);
    $id = (int)$pdo->lastInsertId();
    finalize_pending_uploads($id, $content);
    $summary = article_summary($content, 130);
    $pdo->prepare('UPDATE articles SET content = ?, summary = ? WHERE id = ?')->execute([$content, $summary, $id]);
    enforce_article_cover($id);
    return [$id, ''];
}
