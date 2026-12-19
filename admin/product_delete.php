<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('products.php');
}

verify_csrf();
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null) {
    http_response_code(400);
    exit('Geçersiz ürün numarası.');
}

$statement = $pdo->prepare('SELECT image FROM products WHERE id = :id');
$statement->execute(['id' => $id]);
$product = $statement->fetch();
if (!$product) {
    set_flash('error', 'Silinecek ürün bulunamadı.');
    redirect('products.php');
}

$statement = $pdo->prepare('DELETE FROM products WHERE id = :id');
$statement->execute(['id' => $id]);
try {
    delete_product_image($product['image']);
} catch (RuntimeException $exception) {
    set_flash('error', 'Ürün silindi; ancak görsel dosyası temizlenemedi: ' . $exception->getMessage());
    redirect('products.php');
}

set_flash('success', 'Ürün silindi.');
redirect('products.php');
