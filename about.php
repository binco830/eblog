<?php
/**
 * 关于页：关于内容可在“系统设置”中修改
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

$pageTitle = '关于';
$navActive = 'about';
$layout = 'public';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel" style="max-width:900px;margin:0 auto">
    <h2 class="panel-title">关于 <?= h(EBLOG_SITE_NAME) ?></h2>
    <div class="article-content"><?= sanitize_html(setting('about_content', '')) ?></div>
    <div class="about-version">当前版本：<strong><?= h(EBLOG_VERSION) ?></strong></div>
    <p class="about-site">官网：<a href="https://www.ejia.link" target="_blank" rel="noopener noreferrer">www.ejia.link</a></p>
    <p class="help-text" style="margin-top:12px">本站由 e家科技 开发 · 2020—2026 版权所有</p>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
