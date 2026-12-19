<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';

$username = $argv[1] ?? '';
if (!preg_match('/\A[a-zA-Z0-9_.-]{3,80}\z/', $username)) {
    fwrite(STDERR, "Kullanım: php scripts/reset_admin_password.php <yönetici-kullanıcı-adı>\n");
    exit(1);
}

$password = '';
$reset = false;
$error = '';

$pdo->beginTransaction();
try {
    $select = $pdo->prepare('SELECT id FROM admins WHERE username = :username LIMIT 1 FOR UPDATE');
    $select->execute(['username' => $username]);
    $adminId = $select->fetchColumn();

    if ($adminId === false) {
        $error = "Bu kullanıcı adıyla eşleşen bir yönetici bulunamadı.\n";
    } else {
        fwrite(STDOUT, "Yönetici '{$username}' parolasını sıfırlamak için SIFIRLA yazın: ");
        $confirmation = trim((string) fgets(STDIN));

        if ($confirmation !== 'SIFIRLA') {
            $error = "İşlem onaylanmadı; parola değiştirilmedi.\n";
        } else {
            $password = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $update = $pdo->prepare('UPDATE admins SET password_hash = :password_hash WHERE id = :id');
            $update->execute([
                'password_hash' => $passwordHash,
                'id' => (int) $adminId,
            ]);

            if ($update->rowCount() === 1) {
                $pdo->commit();
                $reset = true;
            } else {
                $error = "Parola güncellenemedi; mevcut hesap değiştirilmedi.\n";
            }
        }
    }
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

if (!$reset) {
    fwrite(STDERR, $error);
    exit(1);
}

fwrite(STDOUT, "\nParola sıfırlandı.\nYeni parola (yalnızca şimdi gösterilir): {$password}\nBu parolayı güvenli bir yere kaydedin.\n");
