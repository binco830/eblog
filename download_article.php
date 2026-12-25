<?php
/**
 * 打包下载单篇文章的相片文件包（原图，不含缩略图缓存）
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('download_article.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));

$id = (int)($_GET['id'] ?? 0);
$article = $id > 0 ? get_article($id) : null;
if (!$article) {
    echo '<meta charset="UTF-8"><script>alert("文章不存在");location.href="glwz.php";</script>';
    exit;
}

$dirName = (string)($article['photo_dir'] ?? '');
$dirAbs = $dirName !== '' ? EBLOG_PHOTO . DIRECTORY_SEPARATOR . $dirName : '';
$photoRoot = str_replace('\\', '/', EBLOG_PHOTO);
$check = $dirAbs !== '' ? str_replace('\\', '/', $dirAbs) : '';
if ($check === '' || strpos($check, $photoRoot . '/') !== 0 || !is_dir($dirAbs) || strpos($dirName, '..') !== false) {
    echo '<meta charset="UTF-8"><script>alert("该文章没有可下载的相片文件");history.back();</script>';
    exit;
}

$files = [];
foreach (scandir($dirAbs) as $name) {
    if ($name === '.' || $name === '..' || $name === '_derived' || strpos($name, '.') === 0) {
        continue;
    }
    $full = $dirAbs . DIRECTORY_SEPARATOR . $name;
    if (is_file($full)) {
        $files[] = $full;
    }
}
sort($files, SORT_STRING);
if (!$files) {
    echo '<meta charset="UTF-8"><script>alert("该文章暂时没有相片文件");history.back();</script>';
    exit;
}

if (!class_exists('ZipArchive')) {
    echo '<meta charset="UTF-8"><script>alert("服务器未启用 zip 扩展，无法打包下载");history.back();</script>';
    exit;
}

@set_time_limit(0);
$zipFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'eblog_article_' . $id . '_' . bin2hex(random_bytes(4)) . '.zip';
$zip = new ZipArchive();
if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    echo '<meta charset="UTF-8"><script>alert("创建压缩包失败，请检查临时目录权限");history.back();</script>';
    exit;
}

$usedNames = [];
foreach ($files as $full) {
    $entry = eb_basename($full);
    if (isset($usedNames[$entry])) {
        $usedNames[$entry]++;
        $dot = strrpos($entry, '.');
        $stem = $dot === false ? $entry : substr($entry, 0, $dot);
        $ext = $dot === false ? '' : substr($entry, $dot);
        $entry = $stem . '_' . $usedNames[$entry] . $ext;
    } else {
        $usedNames[$entry] = 1;
    }
    $zip->addFile($full, $entry);
}

$info = 'e家记 · 文章相片包' . "\r\n"
    . '标题：' . $article['title'] . "\r\n"
    . '发布时间：' . ($article['published_at'] !== '' ? $article['published_at'] : $article['created_at']) . "\r\n"
    . '作者：' . $article['author'] . "\r\n"
    . '栏目：' . get_category_name($article['category_id'] ? (int)$article['category_id'] : null) . "\r\n"
    . '相片数量：' . count($files) . ' 张' . "\r\n";
$zip->addFromString('文章信息.txt', $info);
$zip->close();

$dlName = 'e家记_' . preg_replace('/[\\\\\/:*?"<>|]/u', '_', $article['title']) . '_相片.zip';
$asciiName = 'article_' . $id . '_photos.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($dlName));
header('Content-Length: ' . (string)filesize($zipFile));
header('Cache-Control: private, no-store');
readfile($zipFile);
@unlink($zipFile);
exit;
