<?php
declare(strict_types=1);

session_start();
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, max-age=0');

$error = '';
$success = false;
$activationCompleted = false;
$notice = '';
$nisn = '';
$email = '';
$issuedActivation = null;
$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenMode = preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = 'Sesi formulir sudah kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } elseif (($_POST['action'] ?? '') === 'request_activation') {
        $nisn = trim((string) ($_POST['nisn'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));

        if ($nisn === '' || $email === '') {
            $error = 'NISN dan email wajib diisi.';
        } elseif (!ctype_digit($nisn)) {
            $error = 'NISN hanya boleh berisi angka.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Masukkan alamat email yang valid.';
        } else {
            try {
                $pdo = require __DIR__ . '/../config/database.php';
                $pdo->beginTransaction();
                $accountQuery = $pdo->prepare(
                    "SELECT p.id_pengguna, p.email, p.password_hash,
                            (a.requested_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)) AS cooldown_active
                     FROM pengguna AS p
                     INNER JOIN role AS r ON r.id_role = p.id_role
                     LEFT JOIN aktivasi_akun AS a ON a.id_pengguna = p.id_pengguna
                     WHERE p.nisn = :nisn AND p.email = :email
                       AND r.nama_role = 'siswa' AND p.aktif = 1
                     LIMIT 1 FOR UPDATE"
                );
                $accountQuery->execute(['nisn' => $nisn, 'email' => $email]);
                $account = $accountQuery->fetch();

                if (!$account || ($account['password_hash'] !== null && $account['password_hash'] !== '')) {
                    $pdo->commit();
                    $success = true;
                } elseif ((int) ($account['cooldown_active'] ?? 0) === 1) {
                    $pdo->commit();
                    $success = true;
                } else {
                    $token = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $token);
                    $saveToken = $pdo->prepare(
                        'INSERT INTO aktivasi_akun (id_pengguna, token_hash, expires_at, requested_at)
                         VALUES (:id, :hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE), NOW())
                         ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash),
                           expires_at = VALUES(expires_at), requested_at = VALUES(requested_at)'
                    );
                    $saveToken->execute(['id' => $account['id_pengguna'], 'hash' => $tokenHash]);
                    $userId = (int) $account['id_pengguna'];
                    $destinationEmail = (string) $account['email'];
                    $issuedActivation = ['id' => $userId, 'hash' => $tokenHash];
                    $pdo->commit();

                    require_once __DIR__ . '/../config/mail.php';
                    $activationUrl = student_activation_url($token);
                    if (!send_student_activation_email($destinationEmail, $activationUrl)) {
                        $discardToken = $pdo->prepare(
                            'DELETE FROM aktivasi_akun WHERE id_pengguna = :id AND token_hash = :hash'
                        );
                        $discardToken->execute(['id' => $userId, 'hash' => $tokenHash]);
                        $issuedActivation = null;
                        $error = 'Email aktivasi belum dapat dikirim. Hubungi admin untuk bantuan.';
                    } else {
                        $issuedActivation = null;
                        $success = true;
                    }
                }
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (isset($pdo) && is_array($issuedActivation)) {
                    try {
                        $discardToken = $pdo->prepare(
                            'DELETE FROM aktivasi_akun WHERE id_pengguna = :id AND token_hash = :hash'
                        );
                        $discardToken->execute($issuedActivation);
                    } catch (Throwable $cleanupException) {
                        error_log('Ruang Ekskul hapus token aktivasi gagal: ' . $cleanupException->getMessage());
                    }
                }
                error_log('Ruang Ekskul aktivasi email: ' . $exception->getMessage());
                $error = 'Permintaan aktivasi belum dapat diproses. Hubungi admin untuk bantuan.';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'complete_activation') {
        $token = trim((string) ($_POST['token'] ?? ''));
        $tokenMode = preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
        $password = (string) ($_POST['password'] ?? '');

        if (!$tokenMode) {
            $error = 'Tautan aktivasi tidak valid atau sudah kedaluwarsa.';
        } elseif (strlen($password) < 8) {
            $error = 'Kata sandi harus terdiri dari minimal 8 karakter.';
        } else {
            try {
                $pdo = require __DIR__ . '/../config/database.php';
                $pdo->beginTransaction();
                $accountQuery = $pdo->prepare(
                    "SELECT p.id_pengguna
                     FROM aktivasi_akun AS a
                     INNER JOIN pengguna AS p ON p.id_pengguna = a.id_pengguna
                     INNER JOIN role AS r ON r.id_role = p.id_role
                     WHERE a.token_hash = :hash AND a.expires_at > NOW()
                       AND p.aktif = 1 AND r.nama_role = 'siswa'
                       AND (p.password_hash IS NULL OR p.password_hash = '')
                     LIMIT 1 FOR UPDATE"
                );
                $accountQuery->execute(['hash' => hash('sha256', $token)]);
                $account = $accountQuery->fetch();

                if (!$account) {
                    $pdo->rollBack();
                    $error = 'Tautan aktivasi tidak valid atau sudah kedaluwarsa. Minta tautan baru.';
                } else {
                    $savePassword = $pdo->prepare(
                        "UPDATE pengguna SET password_hash = :password
                         WHERE id_pengguna = :id AND (password_hash IS NULL OR password_hash = '')"
                    );
                    $savePassword->execute([
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'id' => $account['id_pengguna'],
                    ]);
                    if ($savePassword->rowCount() !== 1) {
                        throw new RuntimeException('Kata sandi akun gagal disimpan.');
                    }
                    $deleteToken = $pdo->prepare('DELETE FROM aktivasi_akun WHERE id_pengguna = :id');
                    $deleteToken->execute(['id' => $account['id_pengguna']]);
                    $pdo->commit();
                    $success = true;
                    $activationCompleted = true;
                    $tokenMode = false;
                }
            } catch (Throwable $exception) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Ruang Ekskul aktivasi akun: ' . $exception->getMessage());
                $error = 'Aktivasi akun belum dapat diselesaikan. Hubungi admin untuk bantuan.';
            }
        }
    }
}

