<?php
/**
 * 文章保存（新增/修改/草稿）共用逻辑，含封面图选择与标题/日期联动
 */
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

/** 校验用户选择的封面路径是否属于本文图片目录或本次会话临时目录（公开/私有双目录） */
function resolve_selected_cover(string $raw, array $article, int $articleId): string
{
    $raw = trim(str_replace('\\', '/', $raw));
    if ($raw === '') {
        return '';
    }
    $allowedPrefixes = [];
    $dirPrefix = article_dir_prefix($article);
    if ($dirPrefix !== '') {
        $allowedPrefixes[] = $dirPrefix;
    }
    $photoDir = (string)($article['photo_dir'] ?? '');
    if ($photoDir !== '') {
        foreach (photo_root_rels() as $base) {
            $allowedPrefixes[] = $base . '/' . $photoDir . '/';
        }
    }
    if ($articleId === 0) {
        $token = (string)($_SESSION['eblog_tmp_token'] ?? '');
        $allowedPrefixes[] = 'photo-private/_tmp/' . $token . '/';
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

/** 解析发布表单中的分享范围与指定账号 */
function parse_share_from_post(array $post): array
{
    $scope = (string)($post['share_scope'] ?? 'all');
    if (!in_array($scope, ['all', 'selected', 'private'], true)) {
        $scope = 'all';
    }
    $ids = [];
    if ($scope === 'selected') {
        $raw = $post['share_user_ids'] ?? [];
        if (!is_array($raw)) $raw = [$raw];
        foreach ($raw as $v) {
            $uid = (int)$v;
            if ($uid > 0) $ids[$uid] = $uid;
        }
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = db()->prepare('SELECT id FROM users WHERE is_deactivated = 0 AND id IN (' . $in . ')');
            $stmt->execute(array_values($ids));
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }
    }
    return [$scope, $ids];
}

function save_share_users(int $articleId, string $scope, array $userIds): void
{
    $pdo = db();
    $pdo->prepare('DELETE FROM article_shares WHERE article_id = ?')->execute([$articleId]);
    if ($scope !== 'selected' || !$userIds) {
        return;
    }
    $ownerId = (int)$pdo->query('SELECT COALESCE(user_id, 0) FROM articles WHERE id = ' . $articleId)->fetchColumn();
    $selfId = (int)(current_user()['id'] ?? 0);
    $validIds = array_map('intval', $pdo->query('SELECT id FROM users WHERE is_deactivated = 0')->fetchAll(PDO::FETCH_COLUMN));
    $stmt = $pdo->prepare('INSERT OR IGNORE INTO article_shares (article_id, user_id) VALUES (?, ?)');
    foreach ($userIds as $uid) {
        $uid = (int)$uid;
        // 作者与当前操作者默认可见，不写入分享授权表；已注销账号也不能被分享
        if ($uid <= 0 || $uid === $selfId || ($ownerId > 0 && $uid === $ownerId) || !in_array($uid, $validIds, true)) {
            continue;
        }
        $stmt->execute([$articleId, $uid]);
    }
}

function save_article_from_post(array $post): array
{
    $id = isset($post['id']) ? (int)$post['id'] : 0;
    $u = current_user();
    if ($u === null) {
        return [0, '请先登录'];
    }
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
    list($shareScope, $shareUsers) = parse_share_from_post($post);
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
        if (!can_edit_article($old)) return [0, '你无权修改该文章'];
        $ownerId = (int)($old['user_id'] ?? 0) > 0 ? (int)$old['user_id'] : (int)$u['id'];
        $author = display_nickname($ownerId, current_author());
        $newDir = article_photo_dir($title, $date, $id);
        $cover = array_key_exists('cover', $post)
            ? resolve_selected_cover($coverRaw, $old, $id)
            : (string)$old['cover'];
        // 分享范围变化时相片包在 photo-public / photo-private 之间迁移，同时处理标题/日期改名
        list($oldPrefix, $newPrefix) = sync_article_photo_dir($id, $title, $date, $shareScope);
        if ($oldPrefix !== '' && $newPrefix !== '') {
            $content = replace_photo_prefix($content, $oldPrefix, $newPrefix);
            $cover = replace_photo_prefix($cover, $oldPrefix, $newPrefix);
            $summary = article_summary($content, 130);
        }
        $stmt = $pdo->prepare('UPDATE articles SET
            title = ?, summary = ?, content = ?, author = ?, user_id = ?, share_scope = ?, category_id = ?, cover = ?,
            status = ?, published_at = ?, updated_at = ?, photo_dir = ?
            WHERE id = ?');
        $stmt->execute([
            $title, $summary, $content, $author, $ownerId, $shareScope, $categoryId, $cover,
            $status, $publishedAt !== '' ? $publishedAt : $old['published_at'], $now, $newDir, $id,
        ]);
        save_share_users($id, $shareScope, $shareUsers);
        // 有图片必须保留封面（未指定或失效时取第一张）；完全没有图片才允许无封面
        enforce_article_cover($id);
        return [$id, ''];
    }

    $dir = article_photo_dir($title, $date);
    // 未选择封面时默认取本次上传的第一张；尚未上传图片则留空
    $cover = resolve_selected_cover($coverRaw, ['photo_dir' => $dir, 'share_scope' => $shareScope, 'id' => 0], 0);
    if ($cover === '') {
        $cover = first_pending_cover_path();
    }
    $ownerId = (int)$u['id'];
    $author = display_nickname($ownerId, current_author());
    $stmt = $pdo->prepare('INSERT INTO articles
        (title, summary, content, author, user_id, share_scope, category_id, cover, photo_dir, status, views, created_at, updated_at, published_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)');
    $stmt->execute([
        $title, $summary, $content, $author, $ownerId, $shareScope, $categoryId, $cover, $dir, $status, $now, $now, $publishedAt,
    ]);
    $id = (int)$pdo->lastInsertId();
    save_share_users($id, $shareScope, $shareUsers);
    finalize_pending_uploads($id, $content);
    $summary = article_summary($content, 130);
    $pdo->prepare('UPDATE articles SET content = ?, summary = ? WHERE id = ?')->execute([$content, $summary, $id]);
    enforce_article_cover($id);
    return [$id, ''];
}
