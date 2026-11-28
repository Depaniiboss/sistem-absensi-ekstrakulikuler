<?php
declare(strict_types=1);

session_start();
$sessionUser = $_SESSION['user'] ?? null;
if (!$sessionUser) {
    header('Location: ../auth/login.php');
    exit;
}

$pdo = null;
$dbError = '';
try {
    $pdo = require __DIR__ . '/../config/database.php';
} catch (Throwable $exception) {
    error_log('Ruang Ekskul database: ' . $exception->getMessage());
    http_response_code(503);
    exit('Akses ditangguhkan karena status akun tidak dapat diverifikasi. Periksa database lalu coba lagi.');
}
require_once __DIR__ . '/../config/auth.php';
$user = refresh_authenticated_user($pdo);
if (!$user) {
    header('Location: ../auth/login.php');
    exit;
}
if (!in_array(($user['role'] ?? ''), ['admin', 'pembina'], true)) {
    header('Location: ../index.php');
    exit;
}
$isPembina = ($user['role'] ?? '') === 'pembina';
if ($pdo) {
    try {
        $readOnlyRole = $pdo->prepare('SELECT id_role FROM role WHERE nama_role = :nama LIMIT 1');
        $readOnlyRole->execute(['nama' => 'pengguna']);
        if (!$readOnlyRole->fetchColumn()) {
            $createReadOnlyRole = $pdo->prepare('INSERT INTO role (nama_role) VALUES (:nama)');
            $createReadOnlyRole->execute(['nama' => 'pengguna']);
        }
    } catch (Throwable $exception) {
        error_log('Ruang Ekskul role pengguna: ' . $exception->getMessage());
        $dbError = 'Role Pengguna belum dapat disiapkan. Periksa struktur tabel role.';
    }
}

$ownedPembinaId = null;
if ($isPembina && $pdo) {
    $findPembina = $pdo->prepare('SELECT id_pembina FROM pembina WHERE id_pengguna = :id LIMIT 1');
    $findPembina->execute(['id' => $user['id']]);
    $ownedPembinaId = (int) ($findPembina->fetchColumn() ?: 0);
    if ($ownedPembinaId < 1) {
        $dbError = 'Akun pembina belum terhubung dengan data profil pembina.';
    }
}

$jurusanOptionsSql = null;
if ($pdo) {
    try {
        $jurusanColumns = $pdo->query('SHOW COLUMNS FROM jurusan')->fetchAll(PDO::FETCH_COLUMN, 0);
        foreach (['nama_jurusan', 'jurusan', 'nama'] as $candidate) {
            if (in_array($candidate, $jurusanColumns, true)) {
                $safeColumn = '`' . $candidate . '`';
                $jurusanOptionsSql = "SELECT {$safeColumn} AS id, {$safeColumn} AS label FROM jurusan ORDER BY {$safeColumn}";
                break;
            }
        }
    } catch (Throwable $exception) {
        error_log('Ruang Ekskul tabel jurusan: ' . $exception->getMessage());
    }
}

/** Escape nilai dinamis agar aman ditampilkan di HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Buat input tersembunyi berisi token CSRF untuk formulir admin. */
function csrf_field(): string
{
    $token = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf_token" value="' . e($token) . '">';
}

/** Pastikan role akun tetap cocok dengan profil siswa atau pembina yang tertaut. */
function ensure_account_profile_role(PDO $pdo, int $userId, string $roleName): void
{
    $profileQuery = $pdo->prepare(
        'SELECT EXISTS(SELECT 1 FROM siswa WHERE id_pengguna = :siswa_id) AS linked_siswa,
                EXISTS(SELECT 1 FROM pembina WHERE id_pengguna = :pembina_id) AS linked_pembina'
    );
    $profileQuery->execute(['siswa_id' => $userId, 'pembina_id' => $userId]);
    $links = $profileQuery->fetch();
    if ((int) ($links['linked_siswa'] ?? 0) === 1 && $roleName !== 'siswa') {
        throw new RuntimeException('Akun ini tertaut ke profil siswa. Putuskan atau ubah tautan profil sebelum mengganti role.');
    }
    if ((int) ($links['linked_pembina'] ?? 0) === 1 && $roleName !== 'pembina') {
        throw new RuntimeException('Akun ini tertaut ke profil pembina. Putuskan atau ubah tautan profil sebelum mengganti role.');
    }
}

