<?php
/**
 * 版本号单点同步工具
 * 唯一真源：inc/config.php 中的 EBLOG_VERSION
 * 用法：php tools/sync_version.php [--check]
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.' . PHP_EOL);
}

$root = dirname(__DIR__);
$config = file_get_contents($root . '/inc/config.php');
if ($config === false || !preg_match("/define\s*\(\s*'EBLOG_VERSION'\s*,\s*'([^']+)'\s*\)/", $config, $m)) {
    fwrite(STDERR, "无法从 inc/config.php 读取 EBLOG_VERSION\n");
    exit(1);
}
$ver = $m[1];
$tag = 'v' . ltrim($ver, 'Vv');

$targets = [
    'README.md' => [
        '/当前版本 \*\*[^*]+\*\*/u' => '当前版本 **' . $ver . '**',
        '/git tag v[0-9A-Za-z._-]+/' => 'git tag ' . $tag,
        '/git push origin v[0-9A-Za-z._-]+/' => 'git push origin ' . $tag,
    ],
    'Dockerfile' => [
        '/^# e家记 [^\s]+ ——/mu' => '# e家记 ' . $ver . ' ——',
    ],
    'compose.local.yml' => [
        '/image: eblog:[^\s]+/' => 'image: eblog:' . $tag,
    ],
];

$check = in_array('--check', $argv, true);
$bad = 0;
foreach ($targets as $rel => $rules) {
    $path = $root . '/' . $rel;
    $src = file_get_contents($path);
    if ($src === false) {
        fwrite(STDERR, "缺少文件：$rel\n");
        $bad++;
        continue;
    }
    $out = $src;
    foreach ($rules as $pattern => $replacement) {
        $out = preg_replace($pattern, $replacement, $out);
    }
    if ($out !== $src) {
        if ($check) {
            echo "[不一致] $rel\n";
            $bad++;
        } else {
            file_put_contents($path, $out);
            echo "[已同步] $rel\n";
        }
    } else {
        echo "[一致]   $rel\n";
    }
}
echo "版本：{$ver}（发布 tag：{$tag}）\n";
exit($check && $bad > 0 ? 1 : 0);
