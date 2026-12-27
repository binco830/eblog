<?php
/**
 * 管理栏目：新增、重命名、排序、删除栏目
 */
declare(strict_types=1);
require_once __DIR__ . '/inc/auth.php';
require_login('gllm.php');

$msg = '';
$err = '';
$canManage = is_admin();
if ((($_GET['action'] ?? '') === 'delete') || $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin('gllm.php');
}
if (($_GET['action'] ?? '') === 'delete') {
    $cid = (int)($_GET['id'] ?? 0);
    db()->prepare('DELETE FROM categories WHERE id = ?')->execute([$cid]);
    $msg = '栏目已删除（该栏目下的文章保留，变为未分类）。';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $pdo = db();
    if ($action === 'add') {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') {
            $err = '栏目名称不能为空';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ?');
            $stmt->execute([$name]);
            if ($stmt->fetch()) {
                $err = '栏目“' . $name . '”已存在';
            } else {
                $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories')->fetchColumn();
                $pdo->prepare('INSERT INTO categories (name, sort_order, created_at) VALUES (?, ?, ?)')
                    ->execute([$name, $sort, now()]);
                $msg = '栏目已添加。';
            }
        }
    } elseif ($action === 'save') {
        $rows = $_POST['cats'] ?? [];
        foreach ($rows as $cid => $item) {
            $cid = (int)$cid;
            $name = trim((string)($item['name'] ?? ''));
            $sort = (int)($item['sort_order'] ?? 0);
            if ($name === '') continue;
            $stmt = $pdo->prepare('SELECT id FROM categories WHERE name = ? AND id <> ?');
            $stmt->execute([$name, $cid]);
            if ($stmt->fetch()) { $err = '栏目“' . $name . '”重名，未保存'; continue; }
            $pdo->prepare('UPDATE categories SET name = ?, sort_order = ? WHERE id = ?')->execute([$name, $sort, $cid]);
        }
        if ($err === '') $msg = '栏目已更新。';
    }
}
$pageTitle = '管理栏目';
$navActive = 'manage';
$layout = 'admin';
$cats = get_categories();
$counts = [];
foreach (db()->query('SELECT category_id, COUNT(*) AS cnt FROM articles GROUP BY category_id') as $r) {
    $counts[(int)$r['category_id']] = (int)$r['cnt'];
}
?>
<?php require __DIR__ . '/inc/header.php'; ?>
<div class="panel">
    <h2 class="panel-title">管理栏目</h2>
    <?php if (!$canManage): ?><div class="alert alert-info">栏目为全站共享，仅管理员可新增、修改或删除；此处供查看。</div><?php endif; ?>
    <?php if ($msg): ?><div class="alert alert-success"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endif; ?>
    <?php if ($canManage): ?><form method="post" action="gllm.php"><input type="hidden" name="action" value="save"><?php endif; ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th style="width:80px">ID</th><th>栏目名称</th><th style="width:120px">排序</th><th style="width:100px">文章数</th><?php if ($canManage): ?><th style="width:100px">操作</th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($cats as $c): ?>
                    <tr>
                        <td><?= (int)$c['id'] ?></td>
                        <td><?php if ($canManage): ?><input class="form-control" name="cats[<?= (int)$c['id'] ?>][name]" value="<?= h($c['name']) ?>" required><?php else: ?><?= h($c['name']) ?><?php endif; ?></td>
                        <td><?php if ($canManage): ?><input class="form-control" type="number" name="cats[<?= (int)$c['id'] ?>][sort_order]" value="<?= (int)$c['sort_order'] ?>"><?php else: ?><?= (int)$c['sort_order'] ?><?php endif; ?></td>
                        <td><?= $counts[(int)$c['id']] ?? 0 ?></td>
                        <?php if ($canManage): ?>
                        <td>
                            <a href="gllm.php?action=delete&id=<?= (int)$c['id'] ?>" class="btn btn-danger btn-sm"
                               onclick="return confirm('确定删除栏目“<?= h($c['name']) ?>”吗？文章不会删除，仅变为未分类。')">删除</a>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canManage): ?>
        <div class="btn-row" style="margin-top:14px"><button type="submit" class="btn btn-primary">保存修改</button></div>
    </form>
    <div class="section-title">新增栏目</div>
    <form method="post" action="gllm.php" class="search-bar">
        <input type="hidden" name="action" value="add">
        <input class="form-control" name="name" placeholder="输入新栏目名称" required maxlength="40">
        <button type="submit" class="btn btn-primary">添加栏目</button>
    </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/inc/footer.php'; ?>
