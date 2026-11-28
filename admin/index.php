<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$assetPrefix = '../asset/';
$editId = (int) ($_GET['id'] ?? 0);
$editRow = null;
$rows = [];
$optionSets = [];
$counts = [];
$recentSessions = [];
$recapRows = [];
$roleStats = [];
$roleRows = [];
$roleOptions = [];
$attendanceSession = null;
$attendanceRows = [];
$selectedSessionId = (int) ($_GET['session_id'] ?? 0);

if ($pdo && $page === 'role' && !$isPembina) {
    $roleStats = $pdo->query(
        "SELECT r.id_role, r.nama_role, COUNT(p.id_pengguna) AS jumlah_akun
         FROM role r LEFT JOIN pengguna p ON p.id_role = r.id_role
         WHERE r.nama_role IN ('admin', 'pembina', 'pengguna', 'siswa')
         GROUP BY r.id_role, r.nama_role
         ORDER BY FIELD(r.nama_role, 'admin', 'pembina', 'pengguna', 'siswa')"
    )->fetchAll();
    $roleOptions = $pdo->query("SELECT id_role, nama_role FROM role WHERE nama_role IN ('admin', 'pembina', 'pengguna') ORDER BY FIELD(nama_role, 'admin', 'pembina', 'pengguna')")->fetchAll();
    $roleRows = $pdo->query(
        "SELECT p.id_pengguna, p.nama_pengguna, p.nisn, p.email, p.id_role, r.nama_role,
                s.nis AS nis_siswa
         FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role
         LEFT JOIN siswa s ON s.id_pengguna = p.id_pengguna
         WHERE r.nama_role IN ('admin', 'pembina', 'pengguna', 'siswa')
         ORDER BY r.id_role, p.nama_pengguna"
    )->fetchAll();
}
if ($pdo && isset($modules[$page])) {
    $module = $modules[$page];
    if (($_GET['action'] ?? '') === 'edit' && $editId > 0 && empty($module['insert_only'])) {
        $editSql = "SELECT * FROM {$module['table']} WHERE {$module['pk']} = :id";
        if (isset($module['scope_sql'])) {
            $editSql .= ' AND ' . $module['scope_sql'];
        }
        $find = $pdo->prepare($editSql);
        $find->execute(['id' => $editId]);
        $editRow = $find->fetch() ?: null;
    }
    foreach ($module['fields'] as $field) {
        if (isset($field['options_sql'])) {
            $optionSets[$field['name']] = $pdo->query($field['options_sql'])->fetchAll();
        }
    }
    $rows = $pdo->query($module['list_sql'])->fetchAll();
    if ($page === 'absensi') {
        $sessionSql = 'SELECT s.id_sesi_absensi, s.tanggal_sesi, s.topik, x.nama_extra, j.hari
                       FROM sesi_absensi s INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal
                       INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra';
        if ($isPembina) $sessionSql .= ' WHERE x.id_pembina = ' . (int) $ownedPembinaId;
        $sessionSql .= ' ORDER BY s.tanggal_sesi DESC, s.id_sesi_absensi DESC';
        $sessionOptions = $pdo->query($sessionSql)->fetchAll();
        if ($selectedSessionId < 1 && $sessionOptions) $selectedSessionId = (int) $sessionOptions[0]['id_sesi_absensi'];
        foreach ($sessionOptions as $sessionOption) {
            if ((int) $sessionOption['id_sesi_absensi'] === $selectedSessionId) $attendanceSession = $sessionOption;
        }
        if ($attendanceSession) {
            $attendanceSql = 'SELECT m.id_siswa, m.nis, m.nama_siswa, a.keterangan
                              FROM anggota_ekskul ae INNER JOIN siswa m ON m.id_siswa = ae.id_siswa
                              INNER JOIN sesi_absensi s ON s.id_sesi_absensi = :session
                              INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal
                              INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra
                              LEFT JOIN absensi a ON a.id_sesi_absensi = s.id_sesi_absensi AND a.id_siswa = m.id_siswa
                              WHERE ae.id_extra = x.id_extra AND ae.status = "aktif"';
            if ($isPembina) $attendanceSql .= ' AND x.id_pembina = ' . (int) $ownedPembinaId;
            $attendanceSql .= ' ORDER BY m.nama_siswa';
            $attendanceQuery = $pdo->prepare($attendanceSql);
            $attendanceQuery->execute(['session' => $selectedSessionId]);
            $attendanceRows = $attendanceQuery->fetchAll();
        }
    }
} elseif ($pdo && $page === 'rekap') {
    $recapSql = 'SELECT x.nama_extra, m.nis, m.nama_siswa,
                        SUM(a.keterangan = "hadir") AS hadir,
                        SUM(a.keterangan = "izin") AS izin,
                        SUM(a.keterangan = "sakit") AS sakit,
                        SUM(a.keterangan = "alpa") AS alpa,
                        COUNT(a.id_absensi) AS total_pertemuan
                 FROM anggota_ekskul ae
                 INNER JOIN siswa m ON m.id_siswa = ae.id_siswa
                 INNER JOIN ekstrakurikuler x ON x.id_extra = ae.id_extra
                 LEFT JOIN jadwal j ON j.id_extra = x.id_extra
                 LEFT JOIN sesi_absensi s ON s.id_jadwal = j.id_jadwal
                 LEFT JOIN absensi a ON a.id_sesi_absensi = s.id_sesi_absensi AND a.id_siswa = m.id_siswa
                 WHERE ae.status = "aktif"';
    if ($isPembina) {
        $recapSql .= ' AND x.id_pembina = ' . $ownedPembinaId;
    }
    $recapSql .= ' GROUP BY x.id_extra, x.nama_extra, m.id_siswa, m.nis, m.nama_siswa ORDER BY x.nama_extra, m.nama_siswa';
    $recapRows = $pdo->query($recapSql)->fetchAll();
} elseif ($pdo && $page === 'dashboard' && $isPembina && $ownedPembinaId) {
    $countQueries = [
        'Ekstrakurikuler' => ['SELECT COUNT(*) FROM ekstrakurikuler WHERE id_pembina = :id', $ownedPembinaId],
        'Sesi pertemuan' => ['SELECT COUNT(*) FROM sesi_absensi s INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE x.id_pembina = :id', $ownedPembinaId],
        'Data absensi' => ['SELECT COUNT(*) FROM absensi a INNER JOIN sesi_absensi s ON s.id_sesi_absensi = a.id_sesi_absensi INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE x.id_pembina = :id', $ownedPembinaId],
    ];
    foreach ($countQueries as $label => [$sql, $id]) {
        $countQuery = $pdo->prepare($sql);
        $countQuery->execute(['id' => $id]);
        $counts[$label] = (int) $countQuery->fetchColumn();
    }
    $recentQuery = $pdo->prepare(
        'SELECT s.tanggal_sesi, x.nama_extra, j.hari, s.topik,
                (SELECT COUNT(*) FROM absensi a WHERE a.id_sesi_absensi = s.id_sesi_absensi) AS jumlah_absensi
         FROM sesi_absensi s
         INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal
         INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra
         WHERE x.id_pembina = :id
         ORDER BY s.tanggal_sesi DESC LIMIT 6'
    );
    $recentQuery->execute(['id' => $ownedPembinaId]);
    $recentSessions = $recentQuery->fetchAll();
} elseif ($pdo && $page === 'dashboard' && $isPembina) {
    // Akun pembina tanpa profil terhubung tidak menampilkan data global.
} elseif ($pdo && $page === 'dashboard') {
    foreach ([
        'Siswa' => 'siswa',
        'Ekstrakurikuler' => 'ekstrakurikuler',
        'Pembina' => 'pembina',
        'Jadwal' => 'jadwal',
        'Anggota ekskul' => 'anggota_ekskul',
        'Akun' => 'pengguna',
        'Sesi absensi' => 'sesi_absensi',
        'Catatan absensi' => 'absensi',
    ] as $label => $table) {
        $counts[$label] = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }
    $counts['Akun siswa'] = (int) $pdo->query("SELECT COUNT(*) FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE r.nama_role = 'siswa'")->fetchColumn();
    $recentSessions = $pdo->query(
        'SELECT s.tanggal_sesi, x.nama_extra, j.hari, s.topik,
                (SELECT COUNT(*) FROM absensi a WHERE a.id_sesi_absensi = s.id_sesi_absensi) AS jumlah_absensi
         FROM sesi_absensi s
         INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal
         INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra
         ORDER BY s.tanggal_sesi DESC
         LIMIT 6'
    )->fetchAll();
}

