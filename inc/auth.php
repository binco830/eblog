<?php
/**
 * 账号体系：注册、登录、会话、角色与用户管理
 * 首个注册账号自动成为管理员，并自动关闭开放注册
 */
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

/** 简易 CSRF 令牌 */
function eb_csrf_token(): string
{
    if (empty($_SESSION['eblog_csrf'])) {
        $_SESSION['eblog_csrf'] = bin2hex(random_bytes(24));
    }
    return (string)$_SESSION['eblog_csrf'];
}

function eb_csrf_check(): bool
{
    $token = (string)($_POST['csrf'] ?? '');
    return $token !== '' && !empty($_SESSION['eblog_csrf'])
        && hash_equals((string)$_SESSION['eblog_csrf'], $token);
}

function allow_register(): bool
{
    return setting('allow_register', '1') === '1';
}

function user_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

function valid_username(string $s): bool
{
    return (bool)preg_match('/^[A-Za-z0-9]{3,30}$/', $s);
}

function valid_password(string $s): bool
{
    return strlen($s) >= 6 && strlen($s) <= 100;
}

function valid_email(string $s): bool
{
    return strlen($s) <= 120 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false;
}

/** 昵称：清理首尾空白与 HTML 标签，1~30 字符 */
function clean_nickname(string $s): string
{
    $s = trim(strip_tags($s));
    $s = preg_replace('/\s+/u', ' ', $s) ?? '';
    return mb_substr($s, 0, 30, 'UTF-8');
}

/** 注册新账号；返回 [是否成功, 错误提示] */
function register_user(string $username, string $password, string $email): array
{
    $username = trim($username);
    $email = trim($email);
    if (!valid_username($username)) {
        return [false, '账号需为 3~30 位字母或数字'];
    }
    if (!valid_password($password)) {
        return [false, '密码长度需为 6~100 位'];
    }
    if (!valid_email($email)) {
        return [false, '请输入有效的邮箱地址'];
    }
    $pdo = db();
    $first = user_count() === 0;
    if (!$first && !allow_register()) {
        return [false, '当前未开放注册'];
    }
    $chk = $pdo->prepare('SELECT 1 FROM users WHERE username = ? OR email = ? LIMIT 1');
    $chk->execute([$username, $email]);
    if ($chk->fetch()) {
        return [false, '账号或邮箱已被注册'];
    }
    $now = now();
    $stmt = $pdo->prepare('INSERT INTO users
        (username, password_hash, nickname, email, is_admin, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $username,
        password_hash($password, PASSWORD_DEFAULT),
        $username,
        $email,
        $first ? 1 : 0,
        $now,
        $now,
    ]);
    if ($first) {
        set_setting('allow_register', '0');
    }
    return [true, ''];
}

/** 管理员新增账号（不受开放注册开关限制） */
function admin_create_user(string $username, string $password, string $email, string $nickname, bool $isAdmin): array
{
    if (!is_admin()) {
        return [false, '需要管理员权限'];
    }
    $username = trim($username);
    $email = trim($email);
    $nickname = clean_nickname($nickname);
    if ($nickname === '') {
        $nickname = $username;
    }
    if (!valid_username($username)) {
        return [false, '账号需为 3~30 位字母或数字'];
    }
    if (!valid_password($password)) {
        return [false, '密码长度需为 6~100 位'];
    }
    if (!valid_email($email)) {
        return [false, '请输入有效的邮箱地址'];
    }
    $pdo = db();
    $chk = $pdo->prepare('SELECT 1 FROM users WHERE username = ? OR email = ? LIMIT 1');
    $chk->execute([$username, $email]);
    if ($chk->fetch()) {
        return [false, '账号或邮箱已被注册'];
    }
    $now = now();
    $stmt = $pdo->prepare('INSERT INTO users
        (username, password_hash, nickname, email, is_admin, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $username,
        password_hash($password, PASSWORD_DEFAULT),
        $nickname,
        $email,
        $isAdmin ? 1 : 0,
        $now,
        $now,
    ]);
    return [true, ''];
}

