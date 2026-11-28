<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$sessionUser = $_SESSION['user'] ?? null;
if (!$sessionUser) {
    header('Location: auth/login.php');
    exit;
}

require_once __DIR__ . '/../config/auth.php';
try {
    $pdo = require __DIR__ . '/../config/database.php';
    $user = refresh_authenticated_user($pdo);
} catch (Throwable $exception) {
    error_log('Ruang Ekskul verifikasi sesi: ' . $exception->getMessage());
    http_response_code(503);
    exit('Akses ditangguhkan karena status akun tidak dapat diverifikasi. Periksa database lalu coba lagi.');
}
if (!$user) {
    header('Location: ../auth/login.php');
    exit;
}
if (($user['role'] ?? '') === 'admin') {
    header('Location: admin/index.php');
    exit;
}
if (!in_array(($user['role'] ?? ''), ['siswa', 'pembina', 'pengguna'], true)) {
    unset($_SESSION['user']);
    header('Location: ../auth/login.php');
    exit;
}
if (in_array(($user['role'] ?? ''), ['siswa', 'pengguna'], true) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    http_response_code(403);
    exit('Akun ini hanya memiliki akses baca.');
}

$assetPrefix = 'asset/';
$portalError = '';
$profile = null;
$activities = [];
$availableExtras = [];
$jurusanOptions = [];
$profileMessage = '';
$profileError = '';
$attendanceSummary = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0];
$attendanceHistory = [];
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
try {
    $catalog = $pdo->query(
        'SELECT x.id_extra, x.nama_extra, x.deskripsi,
                COALESCE(p.nama_pembina, "Belum ditentukan") AS nama_pembina,
                COALESCE(GROUP_CONCAT(DISTINCT CONCAT(j.hari, " ", TIME_FORMAT(j.jam_mulai, "%H:%i"),
                    IF(j.tempat IS NULL OR j.tempat = "", "", CONCAT(" · ", j.tempat)))
                    ORDER BY FIELD(j.hari, "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu", "Minggu")
                    SEPARATOR "; "), "Belum ada jadwal") AS jadwal
         FROM ekstrakurikuler x
         LEFT JOIN pembina p ON p.id_pembina = x.id_pembina
         LEFT JOIN jadwal j ON j.id_extra = x.id_extra
         GROUP BY x.id_extra, x.nama_extra, x.deskripsi, p.nama_pembina
         ORDER BY x.nama_extra'
    );
    $availableExtras = $catalog->fetchAll();
    try {
        $jurusanColumns = $pdo->query('SHOW COLUMNS FROM jurusan')->fetchAll(PDO::FETCH_COLUMN, 0);
        foreach (['nama_jurusan', 'jurusan', 'nama'] as $candidate) {
            if (in_array($candidate, $jurusanColumns, true)) {
                $jurusanOptions = $pdo->query('SELECT `' . $candidate . '` FROM jurusan ORDER BY `' . $candidate . '`')->fetchAll(PDO::FETCH_COLUMN);
                break;
            }
        }
    } catch (Throwable $exception) {
        error_log('Ruang Ekskul jurusan portal: ' . $exception->getMessage());
    }
    if (($user['role'] ?? '') === 'siswa') {
        $lookup = $pdo->prepare('SELECT id_siswa, id_pengguna, nama_siswa, nis, kelas, jurusan, jenis_kelamin, no_tlp FROM siswa WHERE id_pengguna = :id LIMIT 1');
        $lookup->execute(['id' => $user['id']]);
        $profile = $lookup->fetch();
        if ($profile) {
            $lookup = $pdo->prepare(
                'SELECT x.nama_extra, ae.status, j.hari, j.jam_mulai, j.tempat
                 FROM anggota_ekskul ae
                 INNER JOIN ekstrakurikuler x ON x.id_extra = ae.id_extra
                 LEFT JOIN jadwal j ON j.id_extra = x.id_extra
                 WHERE ae.id_siswa = :id AND ae.status = "aktif"
                 ORDER BY x.nama_extra'
            );
            $lookup->execute(['id' => $profile['id_siswa']]);
            $activities = $lookup->fetchAll();
            $attendanceCounts = $pdo->prepare('SELECT a.keterangan, COUNT(*) AS jumlah FROM absensi a WHERE a.id_siswa = :id GROUP BY a.keterangan');
            $attendanceCounts->execute(['id' => $profile['id_siswa']]);
            foreach ($attendanceCounts->fetchAll() as $attendanceCount) {
                if (array_key_exists($attendanceCount['keterangan'], $attendanceSummary)) $attendanceSummary[$attendanceCount['keterangan']] = (int) $attendanceCount['jumlah'];
            }
            $history = $pdo->prepare('SELECT s.tanggal_sesi, x.nama_extra, s.topik, a.keterangan FROM absensi a INNER JOIN sesi_absensi s ON s.id_sesi_absensi = a.id_sesi_absensi INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE a.id_siswa = :id ORDER BY s.tanggal_sesi DESC LIMIT 12');
            $history->execute(['id' => $profile['id_siswa']]);
            $attendanceHistory = $history->fetchAll();
        }
    } elseif (($user['role'] ?? '') === 'pembina') {
        $lookup = $pdo->prepare('SELECT id_pembina, id_pengguna, nama_pembina, nip, no_tlp FROM pembina WHERE id_pengguna = :id LIMIT 1');
        $lookup->execute(['id' => $user['id']]);
        $profile = $lookup->fetch();
        if ($profile && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['profile_action'] ?? '') === 'save') {
            if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
                $profileError = 'Sesi formulir berakhir. Muat ulang halaman dan coba lagi.';
            } else {
                $name = trim((string) ($_POST['nama'] ?? ''));
                $nip = trim((string) ($_POST['nip'] ?? ''));
                $phone = trim((string) ($_POST['no_tlp'] ?? ''));
                if ($name === '') {
                    $profileError = 'Nama pembina wajib diisi.';
                } else {
                    $save = $pdo->prepare('UPDATE pembina SET nama_pembina = :nama, nip = :nip, no_tlp = :telepon WHERE id_pembina = :id AND id_pengguna = :pengguna');
                    $save->execute(['nama' => $name, 'nip' => $nip !== '' ? $nip : null, 'telepon' => $phone !== '' ? $phone : null, 'id' => $profile['id_pembina'], 'pengguna' => $user['id']]);
                    $syncAccount = $pdo->prepare('UPDATE pengguna SET nama_pengguna = :nama WHERE id_pengguna = :id');
                    $syncAccount->execute(['nama' => $name, 'id' => $user['id']]);
                    $profileMessage = 'Biodata berhasil diperbarui.';
                    $_SESSION['user']['name'] = $name;
                    $user['name'] = $name;
                    $lookup->execute(['id' => $user['id']]);
                    $profile = $lookup->fetch();
                }
            }
        }
        if ($profile) {
            $lookup = $pdo->prepare(
                'SELECT x.nama_extra, j.hari, j.jam_mulai, j.tempat
                 FROM ekstrakurikuler x LEFT JOIN jadwal j ON j.id_extra = x.id_extra
                 WHERE x.id_pembina = :id ORDER BY x.nama_extra, j.hari'
            );
            $lookup->execute(['id' => $profile['id_pembina']]);
            $activities = $lookup->fetchAll();
        }
    }
} catch (Throwable $exception) {
    error_log('Ruang Ekskul portal: ' . $exception->getMessage());
    $portalError = 'Data akun belum tersedia atau database belum dapat dihubungi.';
}
/** Escape nilai dinamis sebelum dirender pada portal pengguna. */
function portal_e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}
$roleLabel = match ($user['role'] ?? '') {
    'siswa' => 'Siswa',
    'pembina' => 'Pembina',
    default => 'Pengguna',
};
$roleDescription = match ($user['role'] ?? '') {
    'siswa' => 'Mode baca saja. Lihat profil, kegiatan yang diikuti, jadwal, dan catatan kehadiran. Perubahan data siswa dilakukan oleh admin.',
    'pembina' => 'Ruang kerja pembina. Kelola pertemuan dan absensi hanya untuk ekstrakurikuler yang Anda bina; data sekolah dan akun dikelola admin.',
    default => 'Mode baca saja. Anda dapat melihat katalog ekstrakurikuler dan jadwal tanpa mengubah data.',
};
$roleSubheading = match ($user['role'] ?? '') {
    'siswa' => 'Ringkasan profil, kegiatan yang diikuti, dan kehadiran Anda.',
    'pembina' => 'Kegiatan binaan, jadwal, pertemuan, dan absensi.',
    default => 'Katalog ekstrakurikuler dan jadwal kegiatan sekolah.',
};
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Beranda <?= portal_e($roleLabel) ?> — Ruang Ekskul</title>
  <link rel="icon" type="image/svg+xml" href="<?= portal_e($assetPrefix) ?>ekskul-mark.svg">
  <script src="<?= portal_e($assetPrefix) ?>theme.js"></script>
  <link rel="stylesheet" href="<?= portal_e($assetPrefix) ?>style.css">
  <link rel="stylesheet" href="<?= portal_e($assetPrefix) ?>admin.css">
