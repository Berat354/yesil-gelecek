<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';
require_admin();

$productCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$messageCount = (int) $pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn();
$recentProducts = $pdo->query('SELECT id, name, created_at FROM products ORDER BY created_at DESC LIMIT 5')->fetchAll();
$recentMessages = $pdo->query('SELECT id, name, subject, created_at FROM messages ORDER BY created_at DESC LIMIT 5')->fetchAll();

$pageTitle = 'Genel bakış';
$activePage = 'dashboard';
require __DIR__ . DIRECTORY_SEPARATOR . '_header.php';
?>
<div class="admin-page-heading">
    <div><span class="eyebrow">YEŞİL GELECEK</span><h1>Genel bakış</h1><p>Yönetim panelinize hoş geldiniz, <?= e((string) $_SESSION['admin_username']) ?>.</p></div>
    <a class="btn btn-dark-green" href="../index.php">Ana siteyi görüntüle ↗</a>
</div>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4"><article class="metric-card"><span class="metric-icon" aria-hidden="true">✳</span><span class="metric-label">TOPLAM ÜRÜN</span><strong><?= $productCount ?></strong><a href="products.php">Ürünleri yönet →</a></article></div>
    <div class="col-sm-6 col-xl-4"><article class="metric-card"><span class="metric-icon" aria-hidden="true">✉</span><span class="metric-label">GELEN MESAJ</span><strong><?= $messageCount ?></strong><a href="messages.php">Mesajları görüntüle →</a></article></div>
    <div class="col-sm-12 col-xl-4"><article class="welcome-card"><span class="eyebrow eyebrow-light">DOĞAYLA BİRLİKTE</span><h2>İyi olanı<br>birlikte büyütüyoruz.</h2><a href="../index.php#hakkimizda">Web sitesini ziyaret et ↗</a></article></div>
</div>
<div class="row g-3">
    <div class="col-lg-6"><section class="admin-panel"><div class="panel-heading"><h2>Son eklenen ürünler</h2><a href="products.php">Tümünü gör →</a></div>
        <?php if ($recentProducts === []): ?><p class="empty-admin">Henüz ürün eklenmemiş.</p><?php else: ?>
            <div class="table-responsive"><table class="table admin-table"><thead><tr><th>Ürün</th><th>Eklenme tarihi</th><th></th></tr></thead><tbody>
            <?php foreach ($recentProducts as $product): ?><tr><td class="fw-semibold"><?= e($product['name']) ?></td><td><?= e(date('d.m.Y', strtotime($product['created_at']))) ?></td><td><a class="table-action" href="product_form.php?id=<?= (int) $product['id'] ?>">Düzenle</a></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section></div>
    <div class="col-lg-6"><section class="admin-panel"><div class="panel-heading"><h2>Son mesajlar</h2><a href="messages.php">Tümünü gör →</a></div>
        <?php if ($recentMessages === []): ?><p class="empty-admin">Henüz mesaj gelmemiş.</p><?php else: ?>
            <div class="table-responsive"><table class="table admin-table"><thead><tr><th>Gönderen</th><th>Konu</th><th>Tarih</th></tr></thead><tbody>
            <?php foreach ($recentMessages as $message): ?><tr><td class="fw-semibold"><?= e($message['name']) ?></td><td><?= e($message['subject']) ?></td><td><?= e(date('d.m.Y', strtotime($message['created_at']))) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
    </section></div>
</div>
<?php require __DIR__ . DIRECTORY_SEPARATOR . '_footer.php'; ?>
