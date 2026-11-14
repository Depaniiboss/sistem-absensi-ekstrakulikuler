<?php if (!defined('ADMIN_VIEW')) { http_response_code(404); exit; } ?>
<?php if (!$isPembina): ?>
  <?php
    $setupSteps = [
      ['Pembina', 'pembina.php', 'Data Pembina'],
      ['Ekstrakurikuler', 'ekskul.php', 'Ekstrakurikuler'],
      ['Jadwal', 'jadwal.php', 'Jadwal'],
      ['Siswa', 'siswa.php', 'Siswa'],
      ['Akun siswa', 'pengguna.php', 'Akun siswa'],
      ['Anggota ekskul', 'anggota.php', 'Anggota ekskul'],
      ['Sesi absensi', 'sesi.php', 'Sesi absensi'],
      ['Catatan absensi', 'absensi.php', 'Catatan absensi'],
    ];
    $nextSetup = null;
    foreach ($setupSteps as [$stepLabel, $stepUrl, $countLabel]) {
      if ((int)($counts[$countLabel] ?? 0) < 1) { $nextSetup = [$stepLabel, $stepUrl]; break; }
    }
  ?>
  <section class="panel setup-guide">
    <div class="panel-head"><div><h2>Panduan mulai</h2><p>Ikuti urutan ini agar data berikutnya sudah memiliki relasi yang diperlukan.</p></div></div>
    <ol class="setup-steps">
      <?php foreach ($setupSteps as [$stepLabel, $stepUrl, $countLabel]): $done = (int)($counts[$countLabel] ?? 0) > 0; ?>
        <li class="<?= $done ? 'is-done' : '' ?>"><span class="setup-mark" aria-hidden="true"><?= $done ? '✓' : '·' ?></span><a href="<?= e($stepUrl) ?>"><?= e($stepLabel) ?></a><small><?= $done ? 'Sudah ada' : 'Belum ada data' ?></small></li>
      <?php endforeach; ?>
    </ol>
    <?php if ($nextSetup): ?><a class="btn" href="<?= e($nextSetup[1]) ?>">Mulai: <?= e($nextSetup[0]) ?> →</a><?php else: ?><p class="setup-complete">Data dasar sudah tersedia. Buat sesi baru dan isi absensi setelah kegiatan berlangsung.</p><?php endif; ?>
  </section>
<?php endif; ?>
<div class="cards">
  <?php foreach ($counts as $label => $count): ?>
    <article class="card"><div class="card-top"><span><?= e($label) ?></span></div><strong><?= e($count) ?></strong><div class="trend">Data dari database</div></article>
  <?php endforeach; ?>
</div>
<section class="panel">
  <div class="panel-head"><div><h2>Sesi absensi terbaru</h2><p>Ringkasan sesi yang tersimpan di database</p></div><a class="plain-link" href="sesi.php">Kelola sesi →</a></div>
  <div class="table-scroll"><table><thead><tr><th>Tanggal</th><th>Ekskul</th><th>Hari</th><th>Topik</th><th>Siswa tercatat</th></tr></thead><tbody>
  <?php if (!$recentSessions): ?><tr><td colspan="5">Belum ada sesi absensi.</td></tr><?php endif; ?>
  <?php foreach ($recentSessions as $row): ?><tr><td><?= e($row['tanggal_sesi']) ?></td><td><?= e($row['nama_extra']) ?></td><td><?= e($row['hari']) ?></td><td><?= e($row['topik'] ?: '-') ?></td><td><?= e($row['jumlah_absensi']) ?> siswa</td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