$title = $page === 'dashboard' ? 'Dashboard' : ($page === 'rekap' ? 'Rekap Ekstrakurikuler' : ($page === 'role' ? 'Kelola Role' : ($modules[$page]['label'] ?? 'Dashboard')));
$editMode = is_array($editRow);
$pageUrl = rawurlencode($page) . '.php';
$sidebarOnlyPage = in_array($page, ['siswa', 'pembina', 'pengguna'], true)
    || ($isPembina && in_array($page, ['sesi', 'absensi', 'rekap'], true));
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — Ruang Ekskul</title>
  <link rel="icon" type="image/svg+xml" href="<?= e($assetPrefix) ?>ekskul-mark.svg">
  <script src="<?= e($assetPrefix) ?>theme.js"></script>
  <link rel="stylesheet" href="<?= e($assetPrefix) ?>style.css">
  <link rel="stylesheet" href="<?= e($assetPrefix) ?>admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="admin-sidebar">
    <div class="brand"><img src="<?= e($assetPrefix) ?>ekskul-mark.svg" alt="" aria-hidden="true"><div><strong>Ruang Ekskul</strong><small>PORTAL SEKOLAH</small></div></div>
    <div class="nav-label">MENU UTAMA</div>
    <nav class="nav">
      <a class="<?= $page === 'dashboard' ? 'active' : '' ?>" href="dashboard.php">Dashboard</a>
      <?php if ($isPembina): ?>
        <a class="<?= $page === 'sesi' ? 'active' : '' ?>" href="sesi.php">Pertemuan</a>
        <a class="<?= $page === 'absensi' ? 'active' : '' ?>" href="absensi.php">Kelola Absensi</a>
        <a class="<?= $page === 'rekap' ? 'active' : '' ?>" href="rekap.php">Rekap Ekskul</a>
      <?php else: ?>
        <a class="<?= $page === 'role' ? 'active' : '' ?>" href="role.php">Kelola Role</a>
        <a class="<?= $page === 'pengguna' ? 'active' : '' ?>" href="pengguna.php">Kelola Akun</a>
        <a class="<?= $page === 'anggota' ? 'active' : '' ?>" href="anggota.php">Anggota Ekskul</a>
        <a class="<?= $page === 'siswa' ? 'active' : '' ?>" href="siswa.php">Data Siswa</a>
        <a class="<?= $page === 'ekskul' ? 'active' : '' ?>" href="ekskul.php">Ekstrakurikuler</a>
        <a class="<?= $page === 'pembina' ? 'active' : '' ?>" href="pembina.php">Data Pembina</a>
        <a class="<?= $page === 'jadwal' ? 'active' : '' ?>" href="jadwal.php">Jadwal Kegiatan</a>
        <a class="<?= $page === 'sesi' ? 'active' : '' ?>" href="sesi.php">Pertemuan</a>
        <a class="<?= $page === 'absensi' ? 'active' : '' ?>" href="absensi.php">Data Absensi</a>
        <a class="<?= $page === 'rekap' ? 'active' : '' ?>" href="rekap.php">Rekap Ekskul</a>
      <?php endif; ?>
    </nav>
    <div class="side-bottom">
      <div class="nav-label">AKUN</div>
      <?php $roleDisplay = $isPembina ? 'Pembina' : 'Administrator'; $initials = strtoupper(substr((string)($user['name'] ?? 'A'), 0, 2)); ?>
      <details class="profile-menu sidebar-profile-menu">
        <summary class="profile-menu-trigger">
          <span class="profile-avatar sidebar-profile-avatar" aria-hidden="true"><?= e($initials) ?></span>
          <span class="profile-menu-name"><?= e($user['name'] ?? $roleDisplay) ?></span>
          <span class="profile-menu-chevron" aria-hidden="true"></span>
        </summary>
        <div class="profile-menu-panel">
          <div class="profile-menu-user"><strong><?= e($user['name'] ?? $roleDisplay) ?></strong><small><?= e($roleDisplay) ?></small></div>
          <button class="theme-toggle profile-menu-theme" type="button">Tema gelap</button>
          <a class="profile-menu-link profile-menu-logout" href="../auth/logout.php">Keluar</a>
        </div>
      </details>
    </div>
  </aside>

  <main class="main">
    <?php if (!$sidebarOnlyPage): ?><header class="topbar"><button class="mobile-menu" type="button" aria-label="Buka menu navigasi" aria-controls="admin-sidebar" aria-expanded="false">☰</button><div class="crumb">Ruang Ekskul / <b><?= e($title) ?></b></div></header><?php endif; ?>
    <section class="content">
      <div class="heading"><?php if ($sidebarOnlyPage): ?><button class="mobile-menu sidebar-only-menu" type="button" aria-label="Buka menu navigasi" aria-controls="admin-sidebar" aria-expanded="false">☰</button><?php endif; ?><div><div class="eyebrow">Ruang Ekskul / <?= e($roleDisplay) ?></div><h1><?= e($title) ?></h1><p><?= $isPembina ? 'Kelola pertemuan, absensi, dan rekap ekstrakurikuler yang Anda bina.' : 'Kelola data pengguna, siswa, pembina, dan ekstrakurikuler sekolah.' ?></p></div></div>

      <?php if ($dbError !== ''): ?>
        <div class="notice error"><?= e($dbError) ?></div>
      <?php else: ?>
        <?php if ($message !== ''): ?><div class="notice success"><?= e($message) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>

        <?php define('ADMIN_VIEW', true); require __DIR__ . '/pages/' . (in_array($page, ['dashboard', 'role', 'rekap'], true) ? '_view_' . $page : '_module') . '.php'; ?>
      <?php endif; ?>
    </section>
  </main>
