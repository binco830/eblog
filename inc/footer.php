<?php
/**
 * 全站统一页脚与灯箱/弹窗容器
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';
$layout = isset($layout) ? (string)$layout : 'public';
?>
<?php if ($layout === 'admin'): ?>
    </main>
</div>
<?php else: ?>
</div>
<?php endif; ?>

<footer class="site-footer">
    <div class="container"><?= h(EBLOG_SITE_NAME) ?> · 2020—2026  E家科技 版权所有</div>
</footer>

<!-- 图片查看灯箱 -->
<div id="lightbox" class="lightbox" hidden>
    <div class="lightbox-backdrop" data-close="1"></div>
    <div class="lightbox-panel">
        <div class="lightbox-head">
            <span id="lightbox-title">图片预览</span>
            <span id="lightbox-counter" class="lb-counter"></span>
            <button type="button" class="lb-close" data-close="1" aria-label="关闭">×</button>
        </div>
        <div class="lightbox-main">
            <aside class="lightbox-strip" id="lightbox-strip" aria-label="缩略图列表"></aside>
            <div class="lightbox-body">
                <button type="button" id="lightbox-prev" class="lb-nav lb-prev" aria-label="上一张">‹</button>
                <img id="lightbox-img" src="" alt="图片预览">
                <video id="lightbox-video" controls playsinline preload="metadata" hidden></video>
                <button type="button" id="lightbox-next" class="lb-nav lb-next" aria-label="下一张">›</button>
            </div>
        </div>
        <div class="lightbox-actions">
            <button type="button" id="lightbox-original" class="btn btn-outline">查看原图</button>
            <button type="button" id="lightbox-delete" class="btn btn-danger">删除图片</button>
            <span id="lightbox-info" class="lb-info"></span>
            <span id="lightbox-msg" class="lb-msg"></span>
        </div>
    </div>
</div>

<!-- 管理员密码复核弹窗 -->
<div id="admin-modal" class="modal" hidden>
    <div class="modal-mask" data-close="1"></div>
    <div class="modal-box">
        <h3>需要管理员密码</h3>
        <p>该操作需要管理员权限，请输入管理员密码。</p>
        <input type="password" id="admin-pwd" placeholder="管理员密码（默认 456）" autocomplete="off">
        <div class="modal-error" id="admin-modal-error"></div>
        <div class="modal-actions">
            <button type="button" class="btn btn-outline" data-close="1">取消</button>
            <button type="button" class="btn btn-primary" id="admin-modal-ok">确认</button>
        </div>
    </div>
</div>

<script src="assets/app.js?v=20261225m"></script>
</body>
</html>
