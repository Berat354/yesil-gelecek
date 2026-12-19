<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Çıkış yapmak için POST isteği gönderilmelidir.');
}

verify_csrf();
unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['csrf_token']);
session_regenerate_id(true);
set_flash('success', 'Hesabınızdan güvenli şekilde çıkış yaptınız.');
redirect('index.php');
