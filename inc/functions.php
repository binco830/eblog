<?php
/**
 * 公共函数：安全过滤、设置、图片处理、文章与相册联动
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function setting(string $key, string $default = ''): string
{
    if (!isset($GLOBALS['eblog_settings_cache'])) {
        $GLOBALS['eblog_settings_cache'] = [];
        foreach (db()->query('SELECT key_name, value FROM settings') as $row) {
            $GLOBALS['eblog_settings_cache'][$row['key_name']] = $row['value'];
        }
    }
    return array_key_exists($key, $GLOBALS['eblog_settings_cache'])
        ? (string)$GLOBALS['eblog_settings_cache'][$key] : $default;
}

function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare('INSERT INTO settings (key_name, value) VALUES (:k, :v)
        ON CONFLICT(key_name) DO UPDATE SET value = excluded.value');
    $stmt->execute([':k' => $key, ':v' => $value]);
    $GLOBALS['eblog_settings_cache'][$key] = $value;
}

function setting_all(): array
{
    $out = [];
    foreach (db()->query('SELECT key_name, value FROM settings') as $row) {
        $out[$row['key_name']] = $row['value'];
    }
    return $out;
}

function redirect(string $url): void
{
    if (!headers_sent()) {
        header('Location: ' . $url);
    }
    echo '<meta http-equiv="refresh" content="0;url=' . h($url) . '">';
    exit;
}

/** 当前登录用户信息（V6 账号体系） */
function current_user(): ?array
{
    $u = $_SESSION['eblog_user'] ?? null;
    return is_array($u) && !empty($u['id']) ? $u : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $u = current_user();
    return $u !== null && !empty($u['is_admin']);
}

function current_nickname(): string
{
    $u = current_user();
    return $u !== null ? (string)$u['nickname'] : '';
}

function current_author(): string
{
    $nick = current_nickname();
    return $nick !== '' ? $nick : '家庭成员';
}

function require_login(string $redirect = ''): void
{
    if (!is_logged_in()) {
        $target = 'login.php' . ($redirect !== '' ? '?redirect=' . rawurlencode($redirect) : '');
        redirect($target);
    }
}

function require_admin(string $redirect = ''): void
{
    if (!is_logged_in()) {
        $target = 'login.php' . ($redirect !== '' ? '?redirect=' . rawurlencode($redirect) : '');
        redirect($target);
    }
    if (!is_admin()) {
        redirect('index.php?denied=1');
    }
}

/* ---------------- V6 第 2 期：归属、分享与图片鉴权 ---------------- */

