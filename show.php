<?php
/**
 * 文章展示页：正文图文、相册区（批量传图/缩略图/大图预览/原图/删除）、评论区
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$article = get_article($id);
if (!$article || !can_view_article($article)) {
    http_response_code(404);
    echo '<meta charset="UTF-8"><h2>文章不存在或你无权查看</h2><p><a href="index.php">返回首页</a></p>';
    exit;
}
if ($article['status'] === 'published') {
    db()->prepare('UPDATE articles SET views = views + 1 WHERE id = ?')->execute([$id]);
}
$attachments = get_attachments($id);
$comments = get_comments($id);
$pageTitle = $article['title'];
$navActive = 'home';
$layout = 'public';
?>
<?php require __DIR__ . '/inc/header.php'; ?>

<aside class="sidebar">
    <h3 class="side-title">栏目分类</h3>
    <ul class="cat-list">
        <li><a href="index.php">全部文章</a></li>
        <?php foreach (get_categories() as $c): ?>
            <li><a href="index.php?cat=<?= (int)$c['id'] ?>" class="<?= (int)$article['category_id'] === (int)$c['id'] ? 'active' : '' ?>"><?= h($c['name']) ?></a></li>
        <?php endforeach; ?>
    </ul>
    <h3 class="side-title small">文章时间轴</h3>
    <ul class="side-timeline">
        <?php
        list($visSql, $visParams) = visible_articles_where('a');
        $sideStmt = db()->prepare('SELECT a.id, a.title, a.published_at, a.created_at FROM articles a WHERE ' . $visSql . ' ORDER BY a.published_at DESC, a.id DESC LIMIT 20');
        $sideStmt->execute($visParams);
        foreach ($sideStmt->fetchAll() as $sa):
        ?>
            <?php list($sd, $st) = timeline_date_parts(article_pub_time($sa)); ?>
            <li>
                <a href="show.php?id=<?= (int)$sa['id'] ?>" title="<?= h(article_pub_time($sa)) ?>" class="<?= (int)$sa['id'] === $id ? 'active' : '' ?>">
                    <span class="st-date"><?= h($sd) ?><?= $st !== '' ? ' ' . h($st) : '' ?></span>
                    <span class="st-title"><?= h($sa['title']) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</aside>

<main class="main-column">
    <article class="panel">
        <h1 class="article-detail-title"><?= h($article['title']) ?></h1>
        <div class="article-detail-meta">
            <span>发布时间：<?= h($article['published_at'] !== '' ? $article['published_at'] : $article['created_at']) ?></span>
            <span>作者：<?= h(article_author_name($article)) ?></span>
            <span>所属栏目：<?= h(get_category_name($article['category_id'] ? (int)$article['category_id'] : null)) ?></span>
            <span>评论：<?= count($comments) ?>条</span>
            <?php if ($article['status'] === 'draft'): ?><span class="badge badge-draft">草稿预览</span><?php endif; ?>
        </div>
        <?php $articleTagGroups = entity_tags($id, 0); ?>
        <?php if (array_filter($articleTagGroups)): ?>
        <div class="article-tag-line"><span>标签：</span>
            <?php foreach ($articleTagGroups as $kind => $items): ?>
                <?php foreach ($items as $it): ?>
                    <a class="photo-tag-chip" href="photos.php?<?= h($kind) ?>=<?= rawurlencode($it['name']) ?>"><?= h($it['name']) ?></a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="article-content"><?= render_article_content($article) ?></div>

        <div class="section-title">相册区</div>
        <div class="btn-row" style="margin-top:10px"
             data-upload-group data-article-id="<?= $id ?>" data-mode="album" data-on-upload="album">
            <button type="button" class="btn btn-pink" data-upload-trigger>添加图片</button>
            <?php if (can_edit_article($article)): ?>
                <button type="button" class="btn btn-outline" data-tag-edit data-article-id="<?= $id ?>" data-attachment-id="0">🏷 文章标签</button>
            <?php endif; ?>
            <input type="file" name="images[]" multiple accept="image/*,video/*,.gif,.webp,.heic,.heif,.mp4,.mov,.webm,.m4v,.ogg" class="upload-input" data-upload-input>
            <?php if ($attachments): ?>
                <a href="download_article.php?id=<?= $id ?>" class="btn btn-outline" title="打包下载本页全部照片和视频">下载本页照片</a>
            <?php else: ?>
                <span class="btn btn-outline disabled" title="暂无照片可下载">下载本页照片</span>
            <?php endif; ?>
            <span class="help-text" data-upload-status></span>
        </div>
        <div class="photo-grid" id="photo-grid">
            <?php if ($attachments): ?>
                <?php foreach ($attachments as $att): ?>
                    <?php
                    $isVideo = ($att['media_type'] ?? 'image') === 'video';
                    $thumbSrc = $isVideo
                        ? 'assets/video-poster.svg'
                        : path_to_url($att['thumb_path'] !== '' ? $att['thumb_path'] : $att['orig_path']);
                    $canDel = can_delete_attachment($att);
                    ?>
                    <div class="photo-item<?= $isVideo ? ' video-item' : '' ?>" data-photo-item
                         data-attach-id="<?= (int)$att['id'] ?>"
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
                        <div class="photo-cap"><span class="photo-name" title="<?= h($att['filename']) ?>"><?= h($att['filename']) ?></span><span class="photo-uploader">上传者：<?= h(attachment_uploader_name($att)) ?></span></div>
                        <?php if (can_edit_article($article)): ?>
                            <button type="button" class="photo-tag-btn" title="设置人物/地点/标签"
                                    data-tag-edit data-article-id="<?= $id ?>" data-attachment-id="<?= (int)$att['id'] ?>">🏷</button>
                        <?php endif; ?>
                        <?php if ($canDel): ?><button type="button" class="photo-del" title="删除">&times;</button><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-tip" style="grid-column:1/-1">还没有附件照片，点击“添加图片”上传照片或视频吧。</div>
            <?php endif; ?>
        </div>

        <div class="section-title" id="comments">评论区</div>
        <form action="comment.php" method="post" style="margin-top:12px" id="comment-form">
            <input type="hidden" name="article_id" value="<?= $id ?>">
            <div class="form-row">
                <div class="form-group" style="max-width:220px">
                    <label>评论昵称</label>
                    <input class="form-control" value="<?= h(current_nickname()) ?>" readonly>
                </div>
            </div>
            <div class="form-group">
                <label for="cm-content">评论内容</label>
                <div class="editor-toolbar">
                    <span class="emoji-wrap"><button type="button" data-emoji-target="cm-content" title="插入表情">😊 表情</button></span>
                    <span class="emoji-wrap"><button type="button" data-color-target="cm-content" data-color-mode="foreColor" title="字体颜色">A<span style="color:#e74c3c">▾</span></button></span>
                    <span class="sep"></span>
                    <button type="button" data-cmd="bold" title="加粗"><b>B</b></button>
                    <button type="button" data-cmd="italic" title="斜体"><i>I</i></button>
                    <button type="button" data-cmd="underline" title="下划线"><u>U</u></button>
                </div>
                <div id="cm-content" class="editor-area comment-editor" contenteditable="true" data-placeholder="写下想说的话…"></div>
                <textarea name="content" id="cm-content-input" hidden></textarea>
            </div>
            <button type="submit" class="btn btn-primary">发表评论</button>
        </form>
        <div style="margin-top:16px">
            <?php if ($comments): ?>
                <?php foreach ($comments as $cm): ?>
                    <div class="comment-item">
                        <div class="comment-head">
                            <strong><?= h(comment_author_name($cm)) ?></strong>
                            <span><?= h($cm['created_at']) ?></span>
                            <?php if (can_delete_comment($cm)): ?>
                            <form method="post" action="comment.php" style="margin-left:auto" onsubmit="return confirm('确定删除这条评论吗？')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$cm['id'] ?>">
                                <input type="hidden" name="article_id" value="<?= $id ?>">
                                <button type="submit" class="btn btn-danger btn-sm">删除</button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <div class="comment-body"><?= sanitize_html($cm['content']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-tip">还没有评论，来抢个沙发吧。</div>
            <?php endif; ?>
        </div>
        <script>
        document.getElementById('comment-form').addEventListener('submit', function () {
            if (window.EblogEditor && window.EblogEditor.beforeSubmit) window.EblogEditor.beforeSubmit();
            document.getElementById('cm-content-input').value = document.getElementById('cm-content').innerHTML;
        });
        </script>
    </article>

    <?php
    $tagMap = [];
    foreach (array_merge([['id' => 0]], $attachments) as $trow) {
        $g = entity_tags($id, (int)$trow['id']);
        $tagMap[(int)$trow['id']] = [
            'person' => implode('，', array_column($g['person'], 'name')),
            'place'  => implode('，', array_column($g['place'], 'name')),
            'tag'    => implode('，', array_column($g['tag'], 'name')),
        ];
    }
    ?>
    <script>window.EblogArticleTags = <?= json_encode($tagMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <div id="tag-modal" class="tag-modal" hidden>
        <div class="tag-modal-backdrop" data-tag-close="1"></div>
        <div class="tag-modal-panel">
            <div class="tag-modal-head">
                <strong id="tag-modal-title">设置标签</strong>
                <button type="button" data-tag-close="1" aria-label="关闭">×</button>
            </div>
            <form id="tag-modal-form">
                <input type="hidden" name="csrf" value="<?= h(eb_csrf_token()) ?>">
                <input type="hidden" name="article_id" id="tag-article-id" value="">
                <input type="hidden" name="attachment_id" id="tag-attachment-id" value="">
                <div class="form-group"><label>人物（多个用逗号分隔）</label><input class="form-control" name="persons" id="tag-persons" placeholder="例如：爸爸、妈妈、小明"></div>
                <div class="form-group"><label>地点（多个用逗号分隔）</label><input class="form-control" name="places" id="tag-places" placeholder="例如：龙川、罗浮山、家里"></div>
                <div class="form-group"><label>标签（多个用逗号分隔）</label><input class="form-control" name="tags" id="tag-tags" placeholder="例如：生日、春节、旅行"></div>
                <div class="btn-row">
                    <button type="submit" class="btn btn-primary">保存标签</button>
                    <button type="button" class="btn btn-outline" data-tag-close="1">取消</button>
                </div>
                <div class="help-text" id="tag-modal-msg"></div>
            </form>
        </div>
    </div>
</main>

<?php require __DIR__ . '/inc/footer.php'; ?>