</div>
<script>
const menuButton = document.querySelector('.mobile-menu');
const adminSidebar = document.getElementById('admin-sidebar');
menuButton?.addEventListener('click', () => {
  const isOpen = adminSidebar.classList.toggle('open');
  menuButton.setAttribute('aria-expanded', String(isOpen));
  menuButton.setAttribute('aria-label', isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi');
});
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && adminSidebar.classList.contains('open')) {
    adminSidebar.classList.remove('open');
    menuButton.setAttribute('aria-expanded', 'false');
    menuButton.setAttribute('aria-label', 'Buka menu navigasi');
  }
});
document.querySelectorAll('table').forEach((table) => {
  const wrap = table.closest('.table-scroll');
  if (!wrap || wrap.querySelector('.table-search')) return;
  const tools = document.createElement('div'); tools.className = 'table-tools';
  const search = document.createElement('input'); search.type = 'search'; search.className = 'table-search'; search.placeholder = 'Cari dalam tabel…'; search.setAttribute('aria-label', 'Cari data dalam tabel'); tools.append(search);
  const rows = [...table.querySelectorAll('tbody tr')];
  const filters = [];
  table.querySelectorAll('thead th').forEach((heading, column) => {
    const values = [...new Set(rows.map((row) => row.cells[column]?.textContent.trim()).filter(Boolean))].sort((a,b) => a.localeCompare(b, 'id'));
    if (values.length < 2 || values.length > 16 || /aksi/i.test(heading.textContent)) return;
    const select = document.createElement('select'); select.className = 'table-filter'; select.setAttribute('aria-label', `Filter ${heading.textContent.trim()}`);
    const any = document.createElement('option'); any.value = ''; any.textContent = `Semua ${heading.textContent.trim()}`; select.append(any);
    values.forEach((value) => { const option = document.createElement('option'); option.value = value; option.textContent = value; select.append(option); });
    tools.append(select); filters.push([column, select]); select.addEventListener('change', applyFilters);
  });
  wrap.before(tools);
  function applyFilters() {
    const term = search.value.trim().toLocaleLowerCase('id');
    rows.forEach((row) => { row.hidden = (term !== '' && !row.textContent.toLocaleLowerCase('id').includes(term)) || filters.some(([column, select]) => select.value && row.cells[column]?.textContent.trim() !== select.value); });
  }
  search.addEventListener('input', applyFilters);
});
</script>
</body>
</html>