/** 按 user_id 实时取昵称；用户已删除显示「已注销用户」，无归属时回退到原 author 文本 */
function display_nickname(?int $userId, string $fallback = '家庭成员'): string
{
    if ($userId === null || $userId <= 0) {
        return $fallback !== '' ? $fallback : '家庭成员';
    }
    static $cache = [];
    if (!array_key_exists($userId, $cache)) {
        $stmt = db()->prepare('SELECT nickname FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $name = $stmt->fetchColumn();
        $cache[$userId] = $name !== false ? (string)$name : '已注销用户';
    }
    return $cache[$userId];
}

function article_author_name(array $article): string
{
    return display_nickname(
        isset($article['user_id']) && $article['user_id'] !== null ? (int)$article['user_id'] : null,
        (string)($article['author'] ?? '家庭成员')
    );
}

function comment_author_name(array $comment): string
{
    return display_nickname(
        isset($comment['user_id']) && $comment['user_id'] !== null ? (int)$comment['user_id'] : null,
        (string)($comment['author'] ?? '访客')
    );
}

function attachment_uploader_name(array $att): string
{
    return display_nickname(
        isset($att['user_id']) && $att['user_id'] !== null ? (int)$att['user_id'] : null,
        '家庭成员'
    );
}

function share_scope_label(array $article): string
{
    $scope = (string)($article['share_scope'] ?? 'all');
    if ($scope === 'selected') {
        $ids = article_share_user_ids((int)$article['id']);
        return '指定账号（' . count($ids) . ' 人）';
    }
    return $scope === 'private' ? '仅自己' : '所有用户';
}

/** 指定账号能看到哪些分享范围 */
function article_share_user_ids(int $articleId): array
{
    $stmt = db()->prepare('SELECT user_id FROM article_shares WHERE article_id = ?');
    $stmt->execute([$articleId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** 文章可见性：仅作者本人与显式分享账号可见，管理员不越权 */
function can_view_article(array $article, ?int $viewerId = null): bool
{
    $uid = $viewerId !== null ? $viewerId : (current_user()['id'] ?? null);
    if ($uid === null) {
        return false;
    }
    $ownerId = isset($article['user_id']) && $article['user_id'] !== null ? (int)$article['user_id'] : 0;
    if ($ownerId > 0 && $ownerId === (int)$uid) {
        return true;
    }
    if (($article['status'] ?? 'published') !== 'published') {
        return false;
    }
    $scope = (string)($article['share_scope'] ?? 'all');
    if ($scope === 'all') {
        return true;
    }
    if ($scope === 'selected') {
        $stmt = db()->prepare('SELECT 1 FROM article_shares WHERE article_id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([(int)$article['id'], (int)$uid]);
        return (bool)$stmt->fetchColumn();
    }
    return false;
}

/** 列表页可见文章 SQL 条件（仅已发布 + 分享范围，管理员同样按分享范围过滤） */
function visible_articles_where(string $alias = 'a', ?int $viewerId = null): array
{
    $uid = $viewerId !== null ? $viewerId : (current_user()['id'] ?? 0);
    $prefix = $alias . '.';
    $sql = '(' . $prefix . 'status = \'published\' AND ('
        . $prefix . 'user_id = ? OR ' . $prefix . 'share_scope = \'all\' OR ('
        . $prefix . 'share_scope = \'selected\' AND EXISTS (SELECT 1 FROM article_shares s WHERE s.article_id = '
        . $prefix . 'id AND s.user_id = ?))))';
    return [$sql, [(int)$uid, (int)$uid]];
}

function can_edit_article(array $article): bool
{
    $u = current_user();
    if ($u === null) {
        return false;
    }
    // 管理员同样受分享范围约束：未分享给管理员的文章不可查看、修改或删除
    if (is_admin()) {
        return can_view_article($article, (int)$u['id']);
    }
    $ownerId = isset($article['user_id']) && $article['user_id'] !== null ? (int)$article['user_id'] : 0;
    return $ownerId > 0 && $ownerId === (int)$u['id'];
}

function can_delete_attachment(array $att): bool
{
    $u = current_user();
    if ($u === null) {
        return false;
    }
    $article = get_article((int)($att['article_id'] ?? 0));
    if (!$article || !can_view_article($article, (int)$u['id'])) {
        return false;
    }
    if (is_admin()) {
        return true;
    }
    $ownerId = isset($att['user_id']) && $att['user_id'] !== null ? (int)$att['user_id'] : 0;
    return $ownerId > 0 && $ownerId === (int)$u['id'];
}

function can_delete_comment(array $comment): bool
{
    $u = current_user();
    if ($u === null) {
        return false;
    }
    $article = get_article((int)($comment['article_id'] ?? 0));
    if (!$article || !can_view_article($article, (int)$u['id'])) {
        return false;
    }
    if (is_admin()) {
        return true;
    }
    $ownerId = isset($comment['user_id']) && $comment['user_id'] !== null ? (int)$comment['user_id'] : 0;
    return $ownerId > 0 && $ownerId === (int)$u['id'];
}

/** 输出正文时做安全过滤；HEIC 等浏览器不支持的图片自动改用 JPEG 预览地址 */
function render_article_content(array $article): string
{
    $html = sanitize_html((string)($article['content'] ?? ''));
    $rows = db()->query("SELECT orig_path, view_path FROM attachments
        WHERE view_path <> '' AND (LOWER(orig_path) LIKE '%.heic' OR LOWER(orig_path) LIKE '%.heif')");
    $map = [];
    foreach ($rows->fetchAll() as $r) {
        $o = (string)$r['orig_path'];
        $v = (string)$r['view_path'];
        if ($o !== '' && $o !== $v) {
            $map[path_to_url($o)] = path_to_url($v);
        }
    }
    return $map ? strtr($html, $map) : $html;
}

/** 文章封面显示地址：HEIC 封面改用 JPEG 预览，普通图片保持原图直连 */
function article_cover_url(array $article): string
{
    $cover = (string)($article['cover'] ?? '');
    if ($cover === '') {
        return '';
    }
    $aid = (int)($article['id'] ?? 0);
    if ($aid > 0 && preg_match('/\.(heic|heif)$/i', $cover)) {
        $stmt = db()->prepare('SELECT view_path FROM attachments WHERE article_id = ? AND orig_path = ? LIMIT 1');
        $stmt->execute([$aid, $cover]);
        $view = (string)$stmt->fetchColumn();
        if ($view !== '') {
            $cover = $view;
        }
    }
    return path_to_url($cover);
}

/** 公开/私有照片根目录：全员公开（share_scope=all）进 photo-public，其余进 photo-private */
function photo_base_rel(string $scope): string
{
    return $scope === 'all' ? 'photo-public' : 'photo-private';
}

function photo_roots(): array
{
    return [EBLOG_PHOTO_PUBLIC, EBLOG_PHOTO_PRIVATE];
}

function photo_root_rels(): array
{
    return ['photo-public', 'photo-private'];
}

/** 临时上传区位于私有根目录下，文章发布前均视为私有 */
function photo_tmp_root(): string
{
    return EBLOG_PHOTO_PRIVATE . DIRECTORY_SEPARATOR . '_tmp';
}

/* ---------------- V8.5 派生图缓存：从相片原图目录分离到 photo-cache/public|private ---------------- */

/** 派生图缓存的两个根目录（绝对路径） */
function derived_roots(): array
{
    return [EBLOG_CACHE_PUBLIC, EBLOG_CACHE_PRIVATE];
}

/** 派生图缓存的两个根目录（站点相对路径） */
function derived_root_rels(): array
{
    return ['photo-cache/public', 'photo-cache/private'];
}

/** 由原图相对路径推导对应的派生图缓存根目录（public / private） */
function derived_root_for_orig(string $origRel): string
{
    $norm = str_replace('\\', '/', ltrim($origRel, '/'));
    return strpos($norm, 'photo-public/') === 0 ? 'photo-cache/public' : 'photo-cache/private';
}

/** 由原图相对路径得到派生图所在目录（保留文章相片文件夹层级） */
function derived_dir_rel(string $origRel): string
{
    $norm = str_replace('\\', '/', ltrim($origRel, '/'));
    $isPublic = strpos($norm, 'photo-public/') === 0;
    $root = $isPublic ? 'photo-public/' : 'photo-private/';
    $cacheRoot = $isPublic ? 'photo-cache/public' : 'photo-cache/private';
    $sub = substr($norm, strlen($root));
    $dir = dirname($sub);
    return ($dir === '' || $dir === '.') ? $cacheRoot : $cacheRoot . '/' . $dir;
}

/** 由原图相对路径得到浏览大图、缩略图的缓存相对路径 */
function derived_view_rel(string $origRel): string
{
    $stem = eb_filename_no_ext(eb_basename($origRel));
    return derived_dir_rel($origRel) . '/view_' . $stem . '.jpg';
}

function derived_thumb_rel(string $origRel): string
{
    $stem = eb_filename_no_ext(eb_basename($origRel));
    return derived_dir_rel($origRel) . '/thumb_' . $stem . '.jpg';
}

/** 由相片前缀（photo-public/xxx/ 或 photo-private/xxx/）推导派生图前缀 */
function derived_prefix_from_photo_prefix(string $photoPrefix): string
{
    $norm = str_replace('\\', '/', $photoPrefix);
    if ($norm === '') {
        return '';
    }
    $root = strpos($norm, 'photo-public/') === 0 ? 'photo-cache/public' : 'photo-cache/private';
    $dir = substr($norm, strpos($norm, '/') + 1);
    return $root . '/' . $dir;
}

/** 确保派生图缓存目录存在，返回绝对路径 */
function ensure_derived_dir(string $origRel): string
{
    $abs = abs_from_rel(derived_dir_rel($origRel));
    if ($abs !== '' && !is_dir($abs)) {
        @mkdir($abs, 0755, true);
    }
    return $abs;
}

/** 文章图片目录相对路径（photo-public / photo-private 前缀） */
function article_dir_rel(array $article): string
{
    $dir = (string)($article['photo_dir'] ?? '');
    if ($dir === '' || strpos($dir, '..') !== false || strpos($dir, '/') !== false || strpos($dir, '\\') !== false) {
        return '';
    }
    return photo_base_rel((string)($article['share_scope'] ?? 'all')) . '/' . $dir;
}

/** 文章图片目录绝对路径 */
function article_dir_abs(array $article): string
{
    $rel = article_dir_rel($article);
    return $rel === '' ? '' : abs_from_rel($rel);
}

function article_dir_prefix(array $article): string
{
    $rel = article_dir_rel($article);
    return $rel === '' ? '' : $rel . '/';
}

/** 在正文 HTML 中替换图片目录前缀，同时兼容已 URL 编码的路径 */
function replace_photo_prefix(string $text, string $oldPrefix, string $newPrefix): string
{
    $enc = function (string $p): string {
        return implode('/', array_map('rawurlencode', explode('/', $p)));
    };
    return str_replace([$oldPrefix, $enc($oldPrefix)], [$newPrefix, $enc($newPrefix)], $text);
}

function path_to_url(string $rel): string
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '') {
        return '';
    }
    return implode('/', array_map('rawurlencode', explode('/', $rel)));
}

function abs_from_rel(string $rel): string
{
    $rel = str_replace('\\', '/', ltrim($rel, '/'));
    $root = str_replace('\\', '/', EBLOG_ROOT);
    $abs = str_replace('\\', '/', $root . '/' . $rel);
    if (strpos($abs, $root . '/') !== 0) {
        return '';
    }
    return str_replace('/', DIRECTORY_SEPARATOR, $abs);
}

function rel_from_abs(string $abs): string
{
    $abs = str_replace('\\', '/', $abs);
    $root = str_replace('\\', '/', EBLOG_ROOT) . '/';
    if (strpos($abs, $root) !== 0) {
        return '';
    }
    return substr($abs, strlen($root));
}

/** 不依赖 locale 的文件名辅助函数（兼容 Windows PHP 7.3 下的中文路径） */
function eb_basename(string $path): string
{
    $p = str_replace('\\', '/', $path);
    $pos = strrpos($p, '/');
    return $pos === false ? $p : substr($p, $pos + 1);
}

function eb_filename_no_ext(string $name): string
{
    $pos = strrpos($name, '.');
    return $pos === false ? $name : substr($name, 0, $pos);
}

function eb_ext(string $name): string
{
    $pos = strrpos($name, '.');
    return $pos === false ? '' : substr($name, $pos + 1);
}

/** 清理文件名中的非法字符，保留中文 */
function clean_filename(string $name, int $maxLen = 60): string
{
    $name = str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|', "\r", "\n", "\t"], '', $name);
    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
    $name = trim($name, " .　");
    if (function_exists('mb_substr')) {
        $name = mb_substr($name, 0, $maxLen, 'UTF-8');
    } else {
        $name = substr($name, 0, $maxLen * 3);
    }
    return trim($name, " .　");
}

/** 文章图片文件夹命名规则：相片年.月.日-完整文章标题（不再按 10 字截断；仅做文件系统安全上限保护） */
function article_photo_dir(string $title, string $date, int $excludeId = 0): string
{
    $datePart = substr($date, 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datePart)) {
        $datePart = date('Y-m-d');
    }
    $datePart = str_replace('-', '.', $datePart);
    $titlePart = clean_filename($title, 120);
    $titlePart = trim($titlePart, " .　-");
    if ($titlePart === '') {
        $titlePart = '未命名';
    }
    $base = '相片' . $datePart . '-' . $titlePart;
    $dir = $base;
    $i = 2;
    $stmt = db()->prepare('SELECT id FROM articles WHERE photo_dir = ? AND id <> ?');
    while (true) {
        $stmt->execute([$dir, $excludeId]);
        $dirExists = false;
        foreach (photo_roots() as $root) {
            if (is_dir($root . DIRECTORY_SEPARATOR . $dir)) {
                $dirExists = true;
                break;
            }
        }
        if (!$stmt->fetch() && !$dirExists) {
            break;
        }
        $dir = $base . '-' . $i;
        $i++;
    }
    return $dir;
}

/** 只保留安全的样式属性，防止 style 注入 */
function sanitize_style(string $style): string
{
    $allowedProps = [
        'color', 'background-color', 'font-size', 'font-family', 'font-weight', 'font-style',
        'text-decoration', 'text-align', 'line-height', 'vertical-align', 'width', 'height',
        'max-width', 'margin', 'margin-left', 'margin-right', 'margin-top', 'margin-bottom',
        'padding', 'display', 'float', 'clear', 'border', 'border-radius',
    ];
    $out = [];
    foreach (explode(';', $style) as $part) {
        $part = trim($part);
        if ($part === '' || strpos($part, ':') === false) {
            continue;
        }
        list($prop, $val) = explode(':', $part, 2);
        $prop = strtolower(trim($prop));
        $val = trim($val);
        if (!in_array($prop, $allowedProps, true)) {
            continue;
        }
        if (preg_match('/expression|url\s*\(|@import|javascript|behavior|\\\\|<\/?/i', $val)) {
            continue;
        }
        if (!preg_match('/^[#a-zA-Z0-9.,%\s\/\'"()+\-*!]+$/', $val)) {
            continue;
        }
        $out[] = $prop . ': ' . $val;
    }
    return implode('; ', $out);
}

/** 严格 HTML 白名单过滤，防止评论/正文 XSS */
function sanitize_html(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    $allowedTags = [
        'p', 'br', 'div', 'span', 'font', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'sub', 'sup',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'a', 'img', 'video', 'hr', 'table', 'thead', 'tbody', 'tr', 'td', 'th', 'figure', 'figcaption'
    ];
    $styleTags = ['div', 'span', 'p', 'font', 'strong', 'b', 'em', 'i', 'u', 's', 'del',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'blockquote', 'td', 'th', 'figcaption'];
    $allowedAttrs = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'style'],
        'video' => ['src', 'poster', 'controls', 'preload', 'width', 'height', 'style'],
        'font' => ['color', 'face', 'size'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
    ];
    foreach ($styleTags as $tag) {
        $allowedAttrs[$tag][] = 'style';
    }
    $dropWithContent = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'button', 'svg'];

    if (!class_exists('DOMDocument')) {
        return strip_tags($html, '<p><br><strong><b><em><i><u><a><img><ul><ol><li><h1><h2><h3><h4><blockquote>');
    }

    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->loadHTML('<div><meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html . '</div>',
        LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->documentElement;

    $walk = function (DOMNode $node) use (&$walk, $allowedTags, $allowedAttrs, $dropWithContent): void {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, $dropWithContent, true)) {
                $node->removeChild($child);
                continue;
            }
            if (!in_array($tag, $allowedTags, true)) {
                // 保留文字内容，去掉未知标签
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $allowed = $allowedAttrs[$tag] ?? [];
            $attrs = [];
            foreach ($child->attributes as $attr) {
                $attrs[] = $attr;
            }
            foreach ($attrs as $attr) {
                $an = strtolower($attr->name);
                $av = trim($attr->value);
                if (strpos($an, 'on') === 0 || !in_array($an, $allowed, true)) {
                    $child->removeAttribute($attr->name);
                    continue;
                }
                if (($an === 'href' || $an === 'src')) {
                    $lower = strtolower(preg_replace('/\s+/', '', $av));
                    if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'vbscript:') === 0 || strpos($lower, 'data:') === 0) {
                        $child->removeAttribute($attr->name);
                        continue;
                    }
                    if ($an === 'src' && !preg_match('#^(photo-public/|photo-private/|photo-cache/|https?://|/)#i', $av)) {
                        $child->removeAttribute($attr->name);
                        continue;
                    }
                }
                if ($an === 'poster' && !preg_match('#^(photo-public/|photo-private/|photo-cache/|assets/|https?://|/)#i', $av)) {
                    $child->removeAttribute($attr->name);
                    continue;
                }
                if ($an === 'style') {
                    $safe = sanitize_style($av);
                    if ($safe === '') {
                        $child->removeAttribute($attr->name);
                    } else {
                        $child->setAttribute('style', $safe);
                    }
                    continue;
                }
                if ($an === 'color' && !preg_match('/^#[0-9a-fA-F]{3,8}$|^[a-zA-Z]+$/', $av)) {
                    $child->removeAttribute($attr->name);
                    continue;
                }
                if ($an === 'face' && !preg_match('/^[\w\s,\-]+$/u', $av)) {
                    $child->removeAttribute($attr->name);
                    continue;
                }
                if ($an === 'target' && $av === '_blank') {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }
            $walk($child);
        }
    };
    $walk($root);

    $out = '';
    foreach ($root->childNodes as $child) {
        if ($child instanceof DOMElement && strtolower($child->tagName) === 'meta') {
            continue;
        }
        $out .= $doc->saveHTML($child);
    }
    return trim($out);
}

