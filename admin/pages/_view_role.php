<?php if (!defined('ADMIN_VIEW')) { http_response_code(404); exit; } ?>
<div class="cards">
  <?php foreach ($roleStats as $roleStat): ?>
    <article class="card"><div class="card-top"><span><?= e(ucfirst($roleStat['nama_role'])) ?></span></div><strong><?= e($roleStat['jumlah_akun']) ?></strong><div class="trend">Akun dengan role ini</div></article>
  <?php endforeach; ?>
</div>
<section class="panel">
  <div class="panel-head"><div><h2>Atur Role Akun</h2><p>Siswa dapat masuk menggunakan NISN atau Gmail akun. Siswa membuat kata sandi melalui halaman aktivasi setelah akun disiapkan admin. Akun yang sedang digunakan serta admin aktif terakhir dilindungi.</p></div></div>
  <div class="table-scroll"><table><thead><tr><th>Nama</th><th>NISN</th><th>Gmail</th><th>Role saat ini</th><th>Ubah role</th></tr></thead><tbody>
    <?php if (!$roleRows): ?><tr><td colspan="5">Belum ada akun pengguna.</td></tr><?php endif; ?>
    <?php foreach ($roleRows as $roleRow): ?><tr>
      <td><?= e($roleRow['nama_pengguna']) ?></td><td><?= e($roleRow['nisn']) ?></td><td><?= e($roleRow['email']) ?></td><td><?= e(ucfirst($roleRow['nama_role'])) ?></td><td>
        <?php if ((int) $roleRow['id_pengguna'] === (int) $user['id']): ?><span>Akun yang sedang login</span><?php elseif ($roleRow['nama_role'] === 'siswa' && $roleRow['nis_siswa'] !== null): ?><span>Terhubung dengan profil siswa</span><?php else: ?>
          <form method="post" action="role.php" class="role-form"><?= csrf_field() ?><input type="hidden" name="module" value="role"><input type="hidden" name="action" value="change"><input type="hidden" name="id_pengguna" value="<?= e($roleRow['id_pengguna']) ?>">
            <select name="id_role" aria-label="Role untuk <?= e($roleRow['nama_pengguna']) ?>" required><?php if ($roleRow['nama_role'] === 'siswa'): ?><option value="" selected disabled>Siswa lama — pilih Pengguna</option><?php endif; ?><?php foreach ($roleOptions as $roleOption): ?><?php if ($roleRow['nama_role'] !== 'siswa' || $roleOption['nama_role'] === 'pengguna'): ?><option value="<?= e($roleOption['id_role']) ?>" <?= (string) $roleOption['id_role'] === (string) $roleRow['id_role'] ? 'selected' : '' ?>><?= e(ucfirst($roleOption['nama_role'])) ?></option><?php endif; ?><?php endforeach; ?></select>
            <button class="btn light small" type="submit">Simpan</button>
          </form>
        <?php endif; ?>
      </td>
    </tr><?php endforeach; ?>
  </tbody></table></div>
</section>
