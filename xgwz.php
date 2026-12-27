<?php
/**
 * 修改文章页：富文本编辑、封面图选择、相册管理、标题/日期联动
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('xgwz.php');

$id = isset($_GET['id']) ? (int)$_GET['id'] : (int)($_POST['id'] ?? 0);
$article = get_article($id);
if (!$article) {
    echo '<meta charset="UTF-8"><p>文章不存在。<a href="glwz.php">返回管理文章</a></p>';
    exit;
}
if (!can_edit_article($article)) {
    echo '<meta charset="UTF-8"><p>你无权修改该文章。<a href="index.php">返回首页</a></p>';
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/inc/article_save.php';
    list($savedId, $error) = save_article_from_post($_POST);
    if ($error === '') {
        if (($_POST['status'] ?? '') === 'draft') {
            redirect('drafts.php?saved=1');
        }
        $saved = get_article($savedId);
        redirect($saved && can_view_article($saved) ? 'show.php?id=' . $savedId : 'glwz.php?saved=1');
    }
    $article = get_article($id);
}
$pageTitle = '修改文章';
$navActive = 'manage';
$layout = 'admin';
$cats = get_categories();
$attachments = get_attachments($id);
$vals = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $article;
if (($vals['cover'] ?? '') === 'none') $vals['cover'] = '';
$coverCandidates = [];
foreach ($attachments as $att) {
    if (($att['media_type'] ?? 'image') === 'video') {
        continue; // 视频不作为封面候选
    }
    $coverCandidates[] = [
        'name' => (string)$att['filename'],
        'orig' => path_to_url($att['orig_path']),
        'thumb' => path_to_url($att['thumb_path'] !== '' ? $att['thumb_path'] : $att['orig_path']),
        'orig_path' => (string)$att['orig_path'],
        'animated' => !empty($att['animated']),
    ];
}
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">修改文章</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
    <form method="post" action="xgwz.php?id=<?= $id ?>" id="article-form">
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="form-group">
            <label for="title">文章标题 *</label>
            <input class="form-control" id="title" name="title" required maxlength="150" value="<?= h($vals['title'] ?? '') ?>">
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="category_id">所属栏目</label>
                <select class="form-control" id="category_id" name="category_id">
                    <option value="">未分类</option>
                    <?php foreach ($cats as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)($vals['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= h($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>作者</label>
                <input class="form-control" value="<?= h(article_author_name($article)) ?>" readonly>
                <div class="help-text">作者与账号绑定，改昵称后全站署名同步更新。</div>
            </div>
            <div class="form-group">
                <label for="publish_date">发布日期</label>
                <input class="form-control" type="date" id="publish_date" name="publish_date" value="<?= h(substr($article['published_at'] !== '' ? $article['published_at'] : $article['created_at'], 0, 10)) ?>">
                <div class="help-text">修改标题或日期时，图片文件夹会同步重命名。</div>
            </div>
        </div>

        <div class="form-group">
            <label>分享范围</label>
            <?php
            $shareScope = (string)($vals['share_scope'] ?? $article['share_scope'] ?? 'all');
            $shareSelected = isset($vals['share_user_ids'])
                ? array_map('intval', (array)$vals['share_user_ids'])
                : article_share_user_ids($id);
            ?>
            <div class="share-options">
                <label class="check-line"><input type="radio" name="share_scope" value="all" <?= $shareScope === 'all' ? 'checked' : '' ?>> 分享给所有登录用户</label>
                <label class="check-line"><input type="radio" name="share_scope" value="selected" <?= $shareScope === 'selected' ? 'checked' : '' ?>> 仅分享给指定账号</label>
                <label class="check-line"><input type="radio" name="share_scope" value="private" <?= $shareScope === 'private' ? 'checked' : '' ?>> 仅自己可见</label>
            </div>
            <div class="share-users" id="share-users" <?= $shareScope === 'selected' ? '' : 'hidden' ?>>
                <?php $selfId = (int)current_user()['id']; $ownerId = (int)($article['user_id'] ?? 0); ?>
                <?php foreach (active_users() as $su): ?>
                    <?php if ((int)$su['id'] === $selfId || ((int)$su['id'] === $ownerId && $ownerId > 0)) continue; ?>
                    <label class="check-line"><input type="checkbox" name="share_user_ids[]" value="<?= (int)$su['id'] ?>" <?= in_array((int)$su['id'], $shareSelected, true) ? 'checked' : '' ?>> <?= h($su['nickname']) ?>（<?= h($su['username']) ?>）</label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-group">
            <label>封面图选择</label>
            <div class="cover-picker" id="cover-picker">
                <div class="cover-preview" id="cover-preview"><span class="no-cover">暂未上传图片</span></div>
                <div class="cover-controls">
                    <input type="hidden" name="cover" id="cover-input" value="<?= h($vals['cover'] ?? '') ?>">
                    <div class="btn-row">
                        <button type="button" class="btn btn-outline btn-sm" id="cover-auto">恢复默认（第一张图）</button>
                        <span data-upload-group data-article-id="<?= $id ?>" data-mode="album" data-on-upload="cover">
                            <button type="button" class="btn btn-pink btn-sm" data-upload-trigger>上传图片</button>
                            <input type="file" name="images[]" multiple accept="image/*,video/*,.gif,.webp,.heic,.heif,.mp4,.mov,.webm,.m4v,.ogg" class="upload-input" data-upload-input>
                            <span class="help-text" data-upload-status></span>
                        </span>
                    </div>
                    <div class="help-text">默认以最先上传的第一张图片为封面；点击下方任意已上传图片可改选封面。有图片时保存必有封面，动图设为封面也会保持动画。</div>
                    <div class="cover-thumbs" id="cover-thumbs"></div>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label>文章内容</label>
            <div class="editor-toolbar" id="rich-toolbar">
                <select id="editor-fontfamily" title="字体">
                    <option value="">默认字体</option>
                    <option value="Microsoft YaHei">微软雅黑</option>
                    <option value="SimSun">宋体</option>
                    <option value="SimHei">黑体</option>
                    <option value="KaiTi">楷体</option>
                    <option value="FangSong">仿宋</option>
                    <option value="Arial">Arial</option>
                    <option value="Georgia">Georgia</option>
                </select>
                <select id="editor-fontsize" title="字号">
                    <option value="">字号</option><option value="14">14px</option><option value="16">16px</option>
                    <option value="18">18px</option><option value="22">22px</option><option value="28">28px</option>
                </select>
                <span class="sep"></span>
                <span class="emoji-wrap"><button type="button" data-emoji-target="editor-area" title="插入表情">😊 表情</button></span>
                <span class="emoji-wrap"><button type="button" data-color-target="editor-area" data-color-mode="foreColor" title="字体颜色">A<span style="color:#e74c3c">▾</span></button></span>
                <span class="emoji-wrap"><button type="button" data-color-target="editor-area" data-color-mode="hiliteColor" title="背景颜色">🖍 底色</button></span>
                <span class="sep"></span>
                <button type="button" data-cmd="bold" title="加粗"><b>B</b></button>
                <button type="button" data-cmd="italic" title="斜体"><i>I</i></button>
                <button type="button" data-cmd="underline" title="下划线"><u>U</u></button>
                <button type="button" data-cmd="strikeThrough" title="删除线"><s>S</s></button>
                <button type="button" data-cmd="subscript" title="下标">X₂</button>
                <button type="button" data-cmd="superscript" title="上标">X²</button>
                <span class="sep"></span>
                <button type="button" data-cmd="justifyLeft" title="左对齐">左</button>
                <button type="button" data-cmd="justifyCenter" title="居中">中</button>
                <button type="button" data-cmd="justifyRight" title="右对齐">右</button>
                <span class="sep"></span>
                <button type="button" data-cmd="formatBlock" data-val="h2" title="小标题">H2</button>
                <button type="button" data-cmd="formatBlock" data-val="h3" title="三级标题">H3</button>
                <button type="button" data-cmd="insertUnorderedList" title="无序列表">• 列表</button>
                <button type="button" data-cmd="insertOrderedList" title="有序列表">1. 列表</button>
                <button type="button" data-cmd="formatBlock" data-val="blockquote" title="引用">引用</button>
                <span class="sep"></span>
                <button type="button" data-cmd="createLink" title="插入链接">链接</button>
                <button type="button" data-cmd="insertHorizontalRule" title="分隔线">—</button>
                <button type="button" data-cmd="undo" title="撤销">↶</button>
                <button type="button" data-cmd="redo" title="重做">↷</button>
                <button type="button" data-cmd="removeFormat" title="清除格式">清除格式</button>
                <span class="sep"></span>
                <span data-upload-group data-article-id="<?= $id ?>" data-mode="content" data-on-upload="editor">
                    <button type="button" class="mini-btn" data-upload-trigger>添加图片</button>
                    <input type="file" name="images[]" multiple accept="image/*,video/*,.gif,.webp,.heic,.heif,.mp4,.mov,.webm,.m4v,.ogg" class="upload-input" data-upload-input>
                    <span class="help-text" data-upload-status></span>
                </span>
            </div>
            <div id="editor-area" class="editor-area" contenteditable="true"><?= sanitize_html($vals['content'] ?? '') ?></div>
            <div class="img-size-bar" id="img-size-bar" hidden>
                <span>选中图片：</span>
                <button type="button" data-img-size="25">25%</button>
                <button type="button" data-img-size="50">50%</button>
                <button type="button" data-img-size="75">75%</button>
                <button type="button" data-img-size="100">原始大小</button>
                <button type="button" data-img-size="fit">适应正文</button>
                <span class="size-readout" id="img-size-readout"></span>
            </div>
            <textarea name="content" id="content-input" hidden></textarea>
            <div class="help-text">可用工具栏「添加图片」、Ctrl+V 粘贴截图，或把图片拖入正文；点击图片后拖右下角蓝色方块可等比调整大小。</div>
        </div>
        <div class="btn-row">
            <button type="submit" name="status" value="published" class="btn btn-primary">保存并发布</button>
            <button type="submit" name="status" value="draft" class="btn btn-outline">保存为草稿</button>
            <a href="glwz.php" class="btn btn-outline">返回管理</a>
        </div>
    </form>

    <div class="section-title">本文相册（<?= count($attachments) ?> 张）</div>
    <div data-upload-group data-article-id="<?= $id ?>" data-mode="album" data-on-upload="album">
        <button type="button" class="btn btn-pink btn-sm" data-upload-trigger>添加图片</button>
        <input type="file" name="images[]" multiple accept="image/*,video/*,.gif,.webp,.heic,.heif,.mp4,.mov,.webm,.m4v,.ogg" class="upload-input" data-upload-input>
        <span class="help-text" data-upload-status></span>
    </div>
    <div class="photo-grid" style="margin-top:10px">
        <?php if ($attachments): ?>
            <?php foreach ($attachments as $att): ?>
                <?php
                $isVideo = ($att['media_type'] ?? 'image') === 'video';
                $thumbSrc = $isVideo
                    ? 'assets/video-poster.svg'
                    : path_to_url($att['thumb_path'] !== '' ? $att['thumb_path'] : $att['orig_path']);
                $canDel = can_delete_attachment($att);
                ?>
                <div class="photo-item<?= $isVideo ? ' video-item' : '' ?>" data-photo-item data-attach-id="<?= (int)$att['id'] ?>"
                     data-name="<?= h($att['filename']) ?>"
                     data-orig="<?= h(path_to_url($att['orig_path'])) ?>"
                     data-view="<?= h(path_to_url($att['view_path'] !== '' ? $att['view_path'] : $att['orig_path'])) ?>"
                     data-media-type="<?= $isVideo ? 'video' : 'image' ?>"
                     data-taken-at="<?= h($att['taken_at'] ?? '') ?>"
                     data-can-delete="<?= $canDel ? '1' : '0' ?>"
                     <?= eb_media_info_attrs($att) ?>
                     <?= !empty($att['animated']) ? 'data-animated="1"' : '' ?>>
                    <img src="<?= h($thumbSrc) ?>" alt="<?= h($att['filename']) ?>" loading="lazy">
                    <?php if ($isVideo): ?><span class="video-badge">▶ 视频</span><?php endif; ?>
                    <?php if (!empty($att['animated'])): ?><span class="cover-gif">动图</span><?php endif; ?>
                    <div class="photo-cap"><?= h($att['filename']) ?> · <?= h(attachment_uploader_name($att)) ?></div>
                    <?php if ($canDel): ?><button type="button" class="photo-del" title="删除">&times;</button><?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-tip" style="grid-column:1/-1">暂无附件图片</div>
        <?php endif; ?>
    </div>
</div>
<script>
window.EblogCoverCandidates = <?= json_encode($coverCandidates, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
document.getElementById('article-form').addEventListener('submit', function () {
    if (window.EblogEditor && window.EblogEditor.beforeSubmit) window.EblogEditor.beforeSubmit();
    document.getElementById('content-input').value = document.getElementById('editor-area').innerHTML;
});
(function () {
    var box = document.getElementById('share-users');
    var radios = document.querySelectorAll('input[name="share_scope"]');
    function sync() {
        if (box) box.hidden = !document.querySelector('input[name="share_scope"][value="selected"]').checked;
    }
    radios.forEach(function (r) { r.addEventListener('change', sync); });
    sync();
})();
</script>
<?php require __DIR__ . '/inc/footer.php'; ?>
