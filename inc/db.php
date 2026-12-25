<?php
/**
 * SQLite 数据库连接与初始化
 */
declare(strict_types=1);
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . EBLOG_DB, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    init_db($pdo);
    return $pdo;
}

function init_db(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key_name TEXT PRIMARY KEY,
            value TEXT NOT NULL DEFAULT ''
        );
        CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS articles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            summary TEXT NOT NULL DEFAULT '',
            content TEXT NOT NULL DEFAULT '',
            author TEXT NOT NULL DEFAULT '家庭成员',
            category_id INTEGER DEFAULT NULL,
            cover TEXT NOT NULL DEFAULT '',
            photo_dir TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'published' CHECK(status IN ('published','draft')),
            views INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            published_at TEXT NOT NULL DEFAULT '',
            FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
        );
        CREATE TABLE IF NOT EXISTS attachments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            article_id INTEGER NOT NULL,
            filename TEXT NOT NULL DEFAULT '',
            orig_path TEXT NOT NULL,
            view_path TEXT NOT NULL DEFAULT '',
            thumb_path TEXT NOT NULL DEFAULT '',
            is_cover INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS comments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            article_id INTEGER NOT NULL,
            author TEXT NOT NULL DEFAULT '访客',
            content TEXT NOT NULL,
            ip TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_articles_status ON articles(status, published_at DESC);
        CREATE INDEX IF NOT EXISTS idx_articles_category ON articles(category_id);
        CREATE INDEX IF NOT EXISTS idx_attachments_article ON attachments(article_id);
        CREATE INDEX IF NOT EXISTS idx_comments_article ON comments(article_id);
    ");

    // 兼容旧库：补充动图标记、拍摄时间、媒体类型字段
    $attCols = $pdo->query('PRAGMA table_info(attachments)')->fetchAll();
    $colNames = array_column($attCols, 'name');
    $extraCols = [
        'animated' => 'INTEGER NOT NULL DEFAULT 0',
        'taken_at' => "TEXT NOT NULL DEFAULT ''",
        'media_type' => "TEXT NOT NULL DEFAULT 'image'",
        'exif_checked' => 'INTEGER NOT NULL DEFAULT 0',
    ];
    foreach ($extraCols as $col => $ddl) {
        if (!in_array($col, $colNames, true)) {
            $pdo->exec('ALTER TABLE attachments ADD COLUMN ' . $col . ' ' . $ddl);
        }
    }

    // 站点名称固定为「e家记」，不再允许自定义；清理旧库遗留的 site_name 记录
    $pdo->exec("DELETE FROM settings WHERE key_name = 'site_name'");

    $defaults = [
        'login_password' => '123',
        'admin_password' => '456',
        'about_content' => '<p>「e家记」是 e家科技 为一家人打造的私密图文记忆册。</p>'
            . '<p>在这里可以记录家庭里的大事小事、孩子成长的点点滴滴，也能把旅行中分散在家人手机里的相片整理成一篇篇图文，随时翻看、留言互动。</p>'
            . '<p>愿岁月留痕，愿这个函数之家越来越温暖。</p>',
    ];
    $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key_name, value) VALUES (:k, :v)');
    foreach ($defaults as $k => $v) {
        $stmt->execute([':k' => $k, ':v' => $v]);
    }
    // 旧默认关于文案含旧站名，自动迁移到「e家记」（用户自定义内容不受影响）
    $oldAbout = '<p>「e家-家庭博客」是我们自己的温馨小家。</p>'
        . '<p>在这里可以记录家庭里的大事小事、孩子成长的点点滴滴，也能把一家人的相片分门别类地存放起来，随时翻看、留言互动。</p>'
        . '<p>愿岁月留痕，愿这个函数之家越来越温暖。</p>';
    $curStmt = $pdo->prepare('SELECT value FROM settings WHERE key_name = ?');
    $curStmt->execute(['about_content']);
    if ((string)$curStmt->fetchColumn() === $oldAbout) {
        $pdo->prepare('UPDATE settings SET value = ? WHERE key_name = ?')
            ->execute([$defaults['about_content'], 'about_content']);
    }

    $count = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    if ($count === 0) {
        $now = date('Y-m-d H:i:s');
        $ins = $pdo->prepare('INSERT INTO categories (name, sort_order, created_at) VALUES (?, ?, ?)');
        foreach (['家庭日记', '孩子成长', '旅行出游', '生活点滴', '家庭相册'] as $i => $name) {
            $ins->execute([$name, $i + 1, $now]);
        }
    }
}
