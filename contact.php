<?php
declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php#iletisim');
}

verify_csrf();
if (!is_user()) {
    set_flash('error', 'Mesaj göndermek ve yanıtı panelde takip etmek için önce hesabınıza giriş yapın veya kayıt olun.');
    redirect('index.php#iletisim');
}

$userId = current_user_id();
$accountStatement = $pdo->prepare('SELECT full_name, email FROM users WHERE id = :id');
$accountStatement->execute(['id' => $userId]);
$account = $accountStatement->fetch();
if (!$account) {
    set_flash('error', 'Hesap bilgileri bulunamadı. Yeniden giriş yapıp tekrar deneyin.');
    redirect('index.php#iletisim');
}

$name = $account['full_name'];
$email = $account['email'];
$subject = trim(is_string($_POST['subject'] ?? null) ? $_POST['subject'] : '');
$message = trim(is_string($_POST['message'] ?? null) ? $_POST['message'] : '');

if (
    $name === '' || mb_strlen($name) > 120 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 254 ||
    $subject === '' || mb_strlen($subject) > 180 ||
    $message === '' || mb_strlen($message) > 6000
) {
    set_flash('error', 'Lütfen tüm alanları doğru biçimde doldurun. Mesajınız 6.000 karakterden kısa olmalıdır.');
    redirect('index.php#iletisim');
}

$statement = $pdo->prepare(
    'INSERT INTO messages (user_id, name, email, subject, message)
     VALUES (:user_id, :name, :email, :subject, :message)'
);
$statement->execute([
    'user_id' => $userId,
    'name' => $name,
    'email' => $email,
    'subject' => $subject,
    'message' => $message,
]);

set_flash('success', 'Mesajınız bize ulaştı. Yönetici yanıtını ana sayfadaki “Mesajlarım” bölümünden takip edebilirsiniz.');
redirect('index.php?section=messages#my-messages');
