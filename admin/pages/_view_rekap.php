<?php if (!defined('ADMIN_VIEW')) { http_response_code(404); exit; } ?>
<section class="panel">
  <div class="panel-head"><div><h2>Rekap Kehadiran Anggota</h2><p>Jumlah kehadiran dihitung dari catatan sesi dan absensi.</p></div></div>
  <div class="table-scroll"><table><thead><tr><th>Ekstrakurikuler</th><th>NIS</th><th>Nama siswa</th><th>Hadir</th><th>Izin</th><th>Sakit</th><th>Alpa</th><th>Total tercatat</th></tr></thead><tbody>
    <?php if (!$recapRows): ?><tr><td colspan="8">Belum ada anggota atau catatan absensi.</td></tr><?php endif; ?>
    <?php foreach ($recapRows as $row): ?><tr><td><?= e($row['nama_extra']) ?></td><td><?= e($row['nis']) ?></td><td><?= e($row['nama_siswa']) ?></td><td><?= e($row['hadir'] ?? 0) ?></td><td><?= e($row['izin'] ?? 0) ?></td><td><?= e($row['sakit'] ?? 0) ?></td><td><?= e($row['alpa'] ?? 0) ?></td><td><?= e($row['total_pertemuan'] ?? 0) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
