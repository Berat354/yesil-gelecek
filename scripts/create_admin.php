<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';

$lockName = 'yesil_gelecek_initial_admin_setup';
$lockStatement = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
$lockStatement->execute(['lock_name' => $lockName]);
if ((int) $lockStatement->fetchColumn() !== 1) {
    fwrite(STDERR, "Yönetici kurulumu için kilit alınamadı. Lütfen daha sonra tekrar deneyin.\n");
    exit(1);
}

$setupError = '';
$password = '';
$username = '';

try {
    $adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
    if ($adminCount > 0) {
        $setupError = "İlk yönetici zaten oluşturulmuş. Bu kurulum yalnızca boş bir admins tablosunda çalışır.\n";
    } else {
        $username = $argv[1] ?? '';
        if ($username === '') {
            fwrite(STDOUT, 'Yönetici kullanıcı adı: ');
            $username = trim((string) fgets(STDIN));
        }

        if (!preg_match('/\A[a-zA-Z0-9_.-]{3,80}\z/', $username)) {
            $setupError = "Kullanıcı adı 3-80 karakter olmalı; harf, rakam, nokta, tire ve alt çizgi kullanın.\n";
        } else {
            $password = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $statement = $pdo->prepare('INSERT INTO admins (username, password_hash) VALUES (:username, :password_hash)');
            $statement->execute(['username' => $username, 'password_hash' => $passwordHash]);
        }
    }
} finally {
    $releaseStatement = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
    $releaseStatement->execute(['lock_name' => $lockName]);
    if ((int) $releaseStatement->fetchColumn() !== 1) {
        throw new RuntimeException('Yönetici kurulum kilidi serbest bırakılamadı.');
    }
}

if ($setupError !== '') {
    fwrite(STDERR, $setupError);
    exit(1);
}

fwrite(STDOUT, "\nYönetici hesabı oluşturuldu.\nKullanıcı adı: {$username}\nİlk giriş parolası (yalnızca şimdi gösterilir): {$password}\nBu parolayı güvenli bir yere kaydedin.\n");
