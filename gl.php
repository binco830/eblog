<?php
/**
 * 管理首页：后台管理功能入口圆角图标卡片
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('gl.php');

$items = [
    ['网站首页', 'index.php', '返回 e家记首页', '🏠'],
    ['照片墙', 'photos.php', '按人物、地点、标签、年份找照片', '🖼️'],
    ['导出离线相册', 'export_album.php', '生成可离线浏览的相册包', '📦'],
    ['撰写文章', 'add.php', '发布家庭文章', '📝'],
    ['管理文章', 'glwz.php', '查看、修改、删除文章', '📄'],
    ['草稿箱', 'drafts.php', '继续编辑未发布草稿', '🗂️'],
    ['管理栏目', 'gllm.php', '新增、重命名栏目', '🗃️'],
    ['我的账号', 'userinfo.php', '修改昵称、邮箱与密码', '🙋'],
    ['关于 e家记', 'about.php', '了解项目与联系方式', '📖'],
];
if (is_admin()) {
    $items[] = ['管理评论', 'glpl.php', '查看与删除站内评论', '💬'];
    $items[] = ['管理账号', 'accounts.php', '新增、编辑与注销账号', '👤'];
    $items[] = ['系统设置', 'siteset.php', '开放注册与一键备份', '⚙️'];
}
$pageTitle = '管理';
$navActive = 'manage';
$layout = 'admin';
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<section class="gl-section">
    <div class="gl-section-head">
        <h3>⚡ 后台管理</h3>
        <span>从左侧导航栏选择所需功能进行操作</span>
    </div>
    <div class="gl-tiles">
        <?php foreach ($items as $it): ?>
            <a class="gl-tile" href="<?= h($it[1]) ?>">
                <span class="gl-tile-icon" aria-hidden="true"><?= $it[3] ?></span>
                <strong class="gl-tile-title"><?= h($it[0]) ?></strong>
                <span class="gl-tile-desc"><?= h($it[2]) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php require __DIR__ . '/inc/footer.php'; ?>
