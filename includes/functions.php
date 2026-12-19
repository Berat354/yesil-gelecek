<?php
declare(strict_types=1);

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $location): void
{
    header('Location: ' . $location, true, 303);
    exit;
}

function is_admin(): bool
{
    return isset($_SESSION['admin_id'], $_SESSION['admin_username']);
}

function is_user(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['user_name'])
        && is_int($_SESSION['user_id'])
        && is_string($_SESSION['user_name']);
}

function current_user_id(): ?int
{
    return is_user() ? $_SESSION['user_id'] : null;
}

function require_user(): void
{
    if (!is_user()) {
        set_flash('error', 'Kişisel sulama takibi için giriş yapın.');
        redirect('login.php');
    }
}

function require_admin(): void
{
    if (!is_admin()) {
        set_flash('error', 'Bu sayfayı görüntülemek için yönetici girişi yapın.');
        redirect('login.php');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrf_token(), $submittedToken)) {
        http_response_code(400);
        exit('İstek doğrulanamadı. Lütfen sayfayı yenileyip tekrar deneyin.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function is_valid_iso_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();

    return $date !== false
        && $date->format('Y-m-d') === $value
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}

function upload_product_image(array $file): string
{
    $maxBytes = 3 * 1024 * 1024;
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (
        !isset($file['error'], $file['size'], $file['tmp_name']) ||
        !is_int($file['error']) ||
        !is_int($file['size']) ||
        !is_string($file['tmp_name'])
    ) {
        throw new RuntimeException('Geçerli bir görsel dosyası seçin.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Görsel yüklenemedi. Lütfen tekrar deneyin.');
    }
    if ($file['size'] < 1 || $file['size'] > $maxBytes) {
        throw new RuntimeException('Görsel en fazla 3 MB boyutunda olmalıdır.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Yüklenen dosya doğrulanamadı.');
    }

    $imageInfo = getimagesize($file['tmp_name']);
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if ($imageInfo === false || !isset($allowedTypes[$mimeType])) {
        throw new RuntimeException('Yalnızca JPG, PNG veya WEBP görseller yükleyebilirsiniz.');
    }

    $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Görsel yükleme klasörü oluşturulamadı.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
    if (!move_uploaded_file($file['tmp_name'], $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
        throw new RuntimeException('Görsel sunucuya kaydedilemedi.');
    }

    return $fileName;
}

function delete_product_image(?string $image): void
{
    if ($image === null || !preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $image)) {
        return;
    }

    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $image;
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('Ürün görseli silinemedi.');
    }
}

function product_image_url(?string $image, string $localPrefix = ''): string
{
    if ($image === null || $image === '') {
        return 'https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1000&q=85';
    }
    if (preg_match('~\Ahttps://images\.unsplash\.com/[a-zA-Z0-9?=&._%-]+\z~', $image)) {
        return $image;
    }
    if (preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $image)) {
        return $localPrefix . 'uploads/' . rawurlencode($image);
    }

    return 'https://images.unsplash.com/photo-1500382017468-9049fed747ef?auto=format&fit=crop&w=1000&q=85';
}