function article_summary(string $content, int $len = 130): string
{
    $text = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? '';
    $text = trim($text);
    if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $len) {
        return mb_substr($text, 0, $len, 'UTF-8') . ' ...';
    }
    if (!function_exists('mb_strlen') && strlen($text) > $len * 3) {
        return substr($text, 0, $len * 3) . ' ...';
    }
    return $text;
}

/** 文章发布时间（草稿回退到创建时间） */
function article_pub_time(array $article): string
{
    return (string)(($article['published_at'] ?? '') !== '' ? $article['published_at'] : ($article['created_at'] ?? ''));
}

/** 拆分为日期与时间用于时间轴展示 */
function timeline_date_parts(string $datetime): array
{
    $date = substr($datetime, 0, 10);
    $time = strlen($datetime) >= 16 ? substr($datetime, 11, 5) : '';
    return [$date, $time];
}

/** 检测动图：动画 GIF 或带 ANIM 块的动画 WebP */
function is_animated_image(string $abs, int $type): bool
{
    $data = @file_get_contents($abs, false, null, 0, 1048576);
    if ($data === false || $data === '') {
        return false;
    }
    if ($type === IMAGETYPE_GIF) {
        // 按 GIF 块结构解析，统计图像描述符数量（>=2 帧即动图），避免误判压缩数据
        $len = strlen($data);
        if (substr($data, 0, 6) !== 'GIF87a' && substr($data, 0, 6) !== 'GIF89a') {
            return false;
        }
        $packed = ord($data[10] ?? "\x00");
        $pos = 13 + (($packed & 0x80) ? 3 * (1 << (($packed & 0x07) + 1)) : 0);
        $frames = 0;
        while ($pos < $len) {
            $b = ord($data[$pos]);
            if ($b === 0x3B) {
                break;
            }
            if ($b === 0x2C) {
                $frames++;
                if ($frames >= 2) return true;
                $pos += 10; // 图像描述符 0x2C + 9 字节
                $lp = ord($data[$pos - 1] ?? "\x00");
                if ($lp & 0x80) {
                    $pos += 3 * (1 << (($lp & 0x07) + 1));
                }
                $pos++; // LZW 最小码长
                // 跳过图像数据子块
                while ($pos < $len) {
                    $sz = ord($data[$pos]);
                    $pos += 1 + $sz;
                    if ($sz === 0) break;
                }
                continue;
            }
            if ($b === 0x21) {
                $pos += 2; // 0x21 + 标签
                while ($pos < $len) {
                    $sz = ord($data[$pos]);
                    $pos += 1 + $sz;
                    if ($sz === 0) break;
                }
                continue;
            }
            $pos++;
        }
        return false;
    }
    if ($type === IMAGETYPE_WEBP && substr($data, 12, 4) === 'VP8X') {
        // VP8X 标志字节第 2 位为动画标志
        $flags = ord($data[20] ?? "\x00");
        return ($flags & 0x02) !== 0;
    }
    return false;
}

function get_categories(): array
{
    return db()->query('SELECT * FROM categories ORDER BY sort_order ASC, id ASC')->fetchAll();
}

function get_category_name(?int $id): string
{
    if (!$id) {
        return '未分类';
    }
    $stmt = db()->prepare('SELECT name FROM categories WHERE id = ?');
    $stmt->execute([$id]);
    $name = $stmt->fetchColumn();
    return $name ? (string)$name : '未分类';
}

