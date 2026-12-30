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
    $pdo->exec('PRAGMA busy_timeout = 10000');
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
        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT NOT NULL,
            nickname TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE COLLATE NOCASE,
            is_admin INTEGER NOT NULL DEFAULT 0,
            is_deactivated INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS articles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            summary TEXT NOT NULL DEFAULT '',
            content TEXT NOT NULL DEFAULT '',
            author TEXT NOT NULL DEFAULT '家庭成员',
            user_id INTEGER DEFAULT NULL,
            share_scope TEXT NOT NULL DEFAULT 'all' CHECK(share_scope IN ('all','selected','private')),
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
            user_id INTEGER DEFAULT NULL,
            view_path TEXT NOT NULL DEFAULT '',
            thumb_path TEXT NOT NULL DEFAULT '',
            is_cover INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 0,
            animated INTEGER NOT NULL DEFAULT 0,
            taken_at TEXT NOT NULL DEFAULT '',
            media_type TEXT NOT NULL DEFAULT 'image',
            exif_checked INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS comments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            article_id INTEGER NOT NULL,
            author TEXT NOT NULL DEFAULT '访客',
            user_id INTEGER DEFAULT NULL,
            content TEXT NOT NULL,
            ip TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS article_shares (
            article_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            PRIMARY KEY (article_id, user_id),
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );
        CREATE TABLE IF NOT EXISTS tags (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL COLLATE NOCASE,
            kind TEXT NOT NULL DEFAULT 'tag' CHECK(kind IN ('person','place','tag')),
            created_at TEXT NOT NULL,
            UNIQUE(kind, name)
        );
        CREATE TABLE IF NOT EXISTS tag_links (
            tag_id INTEGER NOT NULL,
            article_id INTEGER NOT NULL,
            attachment_id INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY (tag_id, article_id, attachment_id),
            FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE,
            FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS idx_tags_kind ON tags(kind, name);
        CREATE INDEX IF NOT EXISTS idx_tag_links_article ON tag_links(article_id, attachment_id);
        ");
    // 早期测试库可能残留带 attachment_id 外键的 tag_links，会导致文章级标签（attachment_id=0）写入失败
    ensure_tag_links_schema($pdo);
    $pdo->exec("
        CREATE INDEX IF NOT EXISTS idx_tag_links_attachment ON tag_links(attachment_id);
        CREATE INDEX IF NOT EXISTS idx_articles_status ON articles(status, published_at DESC);
        CREATE INDEX IF NOT EXISTS idx_articles_user ON articles(user_id);
        CREATE INDEX IF NOT EXISTS idx_shares_user ON article_shares(user_id);
        CREATE INDEX IF NOT EXISTS idx_articles_category ON articles(category_id);
        CREATE INDEX IF NOT EXISTS idx_attachments_article ON attachments(article_id);
        CREATE INDEX IF NOT EXISTS idx_comments_article ON comments(article_id);
    ");

    $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key_name, value) VALUES (?, ?)');
    $stmt->execute(['allow_register', '0']);

    $count = (int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    if ($count === 0) {
        $now = date('Y-m-d H:i:s');
        $ins = $pdo->prepare('INSERT INTO categories (name, sort_order, created_at) VALUES (?, ?, ?)');
        foreach (['家庭日记', '孩子成长', '旅行出游', '生活点滴', '家庭相册'] as $i => $name) {
            $ins->execute([$name, $i + 1, $now]);
        }
    }
}

/** 自动修正旧版 tag_links 表结构：移除 attachment_id 外键，允许 attachment_id=0 的文章级标签 */
function ensure_tag_links_schema(PDO $pdo): void
{
    $sql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = 'tag_links'")->fetchColumn();
    if ($sql === '' || stripos($sql, 'FOREIGN KEY (attachment_id)') === false) {
        return;
    }
    $pdo->exec('PRAGMA foreign_keys = OFF');
    try {
        $pdo->exec('
            CREATE TABLE tag_links_new (
                tag_id INTEGER NOT NULL,
                article_id INTEGER NOT NULL,
                attachment_id INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (tag_id, article_id, attachment_id),
                FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE,
                FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
            );
            INSERT INTO tag_links_new (tag_id, article_id, attachment_id)
                SELECT tag_id, article_id, attachment_id FROM tag_links;
            DROP TABLE tag_links;
            ALTER TABLE tag_links_new RENAME TO tag_links;
        ');
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
}