function build_modules(?string $jurusanOptionsSql): array
{
    return [
        'anggota' => [
            'label' => 'Anggota Ekskul',
            'table' => 'anggota_ekskul',
            'pk' => 'id_siswa',
            'insert_only' => true,
            'fields' => [
                ['name' => 'id_siswa', 'label' => 'Siswa', 'type' => 'foreign', 'required' => true, 'options_sql' => 'SELECT id_siswa AS id, CONCAT(nama_siswa, " (", nis, ")") AS label FROM siswa ORDER BY nama_siswa'],
                ['name' => 'id_extra', 'label' => 'Ekstrakurikuler', 'type' => 'foreign', 'required' => true, 'options_sql' => 'SELECT id_extra AS id, nama_extra AS label FROM ekstrakurikuler ORDER BY nama_extra'],
                ['name' => 'tanggal_daftar', 'label' => 'Tanggal daftar', 'type' => 'date', 'required' => true],
                ['name' => 'status', 'label' => 'Status anggota', 'type' => 'select', 'required' => true, 'options' => ['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif']],
            ],
            'columns' => ['nis' => 'NIS', 'nama_siswa' => 'Siswa', 'nama_extra' => 'Ekstrakurikuler', 'tanggal_daftar' => 'Tanggal daftar', 'status' => 'Status'],
            'list_sql' => 'SELECT ae.id_siswa, ae.id_extra, m.nis, m.nama_siswa, x.nama_extra, ae.tanggal_daftar, ae.status FROM anggota_ekskul ae INNER JOIN siswa m ON m.id_siswa = ae.id_siswa INNER JOIN ekstrakurikuler x ON x.id_extra = ae.id_extra ORDER BY x.nama_extra, m.nama_siswa',
        ],
        'pengguna' => [
            'label' => 'Akun Pengguna',
            'table' => 'pengguna',
            'pk' => 'id_pengguna',
            'fields' => [
                ['name' => 'nama_pengguna', 'label' => 'Nama pengguna', 'type' => 'text', 'required' => true],
                ['name' => 'nisn', 'label' => 'NISN login', 'type' => 'text', 'required' => true],
                ['name' => 'email', 'label' => 'Gmail', 'type' => 'email', 'nullable' => true, 'help' => 'Wajib diisi untuk akun siswa; siswa dapat masuk dengan NISN atau Gmail.'],
                ['name' => 'id_role', 'label' => 'Peran', 'type' => 'foreign', 'required' => true, 'options_sql' => "SELECT id_role AS id, nama_role AS label FROM role WHERE nama_role IN ('admin', 'pembina', 'pengguna', 'siswa') ORDER BY FIELD(nama_role, 'admin', 'pembina', 'pengguna', 'siswa')"],
                ['name' => 'password_hash', 'label' => 'Kata sandi', 'type' => 'password', 'nullable' => true, 'help' => 'Kosongkan untuk akun siswa baru agar siswa dapat membuat kata sandinya sendiri; saat mengubah akun, biarkan kosong agar kata sandi tetap.'],
            ],
            'columns' => ['nama_pengguna' => 'Nama', 'nisn' => 'NISN login', 'email' => 'Gmail', 'nama_role' => 'Role', 'profil_terkait' => 'Profil terkait'],
            'list_sql' => 'SELECT p.id_pengguna, p.nama_pengguna, p.nisn, p.email, r.nama_role, CASE r.nama_role WHEN "pembina" THEN COALESCE(b.nama_pembina, "Profil belum ditautkan") WHEN "siswa" THEN COALESCE(s.nama_siswa, "Profil belum ditautkan") WHEN "pengguna" THEN "Pengguna (baca saja)" ELSE "Administrator" END AS profil_terkait FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role LEFT JOIN pembina b ON b.id_pengguna = p.id_pengguna LEFT JOIN siswa s ON s.id_pengguna = p.id_pengguna ORDER BY r.id_role, p.nama_pengguna',
        ],
        'siswa' => [
            'label' => 'Data Siswa',
            'table' => 'siswa',
            'pk' => 'id_siswa',
            'fields' => [
                ['name' => 'nis', 'label' => 'NIS', 'type' => 'text', 'required' => true],
                ['name' => 'nama_siswa', 'label' => 'Nama siswa', 'type' => 'text', 'required' => true],
                ['name' => 'kelas', 'label' => 'Kelas', 'type' => 'text', 'required' => true],
                ['name' => 'jurusan', 'label' => 'Jurusan', 'type' => 'select', 'required' => true, 'options_sql' => $jurusanOptionsSql],
                ['name' => 'id_pengguna', 'label' => 'Akun login siswa', 'type' => 'foreign', 'nullable' => true, 'options_sql' => "SELECT id_pengguna AS id, CONCAT(nama_pengguna, ' — ', nisn) AS label FROM pengguna WHERE id_role = (SELECT id_role FROM role WHERE nama_role = 'siswa') ORDER BY nama_pengguna"],
                ['name' => 'jenis_kelamin', 'label' => 'Jenis kelamin', 'type' => 'select', 'required' => true, 'options' => ['L' => 'Laki-laki', 'P' => 'Perempuan']],
                ['name' => 'no_tlp', 'label' => 'Nomor telepon', 'type' => 'text', 'nullable' => true],
            ],
            'columns' => ['nis' => 'NIS', 'nama_siswa' => 'Nama', 'kelas' => 'Kelas', 'jurusan' => 'Jurusan', 'jenis_kelamin' => 'JK', 'no_tlp' => 'Telepon'],
            'list_sql' => 'SELECT s.id_siswa, s.nis, s.nama_siswa, s.kelas, s.jurusan, s.jenis_kelamin, s.no_tlp FROM siswa s ORDER BY s.nama_siswa',
        ],
        'pembina' => [
            'label' => 'Data Pembina',
            'table' => 'pembina',
            'pk' => 'id_pembina',
            'fields' => [
                ['name' => 'nip', 'label' => 'NIP', 'type' => 'text', 'nullable' => true],
                ['name' => 'id_pengguna', 'label' => 'Akun login pembina', 'type' => 'foreign', 'nullable' => true, 'options_sql' => "SELECT id_pengguna AS id, CONCAT(nama_pengguna, ' — ', nisn) AS label FROM pengguna WHERE id_role = (SELECT id_role FROM role WHERE nama_role = 'pembina') ORDER BY nama_pengguna"],
                ['name' => 'nama_pembina', 'label' => 'Nama pembina', 'type' => 'text', 'required' => true],
                ['name' => 'no_tlp', 'label' => 'Nomor telepon', 'type' => 'text', 'nullable' => true],
                ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'nullable' => true],
            ],
            'columns' => ['nip' => 'NIP', 'nama_pembina' => 'Nama', 'no_tlp' => 'Telepon', 'email' => 'Email', 'akun_login' => 'NISN / Gmail akun'],
            'list_sql' => 'SELECT b.id_pembina, b.nip, b.nama_pembina, b.no_tlp, b.email, COALESCE(CONCAT(p.nisn, " / ", p.email), p.nisn, p.email, "Belum ditautkan") AS akun_login FROM pembina b LEFT JOIN pengguna p ON p.id_pengguna = b.id_pengguna ORDER BY b.nama_pembina',
        ],
        'ekskul' => [
            'label' => 'Ekstrakurikuler',
            'table' => 'ekstrakurikuler',
            'pk' => 'id_extra',
            'fields' => [
                ['name' => 'nama_extra', 'label' => 'Nama ekstrakurikuler', 'type' => 'text', 'required' => true],
                ['name' => 'deskripsi', 'label' => 'Deskripsi', 'type' => 'textarea', 'nullable' => true],
                ['name' => 'id_pembina', 'label' => 'Pembina', 'type' => 'foreign', 'nullable' => true, 'options_sql' => 'SELECT id_pembina AS id, nama_pembina AS label FROM pembina ORDER BY nama_pembina'],
            ],
            'columns' => ['nama_extra' => 'Nama ekskul', 'nama_pembina' => 'Pembina', 'deskripsi' => 'Deskripsi'],
            'list_sql' => 'SELECT x.id_extra, x.nama_extra, COALESCE(p.nama_pembina, "Belum ditentukan") AS nama_pembina, x.deskripsi FROM ekstrakurikuler x LEFT JOIN pembina p ON p.id_pembina = x.id_pembina ORDER BY x.nama_extra',
        ],
        'jadwal' => [
            'label' => 'Jadwal Kegiatan',
            'table' => 'jadwal',
            'pk' => 'id_jadwal',
            'fields' => [
                ['name' => 'id_extra', 'label' => 'Ekstrakurikuler', 'type' => 'foreign', 'required' => true, 'options_sql' => 'SELECT id_extra AS id, nama_extra AS label FROM ekstrakurikuler ORDER BY nama_extra'],
                ['name' => 'hari', 'label' => 'Hari', 'type' => 'select', 'required' => true, 'options' => ['Senin' => 'Senin', 'Selasa' => 'Selasa', 'Rabu' => 'Rabu', 'Kamis' => 'Kamis', 'Jumat' => 'Jumat', 'Sabtu' => 'Sabtu', 'Minggu' => 'Minggu']],
                ['name' => 'jam_mulai', 'label' => 'Jam mulai', 'type' => 'time', 'required' => true],
                ['name' => 'jam_selesai', 'label' => 'Jam selesai', 'type' => 'time', 'required' => true],
                ['name' => 'tempat', 'label' => 'Tempat', 'type' => 'text', 'nullable' => true],
            ],
            'columns' => ['nama_extra' => 'Ekstrakurikuler', 'hari' => 'Hari', 'jam_mulai' => 'Mulai', 'jam_selesai' => 'Selesai', 'tempat' => 'Tempat'],
            'list_sql' => 'SELECT j.id_jadwal, x.nama_extra, j.hari, j.jam_mulai, j.jam_selesai, j.tempat FROM jadwal j INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra ORDER BY FIELD(j.hari,"Senin","Selasa","Rabu","Kamis","Jumat","Sabtu","Minggu"), j.jam_mulai',
        ],
        'sesi' => [
            'label' => 'Sesi Absensi',
            'table' => 'sesi_absensi',
            'pk' => 'id_sesi_absensi',
            'fields' => [
                ['name' => 'id_jadwal', 'label' => 'Jadwal', 'type' => 'foreign', 'required' => true, 'options_sql' => 'SELECT j.id_jadwal AS id, CONCAT(x.nama_extra, " — ", j.hari, " ", TIME_FORMAT(j.jam_mulai, "%H:%i")) AS label FROM jadwal j INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra ORDER BY x.nama_extra, j.hari'],
                ['name' => 'tanggal_sesi', 'label' => 'Tanggal sesi', 'type' => 'date', 'required' => true],
                ['name' => 'topik', 'label' => 'Topik', 'type' => 'text', 'nullable' => true],
            ],
            'columns' => ['nama_extra' => 'Ekstrakurikuler', 'hari' => 'Hari', 'tanggal_sesi' => 'Tanggal', 'topik' => 'Topik', 'nama_pencatat' => 'Dicatat oleh'],
            'list_sql' => 'SELECT s.id_sesi_absensi, x.nama_extra, j.hari, s.tanggal_sesi, s.topik, COALESCE(p.nama_pengguna, "-") AS nama_pencatat FROM sesi_absensi s INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra LEFT JOIN pengguna p ON p.id_pengguna = s.dicatat_oleh ORDER BY s.tanggal_sesi DESC, s.id_sesi_absensi DESC',
        ],
        'absensi' => [
            'label' => 'Data Absensi',
            'table' => 'absensi',
            'pk' => 'id_absensi',
            'fields' => [
                ['name' => 'id_sesi_absensi', 'label' => 'Sesi', 'type' => 'foreign', 'required' => true, 'options_sql' => 'SELECT s.id_sesi_absensi AS id, CONCAT(x.nama_extra, " — ", DATE_FORMAT(s.tanggal_sesi, "%d-%m-%Y"), " — ", j.hari) AS label FROM sesi_absensi s INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra ORDER BY s.tanggal_sesi DESC'],
                ['name' => 'id_siswa', 'label' => 'Siswa', 'type' => 'foreign', 'required' => true, 'options_sql' => 'SELECT id_siswa AS id, CONCAT(nama_siswa, " (", nis, ")") AS label FROM siswa ORDER BY nama_siswa'],
                ['name' => 'keterangan', 'label' => 'Kehadiran', 'type' => 'select', 'required' => true, 'options' => ['hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Alpa']],
            ],
            'columns' => ['tanggal_sesi' => 'Tanggal', 'nama_extra' => 'Ekstrakurikuler', 'nama_siswa' => 'Siswa', 'keterangan' => 'Kehadiran'],
            'list_sql' => 'SELECT a.id_absensi, s.tanggal_sesi, x.nama_extra, m.nama_siswa, a.keterangan FROM absensi a INNER JOIN sesi_absensi s ON s.id_sesi_absensi = a.id_sesi_absensi INNER JOIN siswa m ON m.id_siswa = a.id_siswa INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra ORDER BY s.tanggal_sesi DESC, x.nama_extra, m.nama_siswa',
        ],
    ];
}