function get_article(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** 读取照片 EXIF 拍摄时间，统一返回 YYYY-MM-DD HH:MM:SS，失败返回空串 */
function exif_taken_at(string $abs): string
{
    if (!is_file($abs)) {
        return '';
    }
    // 优先使用 exif 扩展（上传临时文件可能无图片扩展名，交由解析器按文件头判断）
    if (function_exists('exif_read_data')) {
        $data = @exif_read_data($abs, 'ANY', true, false);
        if (is_array($data)) {
            $candidates = [
                $data['EXIF']['DateTimeOriginal'] ?? '',
                $data['EXIF']['DateTimeDigitized'] ?? '',
                $data['IFD0']['DateTime'] ?? '',
                $data['DateTimeOriginal'] ?? '',
                $data['DateTime'] ?? '',
            ];
            foreach ($candidates as $v) {
                if (preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}:\d{2}:\d{2})$/', trim((string)$v), $m)) {
                    return $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4];
                }
            }
        }
    }

    // 回退：纯 PHP 解析 EXIF 的 TIFF IFD，不依赖 exif 扩展（兼容 JPEG APP1 与 HEIC Exif 盒）
    $raw = @file_get_contents($abs, false, null, 0, 524288);
    if ($raw === false || strlen($raw) < 20) {
        return '';
    }
    $tiff = '';
    if (substr($raw, 0, 2) === "\xFF\xD8") {
        $pos = 2;
        $len = strlen($raw);
        while ($pos + 4 <= $len) {
            if ($raw[$pos] !== "\xFF") {
                $pos++;
                continue;
            }
            $marker = ord($raw[$pos + 1]);
            if ($marker === 0xD8 || $marker === 0xD9 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $pos += 2;
                continue;
            }
            $segLen = unpack('n', substr($raw, $pos + 2, 2))[1];
            if ($segLen < 2 || $pos + 2 + $segLen > $len) {
                break;
            }
            if ($marker === 0xE1 && substr($raw, $pos + 4, 6) === "Exif\0\0") {
                $tiff = substr($raw, $pos + 10, $segLen - 8);
                break;
            }
            $pos += 2 + $segLen;
        }
    } else {
        $exifPos = strpos($raw, "Exif\0\0");
        if ($exifPos !== false) {
            $tiff = substr($raw, $exifPos + 6, 262144);
        }
    }
    return parse_exif_tiff_date($tiff);
}

/** 从 TIFF/EXIF 二进制中读取拍摄时间，返回 YYYY-MM-DD HH:MM:SS 或空串 */
function parse_exif_tiff_date(string $tiff): string
{
    if ($tiff === '' || strlen($tiff) < 8) {
        return '';
    }
    $byteOrder = substr($tiff, 0, 2);
    if ($byteOrder === 'II') {
        $fmt = 'v';
    } elseif ($byteOrder === 'MM') {
        $fmt = 'n';
    } else {
        return '';
    }
    if (unpack($fmt, substr($tiff, 2, 2))[1] !== 42) {
        return '';
    }
    $ifd0Off = unpack($fmt, substr($tiff, 4, 4))[1];
    $readIfd = function (int $off) use ($tiff, $fmt): array {
        $out = [];
        if ($off + 2 > strlen($tiff)) {
            return $out;
        }
        $cnt = unpack($fmt, substr($tiff, $off, 2))[1];
        for ($i = 0; $i < $cnt; $i++) {
            $e = $off + 2 + $i * 12;
            if ($e + 12 > strlen($tiff)) {
                break;
            }
            $tag = unpack($fmt, substr($tiff, $e, 2))[1];
            $type = unpack($fmt, substr($tiff, $e + 2, 2))[1];
            $num = unpack($fmt, substr($tiff, $e + 4, 4))[1];
            if ($type === 2 && $num <= 64) {
                $strOff = $num <= 4 ? ($e + 8) : unpack($fmt, substr($tiff, $e + 8, 4))[1];
                $out[$tag] = trim(rtrim(substr($tiff, $strOff, $num), "\0"));
            } elseif ($type === 4 && $num === 1) {
                $out[$tag] = unpack($fmt, substr($tiff, $e + 8, 4))[1];
            }
        }
        return $out;
    };
    $ifd0 = $readIfd($ifd0Off);
    $dateStr = '';
    if (isset($ifd0[0x8769])) {
        $exifIfd = $readIfd((int)$ifd0[0x8769]);
        $dateStr = (string)($exifIfd[0x9003] ?? ($exifIfd[0x9002] ?? ''));
    }
    if ($dateStr === '') {
        $dateStr = (string)($ifd0[0x0132] ?? '');
    }
    if (preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}:\d{2}:\d{2})$/', $dateStr, $m)) {
        return $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4];
    }
    return '';
}

/** 是否为 HEIC / HEIF 扩展名 */
function is_heic_ext(string $name): bool
{
    return in_array(strtolower(eb_ext($name)), ['heic', 'heif'], true);
}

/** 通过 ftyp 文件头识别 HEIC / HEIF / AVIF 容器（不依赖扩展名） */
function is_heic_file(string $abs): bool
{
    if (!is_file($abs)) {
        return false;
    }
    $fp = @fopen($abs, 'rb');
    if (!$fp) {
        return false;
    }
    $head = fread($fp, 64);
    fclose($fp);
    if ($head === false || strlen($head) < 12 || substr($head, 4, 4) !== 'ftyp') {
        return false;
    }
    $brands = ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'msf1', 'heif', 'avif'];
    if (in_array(substr($head, 8, 4), $brands, true)) {
        return true;
    }
    $compat = substr($head, 16, 32);
    foreach ($brands as $b) {
        if (strpos($compat, $b) !== false) {
            return true;
        }
    }
    return false;
}

/** 查找系统可用的 HEIC 解码命令：heif-convert（Docker 自带）或 ffmpeg */
function heic_decoder_command(): string
{
    static $cmd = null;
    if ($cmd !== null) {
        return $cmd;
    }
    $cmd = '';
    if (function_exists('exec')) {
        $which = (defined('PHP_OS_FAMILY') && PHP_OS_FAMILY === 'Windows') ? 'where' : 'command -v';
        foreach (['heif-convert', 'ffmpeg'] as $bin) {
            $out = [];
            $code = 0;
            @exec($which . ' ' . $bin . ' 2>&1', $out, $code);
            if ($code === 0 && $out) {
                $cmd = $bin;
                break;
            }
        }
    }
    return $cmd;
}

/** 将 HEIC/HEIF 原图转换为浏览器可看的 JPEG 预览；失败返回 false */
function heic_to_jpeg(string $srcAbs, string $destAbs): bool
{
    if (!is_file($srcAbs)) {
        return false;
    }
    $bin = heic_decoder_command();
    if ($bin === '') {
        return false;
    }
    $src = escapeshellarg($srcAbs);
    $dst = escapeshellarg($destAbs);
    $cmd = $bin === 'heif-convert'
        ? 'heif-convert -q 90 ' . $src . ' ' . $dst
        : 'ffmpeg -y -loglevel error -i ' . $src . ' -frames:v 1 -q:v 2 ' . $dst;
    $out = [];
    $code = 0;
    @exec($cmd . ' 2>&1', $out, $code);
    clearstatcache(true, $destAbs);
    if ($code !== 0 || !is_file($destAbs) || (int)@filesize($destAbs) < 100) {
        return false;
    }
    $info = @getimagesize($destAbs);
    return $info && in_array((int)$info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true);
}

/** 浏览器可播放的视频扩展名 */
function video_ext_from_name(string $name): string
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm', 'ogv', 'ogg', 'mov', 'm4v'], true) ? $ext : '';
}

/** 简单校验视频文件头，避免把其它文件改扩展名上传 */
function looks_like_video(string $abs, string $ext): bool
{
    $head = @file_get_contents($abs, false, null, 0, 16);
    if ($head === false || strlen($head) < 8) {
        return false;
    }
    if (in_array($ext, ['mp4', 'm4v', 'mov'], true)) {
        return strpos($head, 'ftyp') !== false || in_array(substr($head, 4, 4), ['moov', 'mdat', 'wide', 'free'], true);
    }
    if ($ext === 'webm') {
        return substr($head, 0, 4) === "\x1A\x45\xDF\xA3";
    }
    if (in_array($ext, ['ogv', 'ogg'], true)) {
        return substr($head, 0, 4) === 'OggS';
    }
    return false;
}

/** 分批回填历史照片的 EXIF 拍摄时间，避免一次性扫描大量文件 */
function backfill_exif_taken_at(int $limit = 30): int
{
    $pdo = db();
    $stmt = $pdo->prepare("SELECT id, orig_path FROM attachments WHERE exif_checked = 0 AND media_type = 'image' LIMIT ?");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return 0;
    }
    $upd = $pdo->prepare('UPDATE attachments SET taken_at = ?, exif_checked = 1 WHERE id = ?');
    foreach ($rows as $r) {
        $abs = abs_from_rel((string)$r['orig_path']);
        $upd->execute([$abs !== '' ? exif_taken_at($abs) : '', $r['id']]);
    }
    return count($rows);
}

function maybe_backfill_exif(): void
{
    if (setting('exif_backfill_done', '') === '1') {
        return;
    }
    $n = backfill_exif_taken_at(30);
    if ($n < 30) {
        set_setting('exif_backfill_done', '1');
    }
}

