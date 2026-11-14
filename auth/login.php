<?php
declare(strict_types=1);

session_start();
$error = '';
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

/** Simpan identitas akun ke sesi dan arahkan pengguna ke halaman sesuai perannya. */
function completeLogin(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $user['id_pengguna'],
        'name' => $user['nama_pengguna'],
        'role' => $user['nama_role'],
    ];

    $destination = $user['nama_role'] === 'admin' ? '../admin/index.php' : '../index.php';
    header('Location: ' . $destination);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = 'Sesi formulir sudah kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } else {
        $identity = trim((string) ($_POST['identity'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        try {
            $pdo = require __DIR__ . '/../config/database.php';

            $query = $pdo->prepare(
                "SELECT p.id_pengguna, p.nama_pengguna, p.password_hash, p.id_role,
                        p.aktif, r.nama_role
                 FROM pengguna AS p
                 INNER JOIN role AS r ON r.id_role = p.id_role
                 WHERE (
                     (r.nama_role = 'siswa'
                      AND (p.nisn = :student_nisn OR p.email = :student_email))
                     OR (
                         r.nama_role IN ('admin', 'pembina', 'pengguna')
                         AND (
                             p.nisn = :account_nisn
                             OR p.email = :account_email
                             OR p.nama_pengguna = :username
                         )
                     )
                 )
                 LIMIT 1"
            );
            $query->execute([
                'student_nisn' => $identity,
                'student_email' => $identity,
                'account_nisn' => $identity,
                'account_email' => $identity,
                'username' => $identity,
            ]);
            $user = $query->fetch();

            if ($user && (int) $user['aktif'] === 1) {
                $storedPassword = (string) $user['password_hash'];
                $passwordIsValid = $storedPassword !== ''
                    && password_verify($password, $storedPassword);

                if (
                    !$passwordIsValid
                    && $storedPassword !== ''
                    && password_get_info($storedPassword)['algo'] === null
                ) {
                    $passwordIsValid = hash_equals($storedPassword, $password);
                    if ($passwordIsValid) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $update = $pdo->prepare(
                            'UPDATE pengguna SET password_hash = :password_hash
                             WHERE id_pengguna = :id_pengguna'
                        );
                        $update->execute([
                            'password_hash' => $newHash,
                            'id_pengguna' => $user['id_pengguna'],
                        ]);
                    }
                }

                if ($passwordIsValid) {
                    completeLogin($user);
                }
            }

            $legacyQuery = $pdo->prepare(
                'SELECT a.id_admin, a.nama_admin, a.username, a.password, a.id_role,
                        r.nama_role
                 FROM admin AS a
                 INNER JOIN role AS r ON r.id_role = a.id_role
                 WHERE a.username = :identity
                 LIMIT 1'
            );
            $legacyQuery->execute(['identity' => $identity]);
            $legacyAdmin = $legacyQuery->fetch();

            if (
                $legacyAdmin
                && $legacyAdmin['nama_role'] === 'admin'
                && hash_equals(strtolower((string) $legacyAdmin['password']), md5($password))
            ) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $legacyUsername = (string) $legacyAdmin['username'];
                $legacyEmail = filter_var($legacyUsername, FILTER_VALIDATE_EMAIL)
                    ? $legacyUsername
                    : null;
                $legacyNisn = $legacyEmail !== null
                    ? 'ADM' . strtoupper(bin2hex(random_bytes(8)))
                    : $legacyUsername;

                if (strlen($legacyNisn) > 20) {
                    throw new RuntimeException(
                        'Username admin lama terlalu panjang untuk dipindahkan ke akun baru.'
                    );
                }

                $existingQuery = $pdo->prepare(
                    'SELECT id_pengguna FROM pengguna
                     WHERE nisn = :nisn OR email = :email
                     LIMIT 1'
                );
                $existingQuery->execute([
                    'nisn' => $legacyUsername,
                    'email' => $legacyEmail,
                ]);
                $existingUser = $existingQuery->fetch();

                if ($existingUser) {
                    $saveUser = $pdo->prepare(
                        'UPDATE pengguna
                         SET nama_pengguna = :nama, nisn = :nisn, email = COALESCE(:email, email),
                             password_hash = :password_hash,
                             id_role = :id_role, aktif = 1
                         WHERE id_pengguna = :id_pengguna'
                    );
                    $saveUser->execute([
                        'nama' => $legacyAdmin['nama_admin'],
                        'nisn' => $legacyNisn,
                        'email' => $legacyEmail,
                        'password_hash' => $newHash,
                        'id_role' => $legacyAdmin['id_role'],
                        'id_pengguna' => $existingUser['id_pengguna'],
                    ]);
                    $userId = (int) $existingUser['id_pengguna'];
                } else {
                    $saveUser = $pdo->prepare(
                        'INSERT INTO pengguna
                            (nama_pengguna, nisn, email, password_hash, id_role, aktif)
                         VALUES (:nama, :nisn, :email, :password_hash, :id_role, 1)'
                    );
                    $saveUser->execute([
                        'nama' => $legacyAdmin['nama_admin'],
                        'nisn' => $legacyNisn,
                        'email' => $legacyEmail,
                        'password_hash' => $newHash,
                        'id_role' => $legacyAdmin['id_role'],
                    ]);
                    $userId = (int) $pdo->lastInsertId();
                }

                completeLogin([
                    'id_pengguna' => $userId,
                    'nama_pengguna' => $legacyAdmin['nama_admin'],
                    'nama_role' => 'admin',
                ]);
            }

            $error = 'NISN, Gmail, atau username tidak cocok dengan kata sandi.';
        } catch (Throwable $exception) {
            error_log('Login Ruang Ekskul: ' . $exception->getMessage());
            $error = 'Login gagal karena konfigurasi database atau struktur tabel. Periksa log PHP.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk — Ruang Ekskul</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../asset/style.css">
  <link rel="icon" type="image/svg+xml" href="../asset/ekskul-mark.svg">
  <link rel="stylesheet" href="../asset/auth.css?v=4">
</head>
<body class="auth-page">
  <main class="auth-card auth-card--single">
    <section class="auth-form-panel">
      <button
        class="theme-toggle auth-theme-toggle"
        type="button"
        data-theme-icon
        aria-label="Beralih ke tema gelap"
        title="Beralih ke tema gelap"
        aria-pressed="false">
        <i class="bi bi-moon-stars-fill" aria-hidden="true"></i>
      </button>
      <div class="auth-brand">
        <img src="../asset/ekskul-mark.svg" alt="" aria-hidden="true">
        <span>Ruang Ekskul</span>
      </div>

      <h1>Masuk</h1>
      <p class="auth-intro">Masuk untuk melanjutkan ke akun sekolah Anda.</p>

      <?php if ($error !== ''): ?>
        <div class="auth-error" role="alert">
          <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <form class="auth-form" method="post" autocomplete="on">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

        <label>NISN atau Gmail
          <input
            name="identity"
            placeholder="Masukkan NISN atau Gmail"
            required
            autofocus
            autocomplete="username">
        </label>
        <p class="auth-intro">Admin dan pembina juga dapat masuk menggunakan username.</p>

        <label for="login-password">Kata sandi
          <span class="input-group auth-password-control">
            <input
              id="login-password"
              class="form-control"
              type="password"
              name="password"
              placeholder="Masukkan kata sandi"
              required
              autocomplete="current-password">
            <button
              id="toggle-login-password"
              class="auth-password-toggle"
              type="button"
              data-password-toggle
              aria-label="Tampilkan kata sandi"
              aria-controls="login-password"
              aria-pressed="false">
              <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
          </span>
        </label>

        <button class="auth-submit" type="submit">Masuk</button>
      </form>

      <p class="auth-switch">Akun siswa sudah disiapkan admin? <a href="register.php">Atur kata sandi</a></p>
    </section>
  </main>
  <script src="../asset/theme.js?v=4"></script>
</body>
</html>