function apply_pembina_scope(array &$modules, int $ownedPembinaId): void
{
    $scopeSesi = 'id_jadwal IN (SELECT j.id_jadwal FROM jadwal j INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE x.id_pembina = ' . $ownedPembinaId . ')';
    $scopeAbsensi = 'id_sesi_absensi IN (SELECT s.id_sesi_absensi FROM sesi_absensi s INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE x.id_pembina = ' . $ownedPembinaId . ')';

    $modules['sesi']['scope_sql'] = $scopeSesi;
    $modules['absensi']['scope_sql'] = $scopeAbsensi;
    $modules['sesi']['fields'][0]['options_sql'] = 'SELECT j.id_jadwal AS id, CONCAT(x.nama_extra, " — ", j.hari, " ", TIME_FORMAT(j.jam_mulai, "%H:%i")) AS label FROM jadwal j INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE x.id_pembina = ' . $ownedPembinaId . ' ORDER BY x.nama_extra, j.hari';
    $modules['absensi']['fields'][0]['options_sql'] = 'SELECT s.id_sesi_absensi AS id, CONCAT(x.nama_extra, " — ", DATE_FORMAT(s.tanggal_sesi, "%d-%m-%Y"), " — ", j.hari) AS label FROM sesi_absensi s INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE x.id_pembina = ' . $ownedPembinaId . ' ORDER BY s.tanggal_sesi DESC';
    $modules['absensi']['fields'][1]['options_sql'] = 'SELECT DISTINCT m.id_siswa AS id, CONCAT(m.nama_siswa, " (", m.nis, ")") AS label FROM siswa m INNER JOIN anggota_ekskul ae ON ae.id_siswa = m.id_siswa INNER JOIN ekstrakurikuler x ON x.id_extra = ae.id_extra WHERE x.id_pembina = ' . $ownedPembinaId . ' ORDER BY m.nama_siswa';
    $modules['sesi']['list_sql'] = str_replace(' ORDER BY s.tanggal_sesi DESC', ' WHERE x.id_pembina = ' . $ownedPembinaId . ' ORDER BY s.tanggal_sesi DESC', $modules['sesi']['list_sql']);
    $modules['absensi']['list_sql'] = str_replace(' ORDER BY s.tanggal_sesi DESC, x.nama_extra', ' WHERE x.id_pembina = ' . $ownedPembinaId . ' ORDER BY s.tanggal_sesi DESC, x.nama_extra', $modules['absensi']['list_sql']);
}

