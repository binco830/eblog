<?php
/**
 * CLI 密码重置工具（忘记管理员密码时使用，仅命令行可运行）
 * 用法：
 *   php tools/reset_password.php --list
 *   php tools/reset_password.php <账号> <新密码>
 * 容器内：
 *   docker exec -it eblog php tools/reset_password.php admin 新密码
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.' . PHP_EOL);
}
require_once dirname(__DIR__) . '/inc/db.php';

$pdo = db();

if (in_array('--list', $argv, true)) {
    $rows = $pdo->query('SELECT username, nickname, is_admin, is_deactivated FROM users ORDER BY id')->fetchAll();
    if (!$rows) {
        echo "暂无账号\n";
        exit(0);
    }
    foreach ($rows as $r) {
        echo sprintf(
            "%-20s %-16s %s%s\n",
            $r['username'],
            $r['nickname'],
            ((int)$r['is_admin'] === 1 ? '管理员' : '成员'),
            ((int)$r['is_deactivated'] === 1 ? '（已注销）' : '')
        );
    }
    exit(0);
}

$username = trim((string)($argv[1] ?? ''));
$password = (string)($argv[2] ?? '');
if ($username === '' || $password === '') {
    fwrite(STDERR, "用法：php tools/reset_password.php --list\n      php tools/reset_password.php <账号> <新密码>\n");
    exit(1);
}
if (strlen($password) < 6 || strlen($password) > 100) {
    fwrite(STDERR, "密码长度需为 6~100 位\n");
    exit(1);
}

$stmt = $pdo->prepare('SELECT id, is_deactivated FROM users WHERE username = ? LIMIT 1');
$stmt->execute([$username]);
$row = $stmt->fetch();
if (!$row) {
    fwrite(STDERR, "账号不存在：$username\n可先运行 --list 查看账号\n");
    exit(1);
}
if ((int)$row['is_deactivated'] === 1) {
    fwrite(STDERR, "该账号已注销，不能重置密码\n");
    exit(1);
}

$upd = $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?');
$upd->execute([password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), (int)$row['id']]);
echo "账号 $username 的密码已重置。建议重启容器使旧登录会话失效。\n";
