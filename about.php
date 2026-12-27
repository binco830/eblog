<?php
/**
 * 关于页：官方固定说明，不再由系统设置编辑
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
    <div class="article-content">
        <p>「e家记」是 e家科技 为一家人打造的私密图文记忆册。</p>
        <p>在这里可以记录家庭里的大事小事、孩子成长的点点滴滴，也能把旅行中分散在家人手机里的相片整理成一篇篇图文，随时翻看、留言互动。</p>
        <p>愿岁月留痕，愿这个函数之家越来越温暖。</p>
    </div>
    <div class="about-version">当前版本：<strong><?= h(EBLOG_VERSION) ?></strong></div>
    <p class="about-site">官网：<a href="https://www.ejia.link" target="_blank" rel="noopener noreferrer">www.ejia.link</a></p>
    <p class="about-site">官方邮箱：<a href="mailto:binco830@163.com">binco830@163.com</a>　如有使用问题或改进建议，欢迎来信反馈。</p>
    <p class="help-text" style="margin-top:12px">本站由 e家科技 开发 · 2020—2026 版权所有</p>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
