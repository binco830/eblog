<?php
/**
 * 全站统一页头：站点标题 + 导航栏 + 移动端抽屉菜单
 */
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
refresh_session_user();
cleanup_old_tmp();
maybe_backfill_exif();

$pageTitle = isset($pageTitle) ? (string)$pageTitle : '';
$layout = isset($layout) ? (string)$layout : 'public';
$navActive = isset($navActive) ? (string)$navActive : '';
$siteName = EBLOG_SITE_NAME;
$navItems = [
    'home'   => ['首页', 'index.php'],
    'search' => ['搜索', 'search.php'],
    'add'    => ['撰写文章', 'add.php'],
    'manage' => ['管理', 'glwz.php'],
    'archive'=> ['归档', 'archive.php'],
    'about'  => ['关于', 'about.php'],
];
$userMenu = [
    ['管理文章', 'glwz.php', 'menu-articles'],
    ['撰写文章', 'add.php', 'menu-add'],
    ['草稿箱', 'drafts.php', 'menu-drafts'],
    ['管理栏目', 'gllm.php', 'menu-cats'],
    ['用户信息', 'userinfo.php', 'menu-user'],
];
$adminOnlyMenu = [
    ['管理评论', 'glpl.php', 'menu-comments'],
    ['管理账号', 'accounts.php', 'menu-accounts'],
    ['系统设置', 'siteset.php', 'menu-set'],
];
$adminMenu = is_admin() ? array_merge($userMenu, $adminOnlyMenu) : $userMenu;
$selfName = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$currentUrl = $selfName . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= h($pageTitle !== '' ? $pageTitle . ' - ' . $siteName : $siteName) ?></title>
<link rel="stylesheet" href="assets/style.css?v=20261227b">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <?php if (!in_array($selfName, ['login.php', 'register.php'], true)): ?>
        <button type="button" class="menu-toggle" id="menu-toggle" aria-label="打开菜单" aria-expanded="false" aria-controls="mobile-drawer">
            <span></span><span></span><span></span>
        </button>
        <?php endif; ?>
        <a class="brand" href="index.php">
            <span class="brand-seal" aria-hidden="true"><img src="assets/seal.png?v=20261225g" alt=""></span>
            <span class="brand-text">
                <strong><?= h($siteName) ?></strong>
                <small>e家科技 · 记录家庭点滴，珍藏美好时光</small>
            </span>
        </a>
        <div class="header-account">
            <?php if (is_logged_in()): ?>
                <span class="account-name"><?= h(current_nickname()) ?></span>
                <span class="account-username">【<?= h((string)(current_user()['username'] ?? '')) ?>】</span>
                <span class="account-badge"><?= is_admin() ? '管理员' : '家庭成员' ?></span>
                <a href="logout.php" class="account-link">退出</a>
            <?php else: ?>
                <?php if (user_count() === 0 || allow_register()): ?><a href="register.php" class="account-link">注册</a><?php endif; ?>
                <a href="login.php?redirect=<?= rawurlencode($currentUrl) ?>" class="account-link">登录</a>
            <?php endif; ?>
        </div>
    </div>
    <?php if (is_logged_in()): ?>
    <nav class="site-nav">
        <div class="container nav-inner">
            <?php foreach ($navItems as $key => $item): ?>
                <a href="<?= h($item[1]) ?>" class="<?= $navActive === $key ? 'active' : '' ?>"><?= h($item[0]) ?></a>
            <?php endforeach; ?>
        </div>
    </nav>
    <?php endif; ?>
</header>

<?php if (!in_array($selfName, ['login.php', 'register.php'], true)): ?>
<!-- 移动端侧滑抽屉：自动收纳导航与当前页侧边栏 -->
<div class="drawer-mask" id="drawer-mask" hidden></div>
<aside class="mobile-drawer" id="mobile-drawer" hidden aria-label="导航菜单">
    <div class="drawer-head">
        <span class="drawer-brand">
            <span class="brand-seal" aria-hidden="true"><img src="assets/seal.png?v=20261225g" alt=""></span>
            <strong><?= h($siteName) ?></strong>
        </span>
        <button type="button" class="drawer-close" id="drawer-close" aria-label="关闭菜单">×</button>
    </div>
    <div class="drawer-scroll">
        <nav class="drawer-nav" id="drawer-nav"></nav>
        <div class="drawer-side" id="drawer-side"></div>
    </div>
    <div class="drawer-foot" id="drawer-foot"></div>
</aside>
<?php endif; ?>

<?php if ($layout === 'admin'): ?>
<div class="container admin-shell">
    <aside class="admin-sidebar">
        <div class="side-title">管理菜单</div>
        <ul>
            <?php foreach ($adminMenu as $m): ?>
                <li><a href="<?= h($m[1]) ?>" class="<?= $selfName === $m[1] ? 'active' : '' ?>"><?= h($m[0]) ?></a></li>
            <?php endforeach; ?>
        </ul>
        <div class="side-foot"><a href="index.php">← 返回首页</a></div>
    </aside>
    <main class="admin-main">
<?php else: ?>
<div class="container site-body">
<?php if (!empty($_GET['denied'])): ?><div class="alert alert-error">需要管理员权限，你无权访问该页面。</div><?php endif; ?>
<?php endif; ?>
<script>window.EblogConfig = {loggedIn: <?= is_logged_in() ? 'true' : 'false' ?>, isAdmin: <?= is_admin() ? 'true' : 'false' ?>, username: <?= json_encode(current_user()['username'] ?? '', JSON_UNESCAPED_UNICODE) ?>, nickname: <?= json_encode(current_nickname(), JSON_UNESCAPED_UNICODE) ?>};</script>
