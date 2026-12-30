<?php
/**
 * e家记 基础配置
 * 开发团队：e家科技
 */
declare(strict_types=1);

define('EBLOG_SITE_NAME', 'e家记');
define('EBLOG_VERSION', 'V8.5');
define('EBLOG_ROOT', dirname(__DIR__));
define('EBLOG_DATA', EBLOG_ROOT . DIRECTORY_SEPARATOR . 'data');
define('EBLOG_DB', EBLOG_DATA . DIRECTORY_SEPARATOR . 'eblog.sqlite');
define('EBLOG_PHOTO_PUBLIC', EBLOG_ROOT . DIRECTORY_SEPARATOR . 'photo-public'); // 全员公开文章的相片包
define('EBLOG_PHOTO_PRIVATE', EBLOG_ROOT . DIRECTORY_SEPARATOR . 'photo-private'); // 未公开/指定账号文章的相片包
define('EBLOG_CACHE_ROOT', EBLOG_ROOT . DIRECTORY_SEPARATOR . 'photo-cache'); // 自动生成的浏览图/缩略图缓存（与相片原图分离）
define('EBLOG_CACHE_PUBLIC', EBLOG_CACHE_ROOT . DIRECTORY_SEPARATOR . 'public');
define('EBLOG_CACHE_PRIVATE', EBLOG_CACHE_ROOT . DIRECTORY_SEPARATOR . 'private');
define('EBLOG_ORIGINAL_VIEW_BYTES', 1 * 1024 * 1024); // 1MB 以内的静态图片浏览时直接显示原图
define('EBLOG_MAX_IMAGE_BYTES', 5 * 1024 * 1024); // 超过 5MB 的静态图片压缩到约原体积的 70%
define('EBLOG_MAX_UPLOAD_BYTES', 25 * 1024 * 1024); // 单张图片原始文件上限
define('EBLOG_MAX_VIDEO_BYTES', 100 * 1024 * 1024); // 单个视频文件上限

date_default_timezone_set('Asia/Shanghai');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * 全站登录门禁：e家记为私密空间，未登录不允许访问任何内容页（含 index.php）
 * 仅登录页、管理员复核接口、退出接口放行；CLI 测试脚本不受影响
 */
if (PHP_SAPI !== 'cli') {
    $eblogPublicScripts = ['login.php', 'register.php', 'logout.php'];
    $eblogSelf = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    if (!in_array($eblogSelf, $eblogPublicScripts, true) && empty($_SESSION['eblog_user']['id'])) {
        $eblogTarget = $eblogSelf . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
        if (!headers_sent()) {
            header('Location: login.php?redirect=' . rawurlencode($eblogTarget));
        }
        echo '<meta http-equiv="refresh" content="0;url=login.php?redirect=' . rawurlencode($eblogTarget) . '">';
        exit;
    }
}

if (!is_dir(EBLOG_DATA)) {
    @mkdir(EBLOG_DATA, 0755, true);
}
foreach ([EBLOG_PHOTO_PUBLIC, EBLOG_PHOTO_PRIVATE, EBLOG_CACHE_PUBLIC, EBLOG_CACHE_PRIVATE] as $eblogPhotoDir) {
    if (!is_dir($eblogPhotoDir)) {
        @mkdir($eblogPhotoDir, 0755, true);
    }
}