/** 账号密码登录；返回 [是否成功, 错误提示] */
function attempt_login(string $username, string $password): array
{
    $username = trim($username);
    $fail = $_SESSION['eblog_login_fail'] ?? ['count' => 0, 'first' => 0];
    if ((int)$fail['count'] >= 5 && time() - (int)$fail['first'] < 60) {
        return [false, '登录失败次数过多，请 60 秒后再试'];
    }
    if (time() - (int)$fail['first'] > 600) {
        $fail = ['count' => 0, 'first' => 0];
    }
    if ($username === '' || $password === '') {
        return [false, '请输入账号和密码'];
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($password, (string)$row['password_hash'])) {
        $_SESSION['eblog_login_fail'] = [
            'count' => (int)$fail['count'] + 1,
            'first' => (int)$fail['first'] > 0 ? (int)$fail['first'] : time(),
        ];
        return [false, '账号或密码不正确'];
    }
    if (!empty($row['is_deactivated'])) {
        return [false, '该账号已注销，无法登录'];
    }
    unset($_SESSION['eblog_login_fail']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION['eblog_user'] = [
        'id' => (int)$row['id'],
        'username' => (string)$row['username'],
        'nickname' => (string)$row['nickname'],
        'email' => (string)$row['email'],
        'is_admin' => (bool)$row['is_admin'],
    ];
    return [true, ''];
}

/** 每次加载页面时同步数据库中的用户资料与角色，删除的账号立即失效 */
function refresh_session_user(): void
{
    $u = current_user();
    if ($u === null) {
        return;
    }
    $stmt = db()->prepare('SELECT id, username, nickname, email, is_admin FROM users WHERE id = ? AND is_deactivated = 0 LIMIT 1');
    $stmt->execute([$u['id']]);
    $row = $stmt->fetch();
    if (!$row) {
        $_SESSION['eblog_user'] = null;
        return;
    }
    $_SESSION['eblog_user'] = [
        'id' => (int)$row['id'],
        'username' => (string)$row['username'],
        'nickname' => (string)$row['nickname'],
        'email' => (string)$row['email'],
        'is_admin' => (bool)$row['is_admin'],
    ];
}

function do_logout(): void
{
    cleanup_session_tmp();
    $_SESSION['eblog_user'] = null;
    $_SESSION['eblog_login_fail'] = [];
    $_SESSION['eblog_pending_uploads'] = [];
    unset($_SESSION['eblog_tmp_token']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/** 全部账号（含已注销但数据保留的账号，供管理页面展示） */
function all_users(): array
{
    return db()->query('SELECT id, username, nickname, email, is_admin, is_deactivated, created_at, updated_at
        FROM users ORDER BY is_deactivated ASC, is_admin DESC, id ASC')->fetchAll();
}

/** 有效账号（供分享范围选择等场景使用，不含已注销账号） */
function active_users(): array
{
    return db()->query('SELECT id, username, nickname, email, is_admin, is_deactivated, created_at, updated_at
        FROM users WHERE is_deactivated = 0 ORDER BY is_admin DESC, id ASC')->fetchAll();
}

/** 用户自己修改账号、昵称、邮箱、密码（改密码需验证原密码） */
function update_own_profile(string $username, string $nickname, string $newPwd, string $oldPwd, string $email = ''): array
{
    $u = current_user();
    if ($u === null) {
        return [false, '请先登录'];
    }
    $username = trim($username);
    $nickname = clean_nickname($nickname);
    $email = trim($email);
    if ($email === '') {
        $email = (string)($u['email'] ?? '');
    }
    if (!valid_username($username)) {
        return [false, '账号需为 3~30 位字母或数字'];
    }
    if ($nickname === '') {
        return [false, '昵称不能为空'];
    }
    if (!valid_email($email)) {
        return [false, '请输入有效的邮箱地址'];
    }
    $pdo = db();
    $chk = $pdo->prepare('SELECT 1 FROM users WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
    $chk->execute([$username, $email, $u['id']]);
    if ($chk->fetch()) {
        return [false, '该账号或邮箱已被使用'];
    }
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$u['id']]);
    $hash = (string)$stmt->fetchColumn();
    $setPwd = $newPwd !== '';
    if ($setPwd) {
        if (!valid_password($newPwd)) {
            return [false, '新密码长度需为 6~100 位'];
        }
        if (!password_verify($oldPwd, $hash)) {
            return [false, '原密码不正确'];
        }
    }
    if ($setPwd) {
        $upd = $pdo->prepare('UPDATE users SET username = ?, nickname = ?, email = ?, password_hash = ?, updated_at = ? WHERE id = ?');
        $upd->execute([$username, $nickname, $email, password_hash($newPwd, PASSWORD_DEFAULT), now(), $u['id']]);
    } else {
        $upd = $pdo->prepare('UPDATE users SET username = ?, nickname = ?, email = ?, updated_at = ? WHERE id = ?');
        $upd->execute([$username, $nickname, $email, now(), $u['id']]);
    }
    sync_user_author_name((int)$u['id'], $nickname);
    refresh_session_user();
    return [true, ''];
}

/** 昵称修改后同步历史文章的作者文本（评论/附件通过 user_id 实时取昵称） */
function sync_user_author_name(int $userId, string $nickname): void
{
    db()->prepare('UPDATE articles SET author = ? WHERE user_id = ?')->execute([$nickname, $userId]);
}

/** 管理员修改指定用户：账号、昵称、密码（留空不改）、管理员权限 */
function admin_update_user(int $id, string $username, string $nickname, string $newPwd, bool $isAdmin): array
{
    if (!is_admin()) {
        return [false, '需要管理员权限'];
    }
    $username = trim($username);
    $nickname = clean_nickname($nickname);
    if (!valid_username($username)) {
        return [false, '账号需为 3~30 位字母或数字'];
    }
    if ($nickname === '') {
        return [false, '昵称不能为空'];
    }
    if ($newPwd !== '' && !valid_password($newPwd)) {
        return [false, '新密码长度需为 6~100 位'];
    }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return [false, '用户不存在'];
    }
    if (!empty($row['is_deactivated'])) {
        return [false, '该账号已注销，不能编辑，请使用「清空该账号数据」'];
    }
    $chk = $pdo->prepare('SELECT 1 FROM users WHERE username = ? AND id <> ? LIMIT 1');
    $chk->execute([$username, $id]);
    if ($chk->fetch()) {
        return [false, '该账号已被使用'];
    }
    $targetAdmin = (bool)$row['is_admin'];
    if ($targetAdmin && !$isAdmin && admin_count() <= 1) {
        return [false, '系统至少保留一位管理员，不能取消其管理员权限'];
    }
    $adminInt = $isAdmin ? 1 : 0;
    if ($newPwd !== '') {
        $upd = $pdo->prepare('UPDATE users SET username = ?, nickname = ?, password_hash = ?, is_admin = ?, updated_at = ? WHERE id = ?');
        $upd->execute([$username, $nickname, password_hash($newPwd, PASSWORD_DEFAULT), $adminInt, now(), $id]);
    } else {
        $upd = $pdo->prepare('UPDATE users SET username = ?, nickname = ?, is_admin = ?, updated_at = ? WHERE id = ?');
        $upd->execute([$username, $nickname, $adminInt, now(), $id]);
    }
    sync_user_author_name($id, $nickname);
    refresh_session_user();
    return [true, ''];
}

function admin_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM users WHERE is_admin = 1 AND is_deactivated = 0')->fetchColumn();
}

/** 账号管理操作前的安全检查：禁止处理自己与最后一位有效管理员 */
function admin_user_guard(int $id, array &$row = []): array
{
    if (!is_admin()) {
        return [false, '需要管理员权限'];
    }
    $u = current_user();
    if ($id === (int)$u['id']) {
        return [false, '不能处理当前登录的账号'];
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) {
        return [false, '用户不存在'];
    }
    $row = $found;
    if ((int)$found['is_admin'] === 1 && empty($found['is_deactivated']) && admin_count() <= 1) {
        return [false, '系统至少保留一位管理员，不能注销或清空该账号'];
    }
    return [true, ''];
}

/** 彻底删除某账号创建的所有数据：其撰写的文章及相片包、他文下上传的图片、评论、分享关系 */
function purge_user_data(int $id): void
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT id FROM articles WHERE user_id = ?');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $aid) {
        delete_article_cascade((int)$aid);
    }
    $attStmt = $pdo->prepare('SELECT * FROM attachments WHERE user_id = ?');
    $attStmt->execute([$id]);
    $affected = [];
    foreach ($attStmt->fetchAll() as $att) {
        $affected[(int)$att['article_id']] = true;
        foreach (array_filter([$att['orig_path'], $att['view_path'], $att['thumb_path']]) as $rel) {
            $abs = abs_from_rel((string)$rel);
            if ($abs !== '' && is_file($abs)) {
                @unlink($abs);
            }
        }
    }
    $pdo->prepare('DELETE FROM attachments WHERE user_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM comments WHERE user_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM article_shares WHERE user_id = ?')->execute([$id]);
    // 修正被删图片所在文章的封面
    foreach (array_keys($affected) as $aid) {
        $art = get_article($aid);
        if (!$art) {
            continue;
        }
        $cur = (string)$art['cover'];
        $exists = false;
        if ($cur !== '' && is_file(abs_from_rel($cur))) {
            $chk = $pdo->prepare("SELECT 1 FROM attachments WHERE article_id = ? AND orig_path = ? AND media_type = 'image' LIMIT 1");
            $chk->execute([$aid, $cur]);
            $exists = (bool)$chk->fetchColumn();
        }
        if (!$exists) {
            $next = $pdo->prepare("SELECT orig_path FROM attachments WHERE article_id = ? AND media_type = 'image' ORDER BY id ASC LIMIT 1");
            $next->execute([$aid]);
            $cover = (string)($next->fetchColumn() ?: '');
            $pdo->prepare('UPDATE articles SET cover = ? WHERE id = ?')->execute([$cover, $aid]);
            $pdo->prepare('UPDATE attachments SET is_cover = CASE WHEN orig_path = ? THEN 1 ELSE 0 END WHERE article_id = ?')
                ->execute([$cover, $aid]);
        }
    }
}

