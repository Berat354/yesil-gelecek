<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';
require_admin();

$products = $pdo->query('SELECT id, name, image, featured, created_at FROM products ORDER BY created_at DESC')->fetchAll();
$pageTitle = 'Ürünler';
$activePage = 'products';
require __DIR__ . DIRECTORY_SEPARATOR . '_header.php';
?>
<div class="admin-page-heading">
    <div><span class="eyebrow">İÇERİK YÖNETİMİ</span><h1>Ürünler</h1><p>Ürünlerinizi ekleyin, güncelleyin ve ana sayfada öne çıkarın.</p></div>
    <a class="btn btn-dark-green" href="product_form.php">+ Yeni ürün</a>
</div>
<section class="admin-panel">
    <?php if ($products === []): ?><p class="empty-admin">Henüz ürün eklenmemiş. Yeni ürün ekleyerek başlayın.</p><?php else: ?>
        <div class="table-responsive"><table class="table admin-table align-middle">
            <thead><tr><th>Ürün</th><th>Ana sayfada</th><th>Eklenme tarihi</th><th class="text-end">İşlem</th></tr></thead>
            <tbody><?php foreach ($products as $product): ?>
                <tr>
                    <td><div class="d-flex align-items-center gap-3"><img class="product-thumb" src="<?= e(product_image_url($product['image'], '../')) ?>" alt=""><span class="fw-semibold"><?= e($product['name']) ?></span></div></td>
                    <td><span class="status-pill <?= (int) $product['featured'] === 1 ? 'status-active' : 'status-hidden' ?>"><?= (int) $product['featured'] === 1 ? 'Gösteriliyor' : 'Gizli' ?></span></td>
                    <td><?= e(date('d.m.Y', strtotime($product['created_at']))) ?></td>
                    <td><div class="d-flex justify-content-end gap-2"><a class="btn btn-sm btn-outline-secondary" href="product_form.php?id=<?= (int) $product['id'] ?>">Düzenle</a><form method="post" action="product_delete.php" onsubmit="return confirm('Bu ürünü silmek istediğinizden emin misiniz?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int) $product['id'] ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Sil</button></form></div></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . DIRECTORY_SEPARATOR . '_footer.php'; ?>