function get_attachments(int $articleId): array
{
    // 有 EXIF 拍摄时间的按拍摄时间从早到晚，无拍摄时间的回退到上传时间；封面排首位
    $stmt = db()->prepare("SELECT * FROM attachments WHERE article_id = ?
        ORDER BY is_cover DESC, COALESCE(NULLIF(taken_at, ''), created_at) ASC, sort_order ASC, id ASC");
    $stmt->execute([$articleId]);
    return $stmt->fetchAll();
}

function get_comments(int $articleId): array
{
    $stmt = db()->prepare('SELECT * FROM comments WHERE article_id = ? ORDER BY id ASC');
    $stmt->execute([$articleId]);
    return $stmt->fetchAll();
}

function count_comments(int $articleId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM comments WHERE article_id = ?');
    $stmt->execute([$articleId]);
    return (int)$stmt->fetchColumn();
}

/** 递归删除目录（限定在照片与派生图缓存根目录内） */
function rrmdir(string $dir): bool
{
    $target = str_replace('\\', '/', realpath($dir) ?: $dir);
    if ($target === '') {
        return false;
    }
    $inside = false;
    foreach (array_merge(photo_roots(), derived_roots()) as $root) {
        $photoRoot = str_replace('\\', '/', realpath($root) ?: $root);
        if (strpos($target, $photoRoot . '/') === 0) {
            $inside = true;
            break;
        }
    }
    if (!$inside) {
        return false;
    }
    if (!is_dir($target)) {
        return true;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    return @rmdir($target);
}

/** 递归复制目录（用于跨根目录迁移文章相片包） */
function copy_dir_recursive(string $src, string $dst): bool
{
    if (!is_dir($src)) {
        return false;
    }
    if (!is_dir($dst) && !@mkdir($dst, 0755, true)) {
        return false;
    }
    foreach (scandir($src) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $s = $src . DIRECTORY_SEPARATOR . $name;
        $d = $dst . DIRECTORY_SEPARATOR . $name;
        if (is_dir($s)) {
            if (!copy_dir_recursive($s, $d)) {
                return false;
            }
        } elseif (is_file($s) && !@copy($s, $d)) {
            return false;
        }
    }
    return true;
}

/** 删除文章及关联文本、插图、附件图片、评论、图片目录 */
function delete_article_cascade(int $id): bool
{
    $article = get_article($id);
    if (!$article) {
        return false;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM comments WHERE article_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM attachments WHERE article_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM article_shares WHERE article_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM articles WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $dirAbs = article_dir_abs($article);
    if ($dirAbs !== '') {
        rrmdir($dirAbs);
    }
    // 同步删除独立的派生图缓存目录
    $firstOrig = db()->prepare('SELECT orig_path FROM attachments WHERE article_id = ? LIMIT 1');
    $firstOrig->execute([$id]);
    $sample = (string)$firstOrig->fetchColumn();
    if ($sample === '' && $dirAbs !== '') {
        $sample = rel_from_abs($dirAbs) . '/placeholder.jpg';
    }
    if ($sample !== '') {
        rrmdir(abs_from_rel(derived_dir_rel($sample)));
    }
    return true;
}

/** 目录迁移时重映射单条附件路径 */
function remap_article_photo_path(string $rel, string $oldPrefix, string $newPrefix, string $oldDerivedPrefix, string $newDerivedPrefix): string
{
    if ($rel === '') {
        return '';
    }
    $norm = str_replace('\\', '/', $rel);
    if ($oldDerivedPrefix !== '' && $newDerivedPrefix !== '' && strpos($norm, $oldDerivedPrefix) === 0) {
        return $newDerivedPrefix . substr($norm, strlen($oldDerivedPrefix));
    }
    if ($oldPrefix !== '' && $newPrefix !== '' && strpos($norm, $oldPrefix) === 0) {
        return $newPrefix . substr($norm, strlen($oldPrefix));
    }
    return $rel;
}

/** 文章标题、发布日期或分享范围变化时，同步重命名/迁移相片目录与派生图缓存，并更新附件路径；返回 [旧前缀, 新前缀] */
function sync_article_photo_dir(int $id, string $title, string $date, string $newScope = ''): array
{
    $article = get_article($id);
    if (!$article) {
        return ['', ''];
    }
    $oldPrefix = article_dir_prefix($article);
    $scope = $newScope !== '' ? $newScope : (string)($article['share_scope'] ?? 'all');
    $newDir = article_photo_dir($title, $date, $id);
    $newPrefix = $newDir !== '' ? photo_base_rel($scope) . '/' . $newDir . '/' : '';
    if ($oldPrefix === $newPrefix) {
        return ['', ''];
    }
    $oldDerivedPrefix = derived_prefix_from_photo_prefix($oldPrefix);
    $newDerivedPrefix = derived_prefix_from_photo_prefix($newPrefix);
    $moveDir = function (string $oldP, string $newP): void {
        $oldAbs = $oldP !== '' ? abs_from_rel(rtrim($oldP, '/')) : '';
        $newAbs = $newP !== '' ? abs_from_rel(rtrim($newP, '/')) : '';
        if ($oldAbs === '' || $newAbs === '' || !is_dir($oldAbs) || is_dir($newAbs)) {
            return;
        }
        $parent = dirname($newAbs);
        if (!is_dir($parent)) {
            @mkdir($parent, 0755, true);
        }
        if (!@rename($oldAbs, $newAbs) && copy_dir_recursive($oldAbs, $newAbs)) {
            rrmdir($oldAbs);
        }
    };
    $moveDir($oldPrefix, $newPrefix);
    $moveDir($oldDerivedPrefix, $newDerivedPrefix);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE articles SET photo_dir = ? WHERE id = ?')->execute([$newDir, $id]);
        $rows = $pdo->prepare('SELECT * FROM attachments WHERE article_id = ?');
        $rows->execute([$id]);
        $upd = $pdo->prepare('UPDATE attachments SET orig_path = ?, view_path = ?, thumb_path = ? WHERE id = ?');
        foreach ($rows->fetchAll() as $row) {
            $upd->execute([
                remap_article_photo_path($row['orig_path'], $oldPrefix, $newPrefix, $oldDerivedPrefix, $newDerivedPrefix),
                remap_article_photo_path($row['view_path'], $oldPrefix, $newPrefix, $oldDerivedPrefix, $newDerivedPrefix),
                remap_article_photo_path($row['thumb_path'], $oldPrefix, $newPrefix, $oldDerivedPrefix, $newDerivedPrefix),
                $row['id'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return [$oldPrefix, $newPrefix];
}

/* ---------------- 图片处理 ---------------- */

/** 人类可读的文件容量 */
function eb_size_label(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024, 1) . ' KB';
    }
    return max(0, $bytes) . ' B';
}

/** 读取图片尺寸字符串（如 2160×3840），视频或无尺寸时返回空串 */
function eb_image_dims(string $abs): string
{
    if ($abs === '' || !is_file($abs)) {
        return '';
    }
    $info = @getimagesize($abs);
    return ($info && !empty($info[0]) && !empty($info[1]))
        ? (int)$info[0] . '×' . (int)$info[1]
        : '';
}

/** 输出附件原图与预览图的尺寸、容量 data 属性，供灯箱展示 */
function eb_media_info_attrs(array $att): string
{
    $origRel = (string)($att['orig_path'] ?? '');
    $viewRel = (string)($att['view_path'] ?? '');
    $origAbs = $origRel !== '' ? abs_from_rel($origRel) : '';
    $viewAbs = $viewRel !== '' ? abs_from_rel($viewRel) : $origAbs;
    $origBytes = ($origAbs !== '' && is_file($origAbs)) ? (int)@filesize($origAbs) : 0;
    $viewBytes = ($viewAbs !== '' && is_file($viewAbs)) ? (int)@filesize($viewAbs) : $origBytes;
    $origDim = eb_image_dims($origAbs);
    if ($origDim === '' && $viewAbs !== $origAbs) {
        $origDim = eb_image_dims($viewAbs);
    }
    return ' data-orig-dim="' . h($origDim) . '"'
        . ' data-orig-bytes="' . $origBytes . '"'
        . ' data-orig-size="' . h(eb_size_label($origBytes)) . '"'
        . ' data-view-dim="' . h(eb_image_dims($viewAbs)) . '"'
        . ' data-view-bytes="' . $viewBytes . '"'
        . ' data-view-size="' . h(eb_size_label($viewBytes)) . '"';
}

function load_image_resource(string $abs, int $type)
{
    switch ($type) {
        case IMAGETYPE_JPEG: return @imagecreatefromjpeg($abs);
        case IMAGETYPE_PNG:  return @imagecreatefrompng($abs);
        case IMAGETYPE_GIF:  return @imagecreatefromgif($abs);
        case IMAGETYPE_WEBP: return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($abs) : false;
        case IMAGETYPE_BMP:  return function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($abs) : false;
        default: return false;
    }
}

/**
 * 大于 5MB 的静态图片压缩到约原体积的 70%（即减少约 30%）
 * 优先保画质：从高 JPEG 质量开始查找最接近 70% 的结果；仍偏大才小幅等比缩小尺寸，不再继续降画质
 */
function compress_to_limit(string $abs): array
{
    $size = @filesize($abs);
    if ($size === false || $size <= EBLOG_MAX_IMAGE_BYTES) {
        return [$abs, false];
    }
    $info = @getimagesize($abs);
    if (!$info) {
        return [$abs, false];
    }
    $src = load_image_resource($abs, (int)$info[2]);
    if (!$src) {
        return [$abs, false];
    }
    $origW = imagesx($src);
    $origH = imagesy($src);
    // 仅对超超大图先等比缩小，控制 GD 内存并保留足够细节
    $scale = min(1.0, 6000 / max(1, $origW, $origH));
    $w = max(1, (int)round($origW * $scale));
    $h = max(1, (int)round($origH * $scale));
    $work = imagecreatetruecolor($w, $h);
    imagefill($work, 0, 0, imagecolorallocate($work, 255, 255, 255));
    imagecopyresampled($work, $src, 0, 0, 0, 0, $w, $h, $origW, $origH);
    imagedestroy($src);

    // 目标体积：原图约 70%，避免过度压缩
    $target = (int)round($size * 0.70);
    $tmp = $abs . '.compress.jpg';
    $final = null;
    // 在 JPEG 质量 85~100 之间二分查找满足 70% 目标的最高画质，尽量贴近目标体积
    $lo = 85;
    $hi = 100;
    $bestQ = null;
    while ($lo <= $hi) {
        $mid = (int)round(($lo + $hi) / 2);
        imagejpeg($work, $tmp, $mid);
        clearstatcache(true, $tmp);
        $s = @filesize($tmp);
        if ($s !== false && $s <= $target) {
            $bestQ = $mid;
            $lo = $mid + 1;
        } else {
            $hi = $mid - 1;
        }
    }
    if ($bestQ !== null) {
        imagejpeg($work, $tmp, $bestQ);
        clearstatcache(true, $tmp);
        $final = $tmp;
    }
    // 质量 85 仍大于 70%：保持质量 90，每次等比缩小 10% 尺寸
    for ($i = 0; $final === null && $i < 12; $i++) {
        $cw = imagesx($work);
        $ch = imagesy($work);
        $nw = max(1200, (int)round($cw * 0.90));
        $nh = max(900, (int)round($ch * 0.90));
        if ($nw === $cw && $nh === $ch) {
            break;
        }
        $smaller = imagecreatetruecolor($nw, $nh);
        imagefill($smaller, 0, 0, imagecolorallocate($smaller, 255, 255, 255));
        imagecopyresampled($smaller, $work, 0, 0, 0, 0, $nw, $nh, $cw, $ch);
        imagedestroy($work);
        $work = $smaller;
        imagejpeg($work, $tmp, 90);
        clearstatcache(true, $tmp);
        if (@filesize($tmp) <= $target) {
            $final = $tmp;
            break;
        }
    }
    imagedestroy($work);
    if ($final === null) {
        @unlink($tmp);
        return [$abs, false];
    }
    $ext = strtolower(eb_ext($abs));
    $targetPath = $ext === 'jpg' || $ext === 'jpeg' ? $abs : preg_replace('/\.[^.]+$/', '', $abs) . '.jpg';
    @unlink($abs);
    @rename($final, $targetPath);
    return [$targetPath, true];
}

/** 生成等比缩略图 / 查看大图（非原图），统一输出 JPEG */
function make_resized_image(string $srcAbs, string $destAbs, int $maxW, int $maxH, int $quality = 82): bool
{
    $info = @getimagesize($srcAbs);
    if (!$info) {
        return false;
    }
    $src = load_image_resource($srcAbs, (int)$info[2]);
    if (!$src) {
        return false;
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $ratio = min($maxW / max(1, $w), $maxH / max(1, $h), 1.0);
    $nw = max(1, (int)round($w * $ratio));
    $nh = max(1, (int)round($h * $ratio));
    $canvas = imagecreatetruecolor($nw, $nh);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
    imagecopyresampled($canvas, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = imagejpeg($canvas, $destAbs, $quality);
    imagedestroy($canvas);
    imagedestroy($src);
    return $ok;
}

function pending_tmp_dir(): string
{
    if (empty($_SESSION['eblog_tmp_token'])) {
        $_SESSION['eblog_tmp_token'] = bin2hex(random_bytes(12));
    }
    $dir = photo_tmp_root() . DIRECTORY_SEPARATOR . $_SESSION['eblog_tmp_token'];
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

/**
 * 批量保存上传图片
 * $files: $_FILES['images'] 形式数组；$articleId=0 时保存到会话临时目录（待文章保存时归位）
 */
function save_uploaded_images(array $files, int $articleId, bool $isAdminAction = false): array
{
    $targetAbs = '';
    $targetRel = '';
    if ($articleId > 0) {
        $article = get_article($articleId);
        if (!$article) {
            return ['error' => '文章不存在'];
        }
        $targetRel = article_dir_prefix($article);
        $targetAbs = article_dir_abs($article);
        if ($targetAbs === '') {
            $targetRel = photo_base_rel((string)($article['share_scope'] ?? 'all')) . '/' . $article['photo_dir'];
            $targetAbs = abs_from_rel($targetRel);
        }
        $targetRel = rtrim($targetRel, '/');
        if (!is_dir($targetAbs)) {
            @mkdir($targetAbs, 0755, true);
        }
    } else {
        $targetAbs = pending_tmp_dir();
        $targetRel = rel_from_abs($targetAbs);
    }
    $derivedAbs = ensure_derived_dir($targetRel . '/placeholder.jpg');

    $names = is_array($files['name'] ?? null) ? $files['name'] : [$files['name'] ?? ''];
    $types = is_array($files['type'] ?? null) ? $files['type'] : [$files['type'] ?? ''];
    $tmps  = is_array($files['tmp_name'] ?? null) ? $files['tmp_name'] : [$files['tmp_name'] ?? ''];
    $errs  = is_array($files['error'] ?? null) ? $files['error'] : [$files['error'] ?? UPLOAD_ERR_NO_FILE];
    $sizes = is_array($files['size'] ?? null) ? $files['size'] : [$files['size'] ?? 0];

    $results = [];
    foreach ($names as $i => $origName) {
        if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $results[] = ['error' => '上传失败：' . (string)$origName . '（错误码 ' . ($errs[$i] ?? -1) . '）'];
            continue;
        }
        $tmp = (string)($tmps[$i] ?? '');
        if ($tmp === '' || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp)) || !is_file($tmp)) {
            $results[] = ['error' => '非法上传文件：' . (string)$origName];
            continue;
        }
        $info = @getimagesize($tmp);
        $isHeic = is_heic_ext((string)$origName) || is_heic_file($tmp);
        $isImage = $isHeic || ($info && in_array((int)$info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_BMP], true));
        $videoExt = $isImage ? '' : video_ext_from_name((string)$origName);
        if (!$isImage && $videoExt === '') {
            $results[] = ['error' => '不支持的文件格式（支持 jpg/png/gif/webp/heic 图片和 mp4/webm/ogg/mov/m4v 视频）：' . (string)$origName];
            continue;
        }
        $maxBytes = $isImage ? EBLOG_MAX_UPLOAD_BYTES : EBLOG_MAX_VIDEO_BYTES;
        if ((int)($sizes[$i] ?? 0) > $maxBytes) {
            $results[] = ['error' => ($isImage ? '单张图片不超过 25MB' : '单个视频不超过 100MB') . '：' . (string)$origName];
            continue;
        }
        if (!$isImage && !looks_like_video($tmp, $videoExt)) {
            $results[] = ['error' => '视频文件内容无效或格式不受支持：' . (string)$origName];
            continue;
        }
        $extMap = [
            IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp', IMAGETYPE_BMP => 'bmp',
        ];
        if ($isHeic) {
            $ext = is_heic_ext((string)$origName) ? strtolower(eb_ext((string)$origName)) : 'heic';
        } else {
            $ext = $isImage ? ($extMap[(int)$info[2]] ?? 'jpg') : $videoExt;
        }
        $mediaType = $isImage ? 'image' : 'video';
        $animated = ($isImage && !$isHeic) ? is_animated_image($tmp, (int)$info[2]) : false;
        $takenAt = $isImage ? exif_taken_at($tmp) : '';
        // 保留图片原名 + 3 位随机数，避免同目录同名覆盖；冲突时重新取随机数
        $stem = clean_filename(eb_filename_no_ext((string)$origName), 60);
        if ($stem === '') {
            $stem = '图片';
        }
        $dest = '';
        for ($try = 0; $try < 30; $try++) {
            $rand3 = str_pad((string)random_int(0, 999), 3, '0', STR_PAD_LEFT);
            $candidate = $targetAbs . DIRECTORY_SEPARATOR . $stem . '_' . $rand3 . '.' . $ext;
            if (!is_file($candidate)) {
                $dest = $candidate;
                break;
            }
        }
        if ($dest === '') {
            $seq = 2;
            do {
                $candidate = $targetAbs . DIRECTORY_SEPARATOR . $stem . '_' . str_pad((string)random_int(0, 999), 3, '0', STR_PAD_LEFT) . '_' . $seq . '.' . $ext;
                $seq++;
            } while (is_file($candidate));
            $dest = $candidate;
        }
        if (PHP_SAPI !== 'cli') {
            $moved = @move_uploaded_file($tmp, $dest);
        } else {
            $moved = @copy($tmp, $dest);
        }
        if (!$moved || !is_file($dest)) {
            $results[] = ['error' => '保存失败：' . (string)$origName];
            continue;
        }
        // 动图、视频、HEIC 原样保留；仅普通静态图片按需压缩并生成派生图
        $compressed = false;
        if ($isImage && !$animated && !$isHeic) {
            list($dest, $compressed) = compress_to_limit($dest);
        }
        $destName = eb_basename($dest);
        $origRel = $targetRel . '/' . $destName;
        $viewRel = $origRel;
        $thumbRel = $origRel;
        $derivedAbs = ensure_derived_dir($origRel);
        $viewRelDerived = derived_view_rel($origRel);
        $thumbRelDerived = derived_thumb_rel($origRel);
        $viewJpeg = $derivedAbs . DIRECTORY_SEPARATOR . eb_basename($viewRelDerived);
        $thumbJpeg = $derivedAbs . DIRECTORY_SEPARATOR . eb_basename($thumbRelDerived);
        if ($mediaType === 'video') {
            $viewRel = $origRel;
            $thumbRel = '';
        } elseif ($isHeic) {
            // 保留 HEIC 原图供下载，生成高画质 JPEG 预览与缩略图供浏览器浏览
            if (heic_to_jpeg($dest, $viewJpeg)) {
                make_resized_image($viewJpeg, $thumbJpeg, 400, 300, 88);
                $viewRel = $viewRelDerived;
                $thumbRel = is_file($thumbJpeg) ? $thumbRelDerived : $viewRel;
            }
        } elseif ($isImage && !$animated) {
            $origBytes = (int)@filesize($dest);
            // 1MB 以内直接显示原图；超过 1MB 生成高画质浏览图（2000px / 质量 92）
            if ($origBytes > 0 && $origBytes <= EBLOG_ORIGINAL_VIEW_BYTES) {
                $viewRel = $origRel;
            } else {
                make_resized_image($dest, $viewJpeg, 2000, 1500, 92);
                $viewRel = is_file($viewJpeg) ? $viewRelDerived : $origRel;
            }
            // 列表缩略图同步提质（400px / 质量 88）
            make_resized_image($dest, $thumbJpeg, 400, 300, 88);
            $thumbRel = is_file($thumbJpeg) ? $thumbRelDerived : $origRel;
        }

        $attId = 0;
        if ($articleId > 0) {
            $pdo = db();
            $hasCover = (int)$pdo->query("SELECT COUNT(*) FROM attachments WHERE article_id = " . (int)$articleId . " AND is_cover = 1 AND media_type = 'image'")->fetchColumn();
            $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM attachments WHERE article_id = ' . (int)$articleId)->fetchColumn();
            $isCover = ($mediaType === 'image' && $hasCover === 0) ? 1 : 0;
            $uploaderId = current_user()['id'] ?? null;
            $ins = $pdo->prepare('INSERT INTO attachments
                (article_id, filename, orig_path, user_id, view_path, thumb_path, is_cover, sort_order, animated, taken_at, media_type, exif_checked, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([
                $articleId, clean_filename((string)$origName, 120), $origRel, $uploaderId,
                $viewRel, $thumbRel,
                $isCover, $sort, $animated ? 1 : 0, $takenAt, $mediaType, 1, now(),
            ]);
            $attId = (int)$pdo->lastInsertId();
            if ($isCover) {
                $pdo->prepare('UPDATE articles SET cover = CASE WHEN cover = \'\' THEN ? ELSE cover END WHERE id = ?')
                    ->execute([$origRel, $articleId]);
            }
        }
        $results[] = [
            'id' => $attId,
            'name' => (string)$origName,
            'compressed' => $compressed,
            'animated' => $animated,
            'media_type' => $mediaType,
            'video' => $mediaType === 'video',
            'heic' => $isHeic,
            'heic_preview' => !$isHeic || $viewRel !== $origRel,
            'taken_at' => $takenAt,
            'size' => (int)@filesize($dest),
            'orig' => path_to_url($origRel),
            'view' => path_to_url($viewRel),
            'thumb' => $thumbRel !== '' ? path_to_url($thumbRel) : '',
            'orig_path' => $origRel,
            'view_path' => $viewRel,
            'thumb_path' => $thumbRel,
        ];
        if ($articleId === 0) {
            if (!isset($_SESSION['eblog_pending_uploads']) || !is_array($_SESSION['eblog_pending_uploads'])) {
                $_SESSION['eblog_pending_uploads'] = [];
            }
            $_SESSION['eblog_pending_uploads'][] = [
                'name' => (string)$origName,
                'user_id' => current_user()['id'] ?? null,
                'orig_path' => $origRel,
                'view_path' => $viewRel,
                'thumb_path' => $thumbRel,
                'animated' => $animated ? 1 : 0,
                'media_type' => $mediaType,
                'taken_at' => $takenAt,
            ];
        }
    }
    return $results;
}

/** 将新建文章时临时上传的图片归位到文章专属文件夹 */
function finalize_pending_uploads(int $articleId, string &$content): void
{
    if (empty($_SESSION['eblog_pending_uploads'])) {
        return;
    }
    $article = get_article($articleId);
    if (!$article) {
        return;
    }
    $targetRel = article_dir_prefix($article);
    $targetAbs = article_dir_abs($article);
    if ($targetAbs === '') {
        $targetRel = photo_base_rel((string)($article['share_scope'] ?? 'all')) . '/' . $article['photo_dir'] . '/';
        $targetAbs = abs_from_rel(rtrim($targetRel, '/'));
    }
    $targetRel = rtrim($targetRel, '/');
    if (!is_dir($targetAbs)) {
        @mkdir($targetAbs, 0755, true);
    }
    $pdo = db();
    $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM attachments WHERE article_id = ' . $articleId)->fetchColumn();
    $urlMap = [];
    $relMap = [];
    foreach ($_SESSION['eblog_pending_uploads'] as $item) {
        $oldOrig = (string)($item['orig_path'] ?? '');
        $oldView = (string)($item['view_path'] ?? '');
        $oldThumb = (string)($item['thumb_path'] ?? '');
        $srcOrig = abs_from_rel($oldOrig);
        if ($srcOrig === '' || !is_file($srcOrig)) {
            continue;
        }
        $newName = eb_basename($srcOrig);
        $newOrig = $targetRel . '/' . $newName;
        @rename($srcOrig, $targetAbs . DIRECTORY_SEPARATOR . $newName);

        $stem = eb_filename_no_ext($newName);
        $newDerivedAbs = ensure_derived_dir($newOrig);
        $oldDerivedAbs = abs_from_rel(derived_dir_rel($oldOrig));
        foreach (['view_' . $stem . '.jpg', 'thumb_' . $stem . '.jpg'] as $derivedName) {
            $dstDerived = $newDerivedAbs . DIRECTORY_SEPARATOR . $derivedName;
            $srcDerived = $oldDerivedAbs . DIRECTORY_SEPARATOR . $derivedName;
            if (is_file($srcDerived) && !is_file($dstDerived)) {
                @rename($srcDerived, $dstDerived);
            }
        }
        $mediaType = (string)($item['media_type'] ?? 'image');
        if ($mediaType !== 'video') {
            $mediaType = 'image';
        }
        $newView = derived_view_rel($newOrig);
        $newThumb = derived_thumb_rel($newOrig);
        if ($mediaType === 'video') {
            $newView = $newOrig;
            $newThumb = '';
        } else {
            if (!is_file(abs_from_rel($newView))) {
                $newView = $newOrig;
            }
            if (!is_file(abs_from_rel($newThumb))) {
                $newThumb = $newOrig;
            }
        }
        $urlMap[path_to_url($oldOrig)] = path_to_url($newOrig);
        $urlMap[path_to_url($oldView)] = path_to_url($newView);
        $relMap[$oldOrig] = $newOrig;

        $sort++;
        $hasCover = (int)$pdo->query("SELECT COUNT(*) FROM attachments WHERE article_id = " . $articleId . " AND is_cover = 1 AND media_type = 'image'")->fetchColumn();
        $isCover = ($mediaType === 'image' && $hasCover === 0) ? 1 : 0;
        $pdo->prepare('INSERT INTO attachments
            (article_id, filename, orig_path, user_id, view_path, thumb_path, is_cover, sort_order, animated, taken_at, media_type, exif_checked, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $articleId, (string)($item['name'] ?? $newName), $newOrig,
            isset($item['user_id']) ? (int)$item['user_id'] : (current_user()['id'] ?? null),
            $newView, $newThumb,
            $isCover, $sort, !empty($item['animated']) ? 1 : 0,
            (string)($item['taken_at'] ?? ''), $mediaType, 1, now(),
        ]);
        if ($isCover && $article['cover'] === '') {
            $pdo->prepare('UPDATE articles SET cover = ? WHERE id = ?')->execute([$newOrig, $articleId]);
        }
    }
    if ($urlMap) {
        $content = strtr($content, $urlMap);
        $cover = (string)$article['cover'];
        if (isset($relMap[$cover])) {
            $cover = $relMap[$cover];
        }
        $pdo->prepare('UPDATE articles SET content = ?, cover = ? WHERE id = ?')->execute([$content, $cover, $articleId]);
    }
    $_SESSION['eblog_pending_uploads'] = [];
}

function cleanup_old_tmp(): void
{
    foreach ([photo_tmp_root(), EBLOG_CACHE_PRIVATE . DIRECTORY_SEPARATOR . '_tmp'] as $tmpRoot) {
        if (!is_dir($tmpRoot)) {
            continue;
        }
        foreach (scandir($tmpRoot) as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $dir = $tmpRoot . DIRECTORY_SEPARATOR . $name;
            if (is_dir($dir) && filemtime($dir) < time() - 86400 * 3) {
                rrmdir($dir);
            }
        }
    }
}

/** 分页信息生成 */
function pagination(int $total, int $page, int $perPage, array $params = []): string
{
    $pages = (int)ceil($total / max(1, $perPage));
    if ($pages <= 1) {
        return '';
    }
    $page = max(1, min($page, $pages));
    $q = http_build_query($params);
    $link = function (int $p) use ($q): string {
        return '?' . ($q !== '' ? $q . '&' : '') . 'page=' . $p;
    };
    $html = '<div class="pagination">';
    $html .= '<a href="' . h($link(max(1, $page - 1))) . '" class="' . ($page <= 1 ? 'disabled' : '') . '">上一页</a>';
    $start = max(1, $page - 3);
    $end = min($pages, $page + 3);
    for ($i = $start; $i <= $end; $i++) {
        $html .= '<a href="' . h($link($i)) . '" class="' . ($i === $page ? 'active' : '') . '">' . $i . '</a>';
    }
    $html .= '<a href="' . h($link(min($pages, $page + 1))) . '" class="' . ($page >= $pages ? 'disabled' : '') . '">下一页</a>';
    $html .= '<span class="page-info">共 ' . $total . ' 篇 / ' . $pages . ' 页</span>';
    $html .= '</div>';
    return $html;
}

/** 清理当前会话的临时上传目录（新文章未发布的图片） */
function cleanup_session_tmp(): void
{
    $token = (string)($_SESSION['eblog_tmp_token'] ?? '');
    if ($token === '' || !preg_match('/^[a-f0-9]{16,32}$/i', $token)) {
        return;
    }
    foreach ([photo_tmp_root(), EBLOG_CACHE_PRIVATE . DIRECTORY_SEPARATOR . '_tmp'] as $tmpRoot) {
        $dir = $tmpRoot . DIRECTORY_SEPARATOR . $token;
        if (is_dir($dir)) {
            rrmdir($dir);
        }
    }
}

/** 重置新文章临时上传会话：清掉上次未提交的会话记录与磁盘残留，并生成新令牌 */
function reset_pending_uploads(): void
{
    cleanup_session_tmp();
    $_SESSION['eblog_pending_uploads'] = [];
    $_SESSION['eblog_tmp_token'] = bin2hex(random_bytes(12));
}

/* ---------------- V8.5 人物 / 地点 / 标签 ---------------- */

/** 标签类型名称映射 */
function tag_kinds(): array
{
    return ['person' => '人物', 'place' => '地点', 'tag' => '标签'];
}

/** 解析逗号/顿号/分号/换行分隔的标签输入 */
function parse_tag_input(string $raw): array
{
    $parts = preg_split('/[,，、;；\r\n]+/u', $raw) ?: [];
    $out = [];
    foreach ($parts as $p) {
        $name = trim($p);
        if ($name === '') continue;
        if (function_exists('mb_substr')) {
            $name = mb_substr($name, 0, 30, 'UTF-8');
        } else {
            $name = substr($name, 0, 90);
        }
        $out[$name] = $name;
        if (count($out) >= 20) break;
    }
    return array_values($out);
}

/** 获取或新建标签 ID */
function tag_id_upsert(string $name, string $kind): int
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM tags WHERE kind = ? AND name = ? LIMIT 1');
    $stmt->execute([$kind, $name]);
    $id = (int)$stmt->fetchColumn();
    $stmt->closeCursor();
    if ($id > 0) {
        return $id;
    }
    $pdo->prepare('INSERT OR IGNORE INTO tags (name, kind, created_at) VALUES (?, ?, ?)')
        ->execute([$name, $kind, now()]);
    $stmt->execute([$kind, $name]);
    $id = (int)$stmt->fetchColumn();
    $stmt->closeCursor();
    return $id;
}

/** 保存某篇文章或某张照片的标签（attachmentId=0 表示文章级标签） */
function save_entity_tags(int $articleId, int $attachmentId, array $personNames, array $placeNames, array $tagNames): void
{
    $pdo = db();
    $groups = ['person' => $personNames, 'place' => $placeNames, 'tag' => $tagNames];
    $ids = [];
    foreach ($groups as $kind => $names) {
        foreach ($names as $name) {
            $name = trim((string)$name);
            if ($name === '') continue;
            $ids[] = tag_id_upsert($name, $kind);
        }
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM tag_links WHERE article_id = ? AND attachment_id = ?')
            ->execute([$articleId, $attachmentId]);
        $ins = $pdo->prepare('INSERT OR IGNORE INTO tag_links (tag_id, article_id, attachment_id) VALUES (?, ?, ?)');
        foreach (array_unique($ids) as $tid) {
            $ins->execute([$tid, $articleId, $attachmentId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** 读取文章级或单张照片级标签，按类型分组返回 */
function entity_tags(int $articleId, int $attachmentId = 0): array
{
    $out = ['person' => [], 'place' => [], 'tag' => []];
    $stmt = db()->prepare('SELECT t.id, t.name, t.kind FROM tag_links tl
        JOIN tags t ON t.id = tl.tag_id
        WHERE tl.article_id = ? AND tl.attachment_id = ?
        ORDER BY t.kind, t.name COLLATE NOCASE');
    $stmt->execute([$articleId, $attachmentId]);
    foreach ($stmt->fetchAll() as $row) {
        $out[$row['kind']][] = ['id' => (int)$row['id'], 'name' => (string)$row['name']];
    }
    return $out;
}

/** 照片的有效标签：照片自身标签 + 所属文章级标签，同名去重 */
function attachment_effective_tags(int $articleId, int $attachmentId): array
{
    $own = entity_tags($articleId, $attachmentId);
    $art = entity_tags($articleId, 0);
    foreach ($art as $kind => $items) {
        $exists = array_column($own[$kind], 'name');
        foreach ($items as $it) {
            if (!in_array($it['name'], $exists, true)) {
                $own[$kind][] = $it;
            }
        }
    }
    return $own;
}

/** 当前用户可见范围内的可用标签（含各标签可见照片数），避免泄露私有标签 */
function visible_tag_options(string $kind): array
{
    list($visSql, $visParams) = visible_articles_where('a');
    $sql = 'SELECT t.id, t.name, COUNT(DISTINCT att.id) AS photo_count
        FROM tags t
        JOIN tag_links tl ON tl.tag_id = t.id
        JOIN articles a ON a.id = tl.article_id
        JOIN attachments att ON att.article_id = a.id AND att.media_type = \'image\'
        WHERE ' . $visSql . ' AND t.kind = ?
        GROUP BY t.id, t.name
        ORDER BY photo_count DESC, t.name COLLATE NOCASE';
    $stmt = db()->prepare($sql);
    $stmt->execute(array_merge($visParams, [$kind]));
    return $stmt->fetchAll();
}
