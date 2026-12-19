<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';
require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$product = ['name' => '', 'description' => '', 'image' => null, 'featured' => 1];
if ($id !== null && $id !== false) {
    $statement = $pdo->prepare('SELECT id, name, description, image, featured FROM products WHERE id = :id');
    $statement->execute(['id' => $id]);
    $loadedProduct = $statement->fetch();
    if (!$loadedProduct) {
        http_response_code(404);
        exit('Ürün bulunamadı.');
    }
    $product = $loadedProduct;
} elseif (isset($_GET['id'])) {
    http_response_code(400);
    exit('Geçersiz ürün numarası.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
    $description = trim(is_string($_POST['description'] ?? null) ? $_POST['description'] : '');
    $featured = isset($_POST['featured']) ? 1 : 0;
    $isEditing = isset($_POST['id']) && ctype_digit((string) $_POST['id']);
    $formId = $isEditing ? (int) $_POST['id'] : null;

    if (($isEditing && $id !== $formId) || ($id === null && $isEditing)) {
        http_response_code(400);
        exit('Ürün bilgisi doğrulanamadı.');
    }
    if ($name === '' || mb_strlen($name) > 120 || $description === '' || mb_strlen($description) > 5000) {
        set_flash('error', 'Ürün adı (en fazla 120), açıklama (en fazla 5.000 karakter) zorunludur.');
        redirect($id !== null ? 'product_form.php?id=' . $id : 'product_form.php');
    }

    $newImage = null;
    try {
        if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $newImage = upload_product_image($_FILES['image']);
        }
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        redirect($id !== null ? 'product_form.php?id=' . $id : 'product_form.php');
    }

    try {
        if ($id !== null) {
            $statement = $pdo->prepare(
                'UPDATE products SET name = :name, description = :description, image = COALESCE(:image, image), featured = :featured WHERE id = :id'
            );
            $statement->execute([
                'name' => $name,
                'description' => $description,
                'image' => $newImage,
                'featured' => $featured,
                'id' => $id,
            ]);
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO products (name, description, image, featured, created_by) VALUES (:name, :description, :image, :featured, :created_by)'
            );
            $statement->execute([
                'name' => $name,
                'description' => $description,
                'image' => $newImage,
                'featured' => $featured,
                'created_by' => (int) $_SESSION['admin_id'],
            ]);
        }
    } catch (Throwable $exception) {
        if ($newImage !== null) {
            try {
                delete_product_image($newImage);
            } catch (RuntimeException $cleanupException) {
                error_log('Product image cleanup failed: ' . $cleanupException->getMessage());
            }
        }
        throw $exception;
    }

    if ($newImage !== null && $id !== null && $product['image'] !== $newImage) {
        try {
            delete_product_image($product['image']);
        } catch (RuntimeException $exception) {
            error_log('Old product image cleanup failed: ' . $exception->getMessage());
            set_flash('error', 'Ürün kaydedildi, ancak eski görsel dosyası temizlenemedi.');
            redirect('products.php');
        }
    }
    set_flash('success', $id !== null ? 'Ürün güncellendi.' : 'Yeni ürün eklendi.');
    redirect('products.php');
}

$pageTitle = $id !== null ? 'Ürünü düzenle' : 'Yeni ürün';
$activePage = 'products';
require __DIR__ . DIRECTORY_SEPARATOR . '_header.php';
?>
<div class="admin-page-heading">
    <div><span class="eyebrow">İÇERİK YÖNETİMİ</span><h1><?= $id !== null ? 'Ürünü düzenle' : 'Yeni ürün ekle' ?></h1><p>Ürün bilgilerini ve ana sayfa görünümünü düzenleyin.</p></div>
    <a class="btn btn-outline-secondary" href="products.php">← Ürünlere dön</a>
</div>
<section class="admin-panel form-panel">
    <form method="post" action="<?= e($id !== null ? 'product_form.php?id=' . $id : 'product_form.php') ?>" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <?php if ($id !== null): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
        <div class="mb-4"><label class="form-label" for="product-name">Ürün adı</label><input class="form-control" id="product-name" name="name" type="text" maxlength="120" value="<?= e($product['name']) ?>" required></div>
        <div class="mb-4"><label class="form-label" for="product-description">Açıklama</label><textarea class="form-control" id="product-description" name="description" rows="5" maxlength="5000" required><?= e($product['description']) ?></textarea></div>
        <div class="mb-4"><label class="form-label" for="product-image">Ürün görseli</label><input class="form-control" id="product-image" name="image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG veya WEBP; en fazla 3 MB. Görsel seçmezseniz mevcut görsel korunur.</div>
            <?php if ($product['image'] !== null && $product['image'] !== ''): ?><img class="form-image-preview mt-3" src="<?= e(product_image_url($product['image'], '../')) ?>" alt="<?= e($product['name']) ?>"><?php endif; ?>
        </div>
        <div class="form-check mb-4"><input class="form-check-input" id="featured" name="featured" type="checkbox" value="1" <?= (int) $product['featured'] === 1 ? 'checked' : '' ?>><label class="form-check-label" for="featured">Ana sayfada öne çıkar</label></div>
        <button class="btn btn-dark-green" type="submit"><?= $id !== null ? 'Değişiklikleri kaydet' : 'Ürünü ekle' ?></button>
    </form>
</section>
<?php require __DIR__ . DIRECTORY_SEPARATOR . '_footer.php'; ?>
