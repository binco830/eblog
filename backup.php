<?php
/**
 * 一键备份导出：打包 SQLite 数据库与 photo-public/、photo-private/ 图片目录
 * 需要管理员权限
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_admin('backup.php');

if (!class_exists('ZipArchive')) {
    echo '<meta charset="UTF-8"><script>alert("服务器未启用 zip 扩展，无法生成备份");history.back();</script>';
    exit;
}

@set_time_limit(0);

// WAL 模式下先做 checkpoint，确保主库文件包含全部已提交数据
$pdo = db();
try {
    $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
} catch (Throwable $e) {
    // 忽略 checkpoint 失败，仍尝试复制当前库文件
}

$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'eblog_db_' . bin2hex(random_bytes(4)) . '.sqlite';
if (!is_file(EBLOG_DB) || !@copy(EBLOG_DB, $tmpDb)) {
    echo '<meta charset="UTF-8"><script>alert("复制数据库失败，请检查 data 目录权限");history.back();</script>';
    exit;
}

$zipFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'eblog_backup_' . bin2hex(random_bytes(4)) . '.zip';
$zip = new ZipArchive();
if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    @unlink($tmpDb);
    echo '<meta charset="UTF-8"><script>alert("创建备份压缩包失败，请检查临时目录权限");history.back();</script>';
    exit;
}

$zip->addFile($tmpDb, 'data/eblog.sqlite');

$photoCount = 0;
$addDir = function (string $abs, string $prefix) use (&$addDir, $zip, &$photoCount): void {
    if (!is_dir($abs)) {
        return;
    }
    foreach (scandir($abs) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $full = $abs . DIRECTORY_SEPARATOR . $name;
        $entry = $prefix . '/' . $name;
        if (is_dir($full)) {
            $addDir($full, $entry);
        } elseif (is_file($full)) {
            $zip->addFile($full, $entry);
            $photoCount++;
        }
    }
};
// 备份公开/私有全部正式相片目录与独立派生图缓存；跳过 _tmp 未发布临时目录
foreach (array_merge(photo_root_rels(), derived_root_rels()) as $rootRel) {
    $rootAbs = EBLOG_ROOT . DIRECTORY_SEPARATOR . $rootRel;
    if (!is_dir($rootAbs)) {
        continue;
    }
    foreach (scandir($rootAbs) as $name) {
        if ($name === '.' || $name === '..' || $name === '_tmp' || strpos($name, '.') === 0) {
            continue;
        }
        $full = $rootAbs . DIRECTORY_SEPARATOR . $name;
        if (is_dir($full)) {
            $addDir($full, $rootRel . '/' . $name);
        } elseif (is_file($full)) {
            $zip->addFile($full, $rootRel . '/' . $name);
            $photoCount++;
        }
    }
}

$articleCount = (int)$pdo->query('SELECT COUNT(*) FROM articles')->fetchColumn();
$readme = EBLOG_SITE_NAME . ' 完整备份' . "\r\n"
    . '备份时间：' . now() . "\r\n"
    . '程序版本：' . EBLOG_VERSION . "\r\n"
    . '文章数量：' . $articleCount . ' 篇' . "\r\n"
    . '图片文件：' . $photoCount . ' 个' . "\r\n"
    . "\r\n"
    . '恢复方法：将压缩包内 data/eblog.sqlite 与 photo-public/、photo-private/、photo-cache/ 目录覆盖回站点根目录对应位置即可。' . "\r\n"
    . '提示：恢复前请先停止 Web 服务，并保留一份现有数据以防覆盖。' . "\r\n";
$zip->addFromString('备份说明.txt', $readme);
$zip->close();
@unlink($tmpDb);

if (!is_file($zipFile) || filesize($zipFile) < 100) {
    @unlink($zipFile);
    echo '<meta charset="UTF-8"><script>alert("备份文件生成失败");history.back();</script>';
    exit;
}

$dlName = EBLOG_SITE_NAME . '_备份_' . date('Y-m-d_His') . '.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="eblog_backup_' . date('Ymd_His') . '.zip"; filename*=UTF-8\'\'' . rawurlencode($dlName));
header('Content-Length: ' . (string)filesize($zipFile));
header('Cache-Control: private, no-store');
readfile($zipFile);
@unlink($zipFile);
exit;
