<?php
declare(strict_types=1);

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('messages.php');
}

verify_csrf();
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null) {
    http_response_code(400);
    exit('Geçersiz mesaj numarası.');
}

$statement = $pdo->prepare('DELETE FROM messages WHERE id = :id');
$statement->execute(['id' => $id]);
set_flash($statement->rowCount() > 0 ? 'success' : 'error', $statement->rowCount() > 0 ? 'Mesaj silindi.' : 'Silinecek mesaj bulunamadı.');
redirect('messages.php');