</head>
<body>
  <main class="content user-portal">
    <nav class="portal-navbar" aria-label="Navigasi portal">
      <a class="portal-brand" href="index.php">
        <span class="portal-brand-mark" aria-hidden="true"><img src="<?= portal_e($assetPrefix) ?>ekskul-mark.svg" alt=""></span>
        <span>Ruang Ekskul</span>
      </a>
      <details class="profile-menu">
        <summary class="profile-menu-trigger" aria-label="Buka pengaturan profil">
          <span class="profile-avatar" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg>
          </span>
          <span class="profile-menu-name"><?= portal_e($user['name'] ?? $roleLabel) ?></span>
          <span class="profile-menu-chevron" aria-hidden="true"></span>
        </summary>
        <div class="profile-menu-panel">
          <div class="profile-menu-user">
            <strong><?= portal_e($user['name'] ?? $roleLabel) ?></strong>
            <small><?= portal_e($roleLabel) ?></small>
          </div>
          <?php if ($roleLabel === 'Pembina'): ?><a class="profile-menu-link" href="admin/index.php">Kelola pertemuan &amp; absensi</a><?php endif; ?>
          <button class="theme-toggle profile-menu-theme" type="button" aria-label="Ganti tema">Tema gelap</button>
          <a class="profile-menu-link profile-menu-logout" href="auth/logout.php">Keluar</a>
        </div>
      </details>
    </nav>
    <header class="heading">
      <div><div class="eyebrow">Ruang Ekskul / Portal <?= portal_e($roleLabel) ?></div>
        <h1>Selamat datang, <?= portal_e($user['name'] ?? $roleLabel) ?></h1>
        <p><?= portal_e($roleSubheading) ?></p>
      </div>
    </header>
    <section class="role-access-card role-access-card--<?= portal_e($user['role'] ?? 'pengguna') ?>">
      <div><strong>Akses <?= portal_e($roleLabel) ?></strong><p><?= portal_e($roleDescription) ?></p></div>
      <?php if (($user['role'] ?? '') === 'pembina'): ?><a class="btn" href="admin/index.php">Buka ruang kerja →</a><?php endif; ?>
    </section>
    <?php if ($portalError !== ''): ?><div class="notice error"><?= portal_e($portalError) ?></div><?php endif; ?>
    <?php if ($profile): ?>
      <section class="panel">
        <div class="panel-head"><div><h2>Profil <?= portal_e($roleLabel) ?></h2><p>Data yang tersimpan pada database.</p></div></div>
        <p><strong><?= portal_e($profile['nama_siswa'] ?? $profile['nama_pembina'] ?? '') ?></strong></p>
        <?php if (isset($profile['nis'])): ?><p>NIS: <?= portal_e($profile['nis']) ?> · Kelas: <?= portal_e($profile['kelas']) ?></p><?php endif; ?>
        <?php if (isset($profile['nip'])): ?><p>NIP: <?= portal_e($profile['nip'] ?: '-') ?></p><?php endif; ?>
      </section>
      <?php if (($user['role'] ?? '') === 'pembina' && $profileMessage !== ''): ?><div class="notice success"><?= portal_e($profileMessage) ?></div><?php endif; ?>
      <?php if (($user['role'] ?? '') === 'pembina' && $profileError !== ''): ?><div class="notice error"><?= portal_e($profileError) ?></div><?php endif; ?>
      <?php if (($user['role'] ?? '') === 'siswa'): ?>
        <section class="panel">
          <div class="panel-head"><div><h2>Ringkasan kehadiran</h2><p>Rekap seluruh catatan absensi yang sudah dimasukkan pembina.</p></div></div>
          <div class="cards attendance-cards">
            <?php foreach (['hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa'] as $attendanceKey => $attendanceLabel): ?><article class="card"><div class="card-top"><span><?= portal_e($attendanceLabel) ?></span></div><strong><?= portal_e($attendanceSummary[$attendanceKey]) ?></strong><div class="trend">catatan</div></article><?php endforeach; ?>
          </div>
          <div class="table-scroll"><table><thead><tr><th>Tanggal</th><th>Ekstrakurikuler</th><th>Topik</th><th>Status</th></tr></thead><tbody>
            <?php if (!$attendanceHistory): ?><tr><td colspan="4">Belum ada catatan kehadiran.</td></tr><?php endif; ?>
            <?php foreach ($attendanceHistory as $attendanceItem): ?><tr><td><?= portal_e($attendanceItem['tanggal_sesi']) ?></td><td><?= portal_e($attendanceItem['nama_extra']) ?></td><td><?= portal_e($attendanceItem['topik'] ?: '-') ?></td><td><?= portal_e(ucfirst($attendanceItem['keterangan'])) ?></td></tr><?php endforeach; ?>
          </tbody></table></div>
        </section>
      <?php endif; ?>
      <?php if (($user['role'] ?? '') === 'pembina'): ?><section class="panel">
        <div class="panel-head"><div><h2>Edit Biodata</h2><p>Perubahan hanya berlaku pada profil akun Anda.</p></div></div>
        <form class="native-form" method="post">
          <input type="hidden" name="csrf_token" value="<?= portal_e($csrfToken) ?>">
          <input type="hidden" name="profile_action" value="save">
          <div class="form-grid">
            <label>Nama lengkap<input name="nama" required value="<?= portal_e($profile['nama_siswa'] ?? $profile['nama_pembina'] ?? '') ?>"></label>
            <?php if ($roleLabel === 'Siswa'): ?>
              <label>Kelas<input name="kelas" required value="<?= portal_e($profile['kelas'] ?? '') ?>"></label>
              <label>Jurusan<select name="jurusan"><option value="">Pilih jurusan</option>
                <?php if (!empty($profile['jurusan']) && !in_array((string) $profile['jurusan'], array_map('strval', $jurusanOptions), true)): ?><option value="<?= portal_e($profile['jurusan']) ?>" selected><?= portal_e($profile['jurusan']) ?> (data saat ini)</option><?php endif; ?>
                <?php foreach ($jurusanOptions as $majorOption): ?><option value="<?= portal_e($majorOption) ?>" <?= (string) $majorOption === (string) ($profile['jurusan'] ?? '') ? 'selected' : '' ?>><?= portal_e($majorOption) ?></option><?php endforeach; ?>
              </select></label>
              <label>Jenis kelamin<select name="jenis_kelamin" required><option value="L" <?= ($profile['jenis_kelamin'] ?? '') === 'L' ? 'selected' : '' ?>>Laki-laki</option><option value="P" <?= ($profile['jenis_kelamin'] ?? '') === 'P' ? 'selected' : '' ?>>Perempuan</option></select></label>
            <?php else: ?>
              <label>NIP<input name="nip" value="<?= portal_e($profile['nip'] ?? '') ?>"></label>
            <?php endif; ?>
            <label>Nomor telepon<input name="no_tlp" value="<?= portal_e($profile['no_tlp'] ?? '') ?>"></label>
          </div>
          <div class="form-actions"><button class="btn" type="submit">Simpan biodata</button></div>
        </form>
      </section><?php endif; ?>
    <?php elseif (($user['role'] ?? '') !== 'pengguna' && $portalError === ''): ?>
      <div class="notice">Akun berhasil masuk, tetapi profil <?= portal_e(strtolower($roleLabel)) ?> belum dihubungkan ke tabel profil.</div>
    <?php endif; ?>
    <?php if (($user['role'] ?? '') !== 'pengguna'): ?>
    <section class="panel">
      <div class="panel-head"><div><h2>Ekstrakurikuler yang dibina</h2><p>Daftar kegiatan dan jadwal yang terkait dengan akun Anda.</p></div></div>
      <div class="table-scroll"><table><thead><tr><th>Ekstrakurikuler</th><th>Hari</th><th>Waktu</th><th>Tempat</th></tr></thead><tbody>
        <?php if (!$activities): ?><tr><td colspan="4">Belum ada kegiatan yang terhubung dengan akun ini.</td></tr><?php endif; ?>
        <?php foreach ($activities as $activity): ?><tr><td><?= portal_e($activity['nama_extra']) ?></td><td><?= portal_e($activity['hari'] ?? '-') ?></td><td><?= portal_e($activity['jam_mulai'] ?? '-') ?></td><td><?= portal_e($activity['tempat'] ?? '-') ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
    <section class="panel">
      <div class="panel-head"><div><h2>Daftar Ekstrakurikuler Sekolah</h2><p>Semua kegiatan yang tersimpan di database.</p></div></div>
      <div class="table-scroll"><table><thead><tr><th>Ekstrakurikuler</th><th>Deskripsi</th><th>Pembina</th><th>Jadwal</th></tr></thead><tbody>
        <?php if (!$availableExtras): ?><tr><td colspan="4">Belum ada data ekstrakurikuler.</td></tr><?php endif; ?>
        <?php foreach ($availableExtras as $extra): ?><tr>
          <td><?= portal_e($extra['nama_extra']) ?></td>
          <td><?= portal_e($extra['deskripsi'] ?: '-') ?></td>
          <td><?= portal_e($extra['nama_pembina']) ?></td>
          <td><?= portal_e($extra['jadwal']) ?></td>
        </tr><?php endforeach; ?>
      </tbody></table></div>
    </section>
  </main>
  <script>
  document.querySelectorAll('table').forEach((table) => {
    const wrap = table.closest('.table-scroll'); if (!wrap) return;
    const tools = document.createElement('div'); tools.className = 'table-tools';
    const search = document.createElement('input'); search.type = 'search'; search.className = 'table-search'; search.placeholder = 'Cari dalam tabel…'; search.setAttribute('aria-label', 'Cari data dalam tabel'); tools.append(search);
    const rows = [...table.querySelectorAll('tbody tr')], filters = [];
    table.querySelectorAll('thead th').forEach((heading, column) => { const values = [...new Set(rows.map((row) => row.cells[column]?.textContent.trim()).filter(Boolean))].sort((a,b) => a.localeCompare(b, 'id')); if (values.length < 2 || values.length > 16) return; const select = document.createElement('select'); select.className = 'table-filter'; select.setAttribute('aria-label', `Filter ${heading.textContent.trim()}`); const any = document.createElement('option'); any.value = ''; any.textContent = `Semua ${heading.textContent.trim()}`; select.append(any); values.forEach((value) => { const option = document.createElement('option'); option.value = value; option.textContent = value; select.append(option); }); tools.append(select); filters.push([column, select]); select.addEventListener('change', applyFilters); });
    wrap.before(tools);
    function applyFilters() { const term = search.value.trim().toLocaleLowerCase('id'); rows.forEach((row) => { row.hidden = (term !== '' && !row.textContent.toLocaleLowerCase('id').includes(term)) || filters.some(([column, select]) => select.value && row.cells[column]?.textContent.trim() !== select.value); }); }
    search.addEventListener('input', applyFilters);
  });
  </script>
</body>
</html>
