<?php
/**
 * 导出离线相册包：把当前账号可见的文章与照片打包成无需服务器的静态 HTML + 图片文件
 * 解压后直接双击 index.html 即可离线浏览，也可整包传给家人
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('export_album.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));

if (!class_exists('ZipArchive')) {
    echo '<meta charset="UTF-8"><script>alert("服务器未启用 zip 扩展，无法生成离线相册");history.back();</script>';
    exit;
}
@set_time_limit(0);

$person = trim((string)($_GET['person'] ?? ''));
$place = trim((string)($_GET['place'] ?? ''));
$tagName = trim((string)($_GET['tag'] ?? ''));
$year = preg_match('/^\d{4}$/', (string)($_GET['year'] ?? '')) ? (string)$_GET['year'] : '';
$articleId = (int)($_GET['article'] ?? 0);

list($visSql, $visParams) = visible_articles_where('a');
$where = [$visSql, "a.status = 'published'"];
$params = $visParams;
foreach (['person' => $person, 'place' => $place, 'tag' => $tagName] as $kind => $val) {
    if ($val === '') continue;
    $where[] = 'EXISTS (SELECT 1 FROM tag_links tl JOIN tags t ON t.id = tl.tag_id
        JOIN attachments att2 ON att2.article_id = a.id
        WHERE tl.article_id = a.id AND (tl.attachment_id = att2.id OR tl.attachment_id = 0)
        AND t.kind = ? AND t.name = ?)';
    $params[] = $kind;
    $params[] = $val;
}
if ($year !== '') {
    $where[] = "substr(COALESCE(NULLIF(a.published_at, ''), a.created_at), 1, 4) = ?";
    $params[] = $year;
}
if ($articleId > 0) {
    $where[] = 'a.id = ?';
    $params[] = $articleId;
}
$whereSql = implode(' AND ', $where);
$stmt = db()->prepare("SELECT a.* FROM articles a WHERE $whereSql ORDER BY a.published_at DESC, a.id DESC");
$stmt->execute($params);
$articles = $stmt->fetchAll();

$zipFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'eblog_album_' . bin2hex(random_bytes(4)) . '.zip';
$zip = new ZipArchive();
if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    echo '<meta charset="UTF-8"><script>alert("创建相册包失败，请检查临时目录权限");history.back();</script>';
    exit;
}

$album = [];
$photoCount = 0;
$videoCount = 0;
foreach ($articles as $art) {
    $items = [];
    foreach (get_attachments((int)$art['id']) as $att) {
        $isVideo = ($att['media_type'] ?? 'image') === 'video';
        $origRel = (string)$att['orig_path'];
        // HEIC 原图浏览器无法直接打开，改用已生成的 JPEG 预览
        $useRel = (!$isVideo && preg_match('/\.(heic|heif)$/i', $origRel) && (string)$att['view_path'] !== '')
            ? (string)$att['view_path']
            : $origRel;
        $abs = abs_from_rel($useRel);
        if ($abs === '' || !is_file($abs)) continue;
        $ext = strtolower(eb_ext($useRel));
        $entry = 'photos/a' . (int)$att['id'] . '_' . clean_filename(eb_filename_no_ext((string)$att['filename']), 40) . ($ext !== '' ? '.' . $ext : '.jpg');
        $zip->addFile($abs, $entry);
        $tags = attachment_effective_tags((int)$art['id'], (int)$att['id']);
        $items[] = [
            'src' => path_to_url($entry),
            'name' => (string)$att['filename'],
            'uploader' => attachment_uploader_name($att),
            'date' => substr((string)($att['taken_at'] !== '' ? $att['taken_at'] : $att['created_at']), 0, 10),
            'video' => $isVideo,
            'tags' => array_merge(array_column($tags['person'], 'name'), array_column($tags['place'], 'name'), array_column($tags['tag'], 'name')),
        ];
        if ($isVideo) $videoCount++; else $photoCount++;
    }
    if ($items) {
        $album[] = [
            'title' => (string)$art['title'],
            'date' => substr(article_pub_time($art), 0, 10),
            'author' => article_author_name($art),
            'category' => get_category_name($art['category_id'] ? (int)$art['category_id'] : null),
            'items' => $items,
        ];
    }
}

$e = function ($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
$years = [];
foreach ($album as $a) {
    $y = substr($a['date'], 0, 4);
    if ($y !== '') $years[$y] = true;
}
ksort($years);
$years = array_reverse(array_keys($years));

$html = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
    . '<meta name="viewport" content="width=device-width,initial-scale=1">'
    . '<title>' . $e(EBLOG_SITE_NAME) . ' · 离线相册</title>'
    . '<style>'
    . '*{box-sizing:border-box}body{margin:0;font-family:"Microsoft YaHei",system-ui,sans-serif;background:#f5f7f9;color:#34495e}'
    . '.wrap{max-width:1100px;margin:0 auto;padding:24px 16px 60px}'
    . 'header{background:linear-gradient(100deg,#2b5d8a,#3f7caf);color:#fff;padding:26px 16px;text-align:center}'
    . 'header h1{margin:0;font-size:24px;color:#ffe27a}header p{margin:8px 0 0;font-size:13px;opacity:.9}'
    . '.bar{position:sticky;top:0;z-index:5;display:flex;gap:8px;flex-wrap:wrap;padding:10px 0;background:#f5f7f9;border-bottom:1px solid #e3e8ed}'
    . '.bar button{border:1px solid #cfdbe5;background:#fff;color:#2c6fa8;border-radius:16px;padding:5px 14px;cursor:pointer;font-size:13px}'
    . '.bar button.active{background:#2c6fa8;color:#fff;border-color:#2c6fa8}'
    . '.album{margin-top:22px}.album h2{font-size:18px;color:#2c3e50;border-left:4px solid #d9536f;padding-left:10px;margin:0 0 4px}'
    . '.meta{font-size:12px;color:#8a97a3;margin-bottom:12px}'
    . '.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px}'
    . '.card{background:#fff;border:1px solid #e3e8ed;border-radius:8px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.04)}'
    . '.card img,.card video{width:100%;height:150px;object-fit:cover;display:block;cursor:zoom-in;background:#222}'
    . '.cap{padding:7px 9px;font-size:11px;line-height:1.5}.cap .n{color:#34495e;font-weight:600;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
    . '.cap .u{color:#8a97a3}.cap .t{color:#2c6fa8;margin-top:3px}'
    . '.viewer{position:fixed;inset:0;z-index:99;background:rgba(0,0,0,.92);display:flex;flex-direction:column;align-items:center;justify-content:center}'
    . '.viewer[hidden]{display:none}.viewer img,.viewer video{max-width:96vw;max-height:82vh;object-fit:contain}'
    . '.vbar{position:absolute;top:12px;left:12px;right:12px;display:flex;align-items:center;gap:10px;color:#fff;font-size:13px}'
    . '.vbar button{margin-left:auto;border:1px solid #666;background:#333;color:#fff;border-radius:5px;padding:6px 12px;cursor:pointer}'
    . '.vnav{position:absolute;top:50%;transform:translateY(-50%);border:0;background:rgba(255,255,255,.15);color:#fff;font-size:32px;width:44px;height:60px;cursor:pointer;border-radius:6px}'
    . '.vprev{left:10px}.vnext{right:10px}'
    . '</style></head><body>'
    . '<header><h1>' . $e(EBLOG_SITE_NAME) . ' · 离线相册</h1>'
    . '<p>导出时间：' . $e(now()) . ' · 版本：' . $e(EBLOG_VERSION) . ' · ' . count($album) . ' 篇 / ' . $photoCount . ' 张照片'
    . ($videoCount > 0 ? ' / ' . $videoCount . ' 个视频' : '') . '</p></header>'
    . '<div class="wrap"><div class="bar" id="bar"><button type="button" data-year="" class="active">全部</button>';
foreach ($years as $y) {
    $html .= '<button type="button" data-year="' . $e($y) . '">' . $e($y) . ' 年</button>';
}
$html .= '</div><div id="albums">';
$idx = 0;
foreach ($album as $a) {
    $ym = substr($a['date'], 0, 4);
    $html .= '<section class="album" data-year="' . $e($ym) . '"><h2>' . $e($a['title']) . '</h2>'
        . '<div class="meta">' . $e($a['date']) . ' · ' . $e($a['author']) . ' · ' . $e($a['category']) . '</div><div class="grid">';
    foreach ($a['items'] as $it) {
        $media = $it['video']
            ? '<video src="' . $e($it['src']) . '" controls preload="metadata"></video>'
            : '<img src="' . $e($it['src']) . '" alt="' . $e($it['name']) . '" loading="lazy" data-viewer="' . $idx . '">';
        $html .= '<div class="card" data-viewer-card="' . $idx . '">' . $media
            . '<div class="cap"><span class="n" title="' . $e($it['name']) . '">' . $e($it['name']) . '</span>'
            . '<span class="u">' . $e($it['uploader']) . ' · ' . $e($it['date']) . '</span>';
        if ($it['tags']) {
            $html .= '<div class="t">' . $e(implode(' · ', $it['tags'])) . '</div>';
        }
        $html .= '</div></div>';
        $idx++;
    }
    $html .= '</div></section>';
}
$html .= '</div></div>'
    . '<div class="viewer" id="viewer" hidden><div class="vbar"><span id="vtitle"></span>'
    . '<button type="button" id="vclose">关闭 ×</button></div>'
    . '<button type="button" class="vnav vprev" id="vprev">‹</button>'
    . '<img id="vimg" src="" alt="" hidden><video id="vvideo" src="" controls hidden></video>'
    . '<button type="button" class="vnav vnext" id="vnext">›</button></div>'
    . '<script>'
    . '(function(){var cards=Array.prototype.slice.call(document.querySelectorAll("[data-viewer-card]"));'
    . 'var view=document.getElementById("viewer"),vi=document.getElementById("vimg"),vv=document.getElementById("vvideo"),vt=document.getElementById("vtitle"),cur=0;'
    . 'function show(i){if(i<0||i>=cards.length)return;cur=i;var c=cards[i],m=c.querySelector("img,video"),src=m.getAttribute("src");'
    . 'if(m.tagName==="VIDEO"){vi.hidden=true;vv.hidden=false;vv.src=src;}else{vv.hidden=true;vi.hidden=false;vi.src=src;}'
    . 'var n=c.querySelector(".n");vt.textContent=(n?n.textContent:"")+"  "+(i+1)+"/"+cards.length;view.hidden=false;}'
    . 'cards.forEach(function(c,i){var m=c.querySelector("img,video");if(m&&m.tagName==="IMG")m.addEventListener("click",function(){show(i);});});'
    . 'document.getElementById("vclose").onclick=function(){view.hidden=true;vv.pause&&vv.pause();};'
    . 'document.getElementById("vprev").onclick=function(){show(cur-1);};'
    . 'document.getElementById("vnext").onclick=function(){show(cur+1);};'
    . 'document.addEventListener("keydown",function(e){if(view.hidden)return;if(e.key==="Escape"){view.hidden=true;}else if(e.key==="ArrowLeft"){show(cur-1);}else if(e.key==="ArrowRight"){show(cur+1);}});'
    . 'var btns=Array.prototype.slice.call(document.querySelectorAll("#bar button"));'
    . 'btns.forEach(function(b){b.onclick=function(){btns.forEach(function(x){x.classList.remove("active");});b.classList.add("active");'
    . 'var y=b.getAttribute("data-year");document.querySelectorAll(".album").forEach(function(s){s.hidden=!!y&&s.getAttribute("data-year")!==y;});}});'
    . '})();</script></body></html>';

$zip->addFromString('index.html', $html);
$readme = EBLOG_SITE_NAME . ' 离线相册包' . "\r\n"
    . '导出时间：' . now() . "\r\n"
    . '程序版本：' . EBLOG_VERSION . "\r\n"
    . '内容：' . count($album) . ' 篇文章，' . $photoCount . ' 张照片' . ($videoCount > 0 ? '，' . $videoCount . ' 个视频' : '') . "\r\n"
    . "\r\n"
    . '使用方法：解压后双击 index.html 即可在浏览器中离线浏览，无需服务器和网络。' . "\r\n"
    . '把整个文件夹拷贝给家人，或用网盘分享，即可长期保存与传承。' . "\r\n"
    . '本包仅包含当前登录账号有权查看的内容。' . "\r\n";
$zip->addFromString('使用说明.txt', $readme);
$zip->close();

if (!is_file($zipFile) || filesize($zipFile) < 100) {
    @unlink($zipFile);
    echo '<meta charset="UTF-8"><script>alert("相册包生成失败");history.back();</script>';
    exit;
}
$dlName = EBLOG_SITE_NAME . '_离线相册_' . date('Y-m-d_His') . '.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="eblog_offline_album_' . date('Ymd_His') . '.zip"; filename*=UTF-8\'\'' . rawurlencode($dlName));
header('Content-Length: ' . (string)filesize($zipFile));
header('Cache-Control: private, no-store');
readfile($zipFile);
@unlink($zipFile);
exit;