if ($tokenMode && !$success && $error === '') {
    try {
        $pdo = require __DIR__ . '/../config/database.php';
        $verifyToken = $pdo->prepare(
            "SELECT 1
             FROM aktivasi_akun AS a
             INNER JOIN pengguna AS p ON p.id_pengguna = a.id_pengguna
             INNER JOIN role AS r ON r.id_role = p.id_role
             WHERE a.token_hash = :hash AND a.expires_at > NOW()
               AND p.aktif = 1 AND r.nama_role = 'siswa'
               AND (p.password_hash IS NULL OR p.password_hash = '')
             LIMIT 1"
        );
        $verifyToken->execute(['hash' => hash('sha256', $token)]);
        if (!$verifyToken->fetchColumn()) {
            $tokenMode = false;
            $notice = 'Tautan aktivasi tidak valid atau sudah kedaluwarsa. Minta tautan baru.';
        }
    } catch (Throwable $exception) {
        error_log('Ruang Ekskul periksa token: ' . $exception->getMessage());
        $tokenMode = false;
        $notice = 'Layanan aktivasi belum dapat dihubungi. Coba lagi nanti.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Aktivasi Akun — Ruang Ekskul</title>
  <link rel="stylesheet" href="../asset/style.css">
  <link rel="icon" type="image/svg+xml" href="../asset/ekskul-mark.svg">
  <link rel="stylesheet" href="../asset/auth.css?v=4">
</head>
<body class="auth-page">
  <main class="auth-card auth-card--single">
    <section class="auth-form-panel">
      <div class="auth-brand">
        <img src="../asset/ekskul-mark.svg" alt="" aria-hidden="true">
        <span>Ruang Ekskul</span>
      </div>

      <h1><?= $tokenMode ? 'Buat kata sandi' : 'Aktivasi akun' ?></h1>
      <p class="auth-intro"><?= $tokenMode ? 'Tautan aktivasi sudah diverifikasi. Buat kata sandi untuk akun siswa Anda.' : 'Masukkan NISN dan email yang terdaftar. Kami akan mengirim tautan aktivasi ke email tersebut.' ?></p>

      <?php if ($error !== ''): ?>
        <div class="auth-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php elseif ($success): ?>
        <div class="auth-success" role="status"><?= $activationCompleted ? 'Kata sandi berhasil dibuat. Silakan masuk menggunakan NISN atau email.' : 'Jika akun aktif dan data cocok, instruksi aktivasi akan dikirim ke email terdaftar. Periksa kotak masuk dan folder spam.' ?></div>
      <?php elseif ($notice !== ''): ?>
        <div class="auth-error" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <?php if (!$success): ?>
        <form class="auth-form" method="post" autocomplete="on">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <?php if ($tokenMode): ?>
            <input type="hidden" name="action" value="complete_activation">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <label for="register-password">Kata sandi
              <span class="input-group auth-password-control">
                <input id="register-password" type="password" name="password" placeholder="Minimal 8 karakter" autocomplete="new-password" minlength="8" required>
                <button id="toggle-register-password" class="auth-password-toggle" type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-controls="register-password" aria-pressed="false"><span aria-hidden="true">◉</span></button>
              </span>
            </label>
            <button class="auth-submit" type="submit">Simpan kata sandi</button>
          <?php else: ?>
            <input type="hidden" name="action" value="request_activation">
            <label for="register-nisn">NISN siswa
              <input id="register-nisn" type="text" name="nisn" placeholder="Masukkan NISN yang terdaftar" value="<?= htmlspecialchars($nisn, ENT_QUOTES, 'UTF-8') ?>" autocomplete="username" maxlength="20" required>
            </label>
            <label for="register-email">Email terdaftar
              <input id="register-email" type="email" name="email" placeholder="nama@contoh.com" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" autocomplete="email" maxlength="255" required>
            </label>
            <button class="auth-submit" type="submit">Kirim tautan aktivasi</button>
          <?php endif; ?>
        </form>
      <?php endif; ?>

      <p class="auth-switch">Sudah punya akun? <a href="login.php">Masuk</a></p>
    </section>
  </main>
  <script src="../asset/theme.js?v=3"></script>
</body>
</html>
