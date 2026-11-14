<?php
declare(strict_types=1);

session_start();

// Siapkan status formulir dan token CSRF untuk melindungi proses pendaftaran.
$error = '';
$success = false;
$nisn = '';
$email = '';
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Ambil identitas akun yang disiapkan admin dan kata sandi pilihan siswa.
    $nisn = trim((string) ($_POST['nisn'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');

    // Pastikan permintaan berasal dari formulir yang dibuat dalam sesi ini.
    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = 'Sesi formulir sudah kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } elseif ($nisn === '' || $email === '' || $password === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (!ctype_digit($nisn)) {
        $error = 'NISN hanya boleh berisi angka.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan alamat Gmail yang valid.';
    } elseif (strlen($password) < 8) {
        $error = 'Kata sandi harus terdiri dari minimal 8 karakter.';
    } else {
        try {
            $pdo = require __DIR__ . '/../config/database.php';

            // Ambil dan kunci akun siswa yang sudah dibuat admin.
            $pdo->beginTransaction();
            $accountQuery = $pdo->prepare(
                "SELECT p.id_pengguna, p.password_hash
                 FROM pengguna AS p
                 INNER JOIN role AS r ON r.id_role = p.id_role
                 WHERE p.nisn = :nisn
                   AND p.email = :email
                   AND r.nama_role = 'siswa'
                   AND p.aktif = 1
                 LIMIT 1 FOR UPDATE"
            );
            $accountQuery->execute([
                'nisn' => $nisn,
                'email' => $email,
            ]);
            $account = $accountQuery->fetch();

            if (!$account) {
                $pdo->rollBack();
                $error = 'Akun siswa tidak ditemukan. Pastikan NISN dan Gmail sesuai data dari admin.';
            } elseif ($account['password_hash'] !== null && $account['password_hash'] !== '') {
                $pdo->rollBack();
                $error = 'Kata sandi akun ini sudah dibuat. Silakan masuk.';
            } else {
                // Simpan kata sandi pertama untuk akun siswa yang belum diaktifkan.
                $savePassword = $pdo->prepare(
                    'UPDATE pengguna SET password_hash = :password_hash
                     WHERE id_pengguna = :id_pengguna
                       AND (password_hash IS NULL OR password_hash = "")'
                );
                $savePassword->execute([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'id_pengguna' => $account['id_pengguna'],
                ]);

                if ($savePassword->rowCount() !== 1) {
                    throw new RuntimeException('Kata sandi akun gagal disimpan.');
                }

                $pdo->commit();
                $success = true;
            }
        } catch (PDOException $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Register Ruang Ekskul: ' . $exception->getMessage());
            $error = 'Aktivasi akun gagal karena masalah database. Periksa log PHP.';
        } catch (Throwable $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Register Ruang Ekskul: ' . $exception->getMessage());
            $error = 'Aktivasi akun gagal. Periksa log PHP.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Atur Kata Sandi — Ruang Ekskul</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../asset/style.css">
  <link rel="icon" type="image/svg+xml" href="../asset/ekskul-mark.svg">
  <link rel="stylesheet" href="../asset/auth.css?v=4">
</head>
<body class="auth-page">
  <main class="auth-card auth-card--single">
    <section class="auth-form-panel">
      <button class="theme-toggle auth-theme-toggle" type="button" aria-label="Ganti tema">
        Tema gelap
      </button>

      <div class="auth-brand">
        <img src="../asset/ekskul-mark.svg" alt="" aria-hidden="true">
        <span>Ruang Ekskul</span>
      </div>

      <h1>Atur kata sandi</h1>
      <p class="auth-intro">Gunakan NISN dan Gmail yang didaftarkan admin untuk membuat kata sandi akun siswa.</p>

      <!-- Tampilkan hasil aktivasi akun kepada siswa. -->
      <?php if ($error !== ''): ?>
        <div class="auth-error" role="alert">
          <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php elseif ($success): ?>
        <div class="auth-success" role="status">
          Kata sandi berhasil dibuat. Silakan masuk menggunakan NISN atau Gmail.
        </div>
      <?php endif; ?>

      <?php if (!$success): ?>
        <!-- Formulir ini mengaktifkan akun siswa yang sudah dibuat admin. -->
        <form class="auth-form" method="post" autocomplete="on">
          <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

          <label for="register-nisn">NISN siswa
            <input
              id="register-nisn"
              type="text"
              name="nisn"
              placeholder="Masukkan NISN yang terdaftar"
              value="<?= htmlspecialchars($nisn, ENT_QUOTES, 'UTF-8') ?>"
              autocomplete="username"
              maxlength="30"
              required>
          </label>

          <label for="register-email">Gmail
            <input
              id="register-email"
              type="email"
              name="email"
              placeholder="nama@gmail.com"
              value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
              autocomplete="email"
              maxlength="255"
              required>
          </label>

          <label for="register-password">Kata sandi
            <span class="input-group auth-password-control">
              <input
                id="register-password"
                class="form-control"
                type="password"
                name="password"
                placeholder="Minimal 8 karakter"
                autocomplete="new-password"
                minlength="8"
                required>
              <button
                id="toggle-register-password"
                class="auth-password-toggle"
                type="button"
                data-password-toggle
                aria-label="Tampilkan kata sandi"
                aria-controls="register-password"
                aria-pressed="false">
                <i class="bi bi-eye" aria-hidden="true"></i>
              </button>
            </span>
          </label>

          <button class="auth-submit" type="submit">Simpan kata sandi</button>
        </form>
      <?php endif; ?>

      <p class="auth-switch">
        Sudah punya akun? <a href="login.php">Masuk</a>
      </p>
    </section>
  </main>

  <script src="../asset/theme.js?v=3"></script>
</body>
</html>