function apply_access_rules(array $modules, bool $isPembina, ?int $ownedPembinaId): array
{
    if ($isPembina) {
        unset($modules['pengguna'], $modules['siswa'], $modules['pembina'], $modules['ekskul'], $modules['jadwal']);
    }
    if ($isPembina && !$ownedPembinaId) {
        unset($modules['sesi'], $modules['absensi']);
    }
    if ($isPembina && $ownedPembinaId) {
        apply_pembina_scope($modules, $ownedPembinaId);
    }

    return $modules;
}

$modules = apply_access_rules(build_modules($jurusanOptionsSql), $isPembina, $ownedPembinaId);
$page = (string) ($_GET['page'] ?? 'dashboard');
if ($page !== 'dashboard' && $page !== 'rekap' && $page !== 'role' && !isset($modules[$page])) {
    $page = 'dashboard';
}
$message = '';
$error = '';
if ($page === 'role' && $isPembina) {
    $page = 'dashboard';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    $token = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        $error = 'Sesi formulir berakhir. Muat ulang halaman dan coba lagi.';
    } else {
        $moduleKey = (string) ($_POST['module'] ?? '');
        $action = (string) ($_POST['action'] ?? '');
        if ($moduleKey === 'role' && $action === 'change') {
            try {
                if ($isPembina) {
                    throw new RuntimeException('Hanya admin yang dapat mengubah role akun.');
                }
                $targetId = (int) ($_POST['id_pengguna'] ?? 0);
                $newRoleId = (int) ($_POST['id_role'] ?? 0);
                if ($targetId < 1 || $newRoleId < 1) {
                    throw new RuntimeException('Pilih akun dan role yang valid.');
                }
                if ($targetId === (int) $user['id']) {
                    throw new RuntimeException('Role akun yang sedang Anda gunakan tidak dapat diubah dari halaman ini.');
                }
                $roleLookup = $pdo->prepare("SELECT id_role, nama_role FROM role WHERE id_role = :id AND nama_role IN ('admin', 'pembina', 'pengguna', 'siswa') LIMIT 1");
                $roleLookup->execute(['id' => $newRoleId]);
                $newRole = $roleLookup->fetch();
                if (!$newRole) {
                    throw new RuntimeException('Role yang dipilih tidak tersedia.');
                }
                $currentLookup = $pdo->prepare('SELECT p.id_role, r.nama_role FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE p.id_pengguna = :id LIMIT 1');
                $currentLookup->execute(['id' => $targetId]);
                $currentAccount = $currentLookup->fetch();
                if (!$currentAccount) {
                    throw new RuntimeException('Akun pengguna tidak ditemukan.');
                }
                if ($currentAccount['nama_role'] === 'siswa') {
                    if ($newRole['nama_role'] !== 'pengguna') {
                        throw new RuntimeException('Akun role siswa lama hanya dapat dialihkan menjadi Pengguna.');
                    }
                    $pdo->beginTransaction();
                    $detachLegacyStudent = $pdo->prepare('UPDATE siswa SET id_pengguna = NULL WHERE id_pengguna = :id');
                    $detachLegacyStudent->execute(['id' => $targetId]);
                } else {
                    ensure_account_profile_role($pdo, $targetId, (string) $newRole['nama_role']);
                }
                if ($currentAccount['nama_role'] === 'admin' && $newRole['nama_role'] !== 'admin') {
                    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE r.nama_role = 'admin' AND p.aktif = 1")->fetchColumn();
                    if ($adminCount <= 1) {
                        throw new RuntimeException('Role admin terakhir yang aktif tidak dapat dihapus.');
                    }
                }
                $changeRole = $pdo->prepare('UPDATE pengguna SET id_role = :role WHERE id_pengguna = :id');
                $changeRole->execute(['role' => $newRoleId, 'id' => $targetId]);
                if ($pdo->inTransaction()) {
                    $pdo->commit();
                }
                header('Location: role.php?status=success');
                exit;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Role akun gagal diperbarui.';
            }
        } elseif (!isset($modules[$moduleKey])) {
            $error = 'Bagian data tidak dikenal.';
        } else {
            $module = $modules[$moduleKey];
            try {
                if ($moduleKey === 'absensi' && $action === 'bulk_save') {
                    $sessionId = (int) ($_POST['id_sesi_absensi'] ?? 0);
                    $statuses = $_POST['status'] ?? [];
                    $sessionCheckSql = 'SELECT s.id_sesi_absensi FROM sesi_absensi s INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra WHERE s.id_sesi_absensi = :id';
                    if ($isPembina) $sessionCheckSql .= ' AND x.id_pembina = ' . (int) $ownedPembinaId;
                    $sessionCheck = $pdo->prepare($sessionCheckSql);
                    $sessionCheck->execute(['id' => $sessionId]);
                    if (!$sessionCheck->fetchColumn()) throw new RuntimeException('Sesi tidak ditemukan atau bukan kegiatan yang Anda bina.');
                    if (!is_array($statuses) || !$statuses) throw new RuntimeException('Tidak ada anggota untuk disimpan.');
                    $pdo->beginTransaction();
                    $membership = $pdo->prepare('SELECT COUNT(*) FROM anggota_ekskul ae INNER JOIN sesi_absensi s ON s.id_sesi_absensi = :sesi INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal WHERE ae.id_siswa = :siswa AND ae.id_extra = j.id_extra AND ae.status = "aktif"');
                    $findExisting = $pdo->prepare('SELECT id_absensi FROM absensi WHERE id_sesi_absensi = :sesi AND id_siswa = :siswa LIMIT 1');
                    $updateAttendance = $pdo->prepare('UPDATE absensi SET keterangan = :status WHERE id_absensi = :id');
                    $insertAttendance = $pdo->prepare('INSERT INTO absensi (id_sesi_absensi, id_siswa, keterangan) VALUES (:sesi, :siswa, :status)');
                    foreach ($statuses as $studentId => $status) {
                        $studentId = (int) $studentId;
                        if (!in_array($status, ['hadir', 'izin', 'sakit', 'alpa'], true)) throw new RuntimeException('Pilih status kehadiran yang valid untuk setiap anggota.');
                        $membership->execute(['sesi' => $sessionId, 'siswa' => $studentId]);
                        if ((int) $membership->fetchColumn() !== 1) throw new RuntimeException('Daftar anggota berubah. Muat ulang halaman sebelum menyimpan.');
                        $findExisting->execute(['sesi' => $sessionId, 'siswa' => $studentId]);
                        $existingId = $findExisting->fetchColumn();
                        if ($existingId) $updateAttendance->execute(['status' => $status, 'id' => $existingId]);
                        else $insertAttendance->execute(['sesi' => $sessionId, 'siswa' => $studentId, 'status' => $status]);
                    }
                    $pdo->commit();
                    header('Location: absensi.php?session_id=' . $sessionId . '&status=bulk_success');
                    exit;
                } elseif ($action === 'delete' && !empty($module['insert_only'])) {
                    throw new RuntimeException('Data anggota hanya dapat ditambahkan dari halaman ini.');
                } elseif ($action === 'delete') {
                    $deleteId = (int) ($_POST['id'] ?? 0);
                    if ($moduleKey === 'pengguna') {
                        if ($deleteId === (int) $user['id']) {
                            throw new RuntimeException('Akun yang sedang Anda gunakan tidak dapat dihapus.');
                        }
                        $accountCheck = $pdo->prepare('SELECT r.nama_role, p.aktif FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE p.id_pengguna = :id LIMIT 1');
                        $accountCheck->execute(['id' => $deleteId]);
                        $account = $accountCheck->fetch();
                        if ($account && $account['nama_role'] === 'admin' && (int) $account['aktif'] === 1) {
                            $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE r.nama_role = 'admin' AND p.aktif = 1")->fetchColumn();
                            if ($activeAdmins <= 1) {
                                throw new RuntimeException('Akun admin aktif terakhir tidak dapat dihapus.');
                            }
                        }
                    }
                    if ($moduleKey === 'pengguna' && ($account['nama_role'] ?? '') === 'siswa') {
                        $pdo->beginTransaction();
                        $detachProfile = $pdo->prepare('UPDATE siswa SET id_pengguna = NULL WHERE id_pengguna = :id');
                        $detachProfile->execute(['id' => $deleteId]);
                    }
                    $deleteSql = "DELETE FROM {$module['table']} WHERE {$module['pk']} = :id";
                    if (isset($module['scope_sql'])) {
                        $deleteSql .= ' AND ' . $module['scope_sql'];
                    }
                    $delete = $pdo->prepare($deleteSql);
                    $delete->execute(['id' => (int) ($_POST['id'] ?? 0)]);
                    if ($pdo->inTransaction()) {
                        $pdo->commit();
                    }
                    $message = 'Data berhasil dihapus.';
                } elseif ($action === 'save') {
                    $id = (int) ($_POST['id'] ?? 0);
                    $data = [];
                    foreach ($module['fields'] as $field) {
                        $name = $field['name'];
                        $value = trim((string) ($_POST[$name] ?? ''));
                        if ($moduleKey === 'pengguna' && $name === 'password_hash') {
                            if ($value === '' && $id > 0) {
                                continue;
                            }
                            if ($value === '') {
                                $value = null;
                            } else {
                                $value = password_hash($value, PASSWORD_DEFAULT);
                            }
                        }
                        if (($field['required'] ?? false) && $value === '') {
                            throw new RuntimeException('Lengkapi kolom ' . $field['label'] . '.');
                        }
                        if ($value === '' && ($field['nullable'] ?? false)) {
                            $value = null;
                        } elseif (($field['type'] ?? '') === 'foreign' && $value !== '') {
                            $value = (int) $value;
                        } elseif (isset($field['options']) && !array_key_exists($value, $field['options'])) {
                            throw new RuntimeException('Pilihan pada kolom ' . $field['label'] . ' tidak valid.');
                        } elseif (isset($field['options_sql']) && $value !== '') {
                            $allowedValues = $pdo->query($field['options_sql'])->fetchAll(PDO::FETCH_COLUMN, 0);
                            $allowedValues = array_map('strval', $allowedValues);
                            if (!in_array($value, $allowedValues, true)) {
                                throw new RuntimeException('Pilihan pada kolom ' . $field['label'] . ' tidak valid.');
                            }
                        }
                        $data[$name] = $value;
                    }
                    if ($moduleKey === 'pengguna') {
                        if ($id === 0) {
                            $data['aktif'] = 1;
                        }
                        $roleCheck = $pdo->prepare("SELECT nama_role FROM role WHERE id_role = :id AND nama_role IN ('admin', 'pembina', 'pengguna', 'siswa') LIMIT 1");
                        $roleCheck->execute(['id' => (int) ($data['id_role'] ?? 0)]);
                        $selectedRoleName = $roleCheck->fetchColumn();
                        if (!$selectedRoleName) {
                            throw new RuntimeException('Pilih role akun yang tersedia.');
                        }
                        if ($selectedRoleName === 'siswa') {
                            if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                                throw new RuntimeException('Gmail siswa wajib diisi dengan alamat yang valid.');
                            }
                        } elseif (empty($data['password_hash'])) {
                            $hasExistingPassword = false;
                            if ($id > 0 && !array_key_exists('password_hash', $data)) {
                                $passwordQuery = $pdo->prepare(
                                    'SELECT password_hash FROM pengguna WHERE id_pengguna = :id LIMIT 1'
                                );
                                $passwordQuery->execute(['id' => $id]);
                                $existingPassword = $passwordQuery->fetchColumn();
                                $hasExistingPassword = is_string($existingPassword)
                                    && $existingPassword !== '';
                            }
                            if (!$hasExistingPassword) {
                                throw new RuntimeException('Kata sandi wajib diisi untuk akun non-siswa.');
                            }
                        }
                        if ($id === (int) $user['id'] && $selectedRoleName !== ($user['role'] ?? '')) {
                            throw new RuntimeException('Role akun yang sedang Anda gunakan tidak dapat diubah.');
                        }
                        if ($id > 0) {
                            ensure_account_profile_role($pdo, $id, (string) $selectedRoleName);
                        }
                    }
                    if ($moduleKey === 'pengguna' && $id > 0) {
                        $oldAccountQuery = $pdo->prepare('SELECT p.aktif, r.nama_role FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE p.id_pengguna = :id LIMIT 1');
                        $oldAccountQuery->execute(['id' => $id]);
                        $oldAccount = $oldAccountQuery->fetch();
                        $newRoleQuery = $pdo->prepare('SELECT nama_role FROM role WHERE id_role = :id LIMIT 1');
                        $newRoleQuery->execute(['id' => (int) ($data['id_role'] ?? 0)]);
                        $newRoleName = $newRoleQuery->fetchColumn();
                        if ($oldAccount && $oldAccount['nama_role'] === 'admin' && (int) $oldAccount['aktif'] === 1 && $newRoleName !== 'admin') {
                            $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE r.nama_role = 'admin' AND p.aktif = 1")->fetchColumn();
                            if ($activeAdmins <= 1) {
                                throw new RuntimeException('Akun admin aktif terakhir harus tetap aktif dan ber-role admin.');
                            }
                        }
                    }
                    if (in_array($moduleKey, ['siswa', 'pembina'], true) && !empty($data['id_pengguna'])) {
                        $expectedRole = $moduleKey === 'siswa' ? 'siswa' : 'pembina';
                        $accountCheck = $pdo->prepare('SELECT COUNT(*) FROM pengguna p INNER JOIN role r ON r.id_role = p.id_role WHERE p.id_pengguna = :id AND r.nama_role = :role');
                        $accountCheck->execute(['id' => (int) $data['id_pengguna'], 'role' => $expectedRole]);
                        if ((int) $accountCheck->fetchColumn() !== 1) {
                            throw new RuntimeException('Pilih akun dengan peran yang sesuai untuk profil ini.');
                        }
                    }
                    if ($moduleKey === 'absensi') {
                        $membershipSql = 'SELECT COUNT(*)
                            FROM anggota_ekskul ae
                            INNER JOIN sesi_absensi s ON s.id_sesi_absensi = :sesi
                            INNER JOIN jadwal j ON j.id_jadwal = s.id_jadwal
                            INNER JOIN ekstrakurikuler x ON x.id_extra = j.id_extra
                            WHERE ae.id_siswa = :siswa AND ae.id_extra = x.id_extra AND ae.status = "aktif"';
                        $membershipParams = ['sesi' => (int) $data['id_sesi_absensi'], 'siswa' => (int) $data['id_siswa']];
                        if ($isPembina) {
                            $membershipSql .= ' AND x.id_pembina = :pembina';
                            $membershipParams['pembina'] = $ownedPembinaId;
                        }
                        $membership = $pdo->prepare($membershipSql);
                        $membership->execute($membershipParams);
                        if ((int) $membership->fetchColumn() < 1) {
                            throw new RuntimeException('Siswa belum terdaftar sebagai anggota ekstrakurikuler pada sesi ini.');
                        }
                    }
                    if ($moduleKey === 'sesi') {
                        $data['dicatat_oleh'] = (int) $user['id'];
                    }
                    if ($id > 0) {
                        $sets = array_map(static fn($name) => "$name = :$name", array_keys($data));
                        $data['id'] = $id;
                        $updateSql = "UPDATE {$module['table']} SET " . implode(', ', $sets) . " WHERE {$module['pk']} = :id";
                        if (isset($module['scope_sql'])) {
                            $updateSql .= ' AND ' . $module['scope_sql'];
                        }
                        $save = $pdo->prepare($updateSql);
                        $save->execute($data);
                        $message = 'Perubahan berhasil disimpan.';
                    } else {
                        $names = array_keys($data);
                        $columns = implode(', ', $names);
                        $parameters = implode(', ', array_map(static fn($name) => ":$name", $names));
                        $save = $pdo->prepare("INSERT INTO {$module['table']} ($columns) VALUES ($parameters)");
                        $save->execute($data);
                        $message = 'Data berhasil ditambahkan.';
                    }
                }
                if ($action === 'delete' || $action === 'save') {
                    header('Location: ' . rawurlencode($moduleKey) . '.php?status=success');
                    exit;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Ruang Ekskul save: ' . $exception->getMessage());
                $error = $exception instanceof RuntimeException
                    ? $exception->getMessage()
                    : 'Data gagal disimpan. Periksa kolom wajib, relasi, dan data duplikat.';
            }
            $page = $moduleKey;
        }
    }
}

if (($_GET['status'] ?? '') === 'success') {
    $message = 'Data berhasil diperbarui.';
} elseif (($_GET['status'] ?? '') === 'bulk_success') {
    $message = 'Absensi semua anggota berhasil disimpan.';
}
