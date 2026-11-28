<?php
declare(strict_types=1);

/** Refresh the session identity from the database on each protected request. */
function refresh_authenticated_user(PDO $pdo): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $sessionUser = $_SESSION['user'] ?? null;
    $userId = is_array($sessionUser) ? (int) ($sessionUser['id'] ?? 0) : 0;
    if ($userId < 1) {
        return null;
    }

    $lookup = $pdo->prepare(
        'SELECT p.id_pengguna, p.nama_pengguna, p.aktif, r.nama_role
         FROM pengguna AS p
         INNER JOIN role AS r ON r.id_role = p.id_role
         WHERE p.id_pengguna = :id
         LIMIT 1'
    );
    $lookup->execute(['id' => $userId]);
    $account = $lookup->fetch();

    if (!$account || (int) $account['aktif'] !== 1) {
        $_SESSION = [];
        session_regenerate_id(true);
        return null;
    }

    $_SESSION['user'] = [
        'id' => (int) $account['id_pengguna'],
        'name' => $account['nama_pengguna'],
        'role' => $account['nama_role'],
    ];

    return $_SESSION['user'];
}