/** 只注销账号、保留其文章/照片/评论；账号仍显示在管理列表，可再单独清空数据 */
function admin_deactivate_user(int $id): array
{
    $row = [];
    list($ok, $err) = admin_user_guard($id, $row);
    if (!$ok) {
        return [false, $err];
    }
    if (!empty($row['is_deactivated'])) {
        return [false, '该账号已注销'];
    }
    db()->prepare('UPDATE users SET is_deactivated = 1, password_hash = ?, updated_at = ? WHERE id = ?')
        ->execute([password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), now(), $id]);
    return [true, ''];
}

/** 清空该账号的全部数据并删除账号（账号不再显示在管理列表） */
function admin_purge_user(int $id): array
{
    $row = [];
    list($ok, $err) = admin_user_guard($id, $row);
    if (!$ok) {
        return [false, $err];
    }
    purge_user_data($id);
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    return [true, ''];
}

/** 管理员删除账号入口：mode=deactivate（仅注销保留数据）或 purge（连同全部数据删除） */
function admin_delete_user(int $id, string $mode = 'deactivate'): array
{
    if ($mode === 'purge') {
        return admin_purge_user($id);
    }
    if ($mode === 'deactivate') {
        return admin_deactivate_user($id);
    }
    return [false, '未知操作'];
}
