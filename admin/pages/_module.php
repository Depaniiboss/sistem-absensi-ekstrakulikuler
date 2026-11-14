<?php if (!defined('ADMIN_VIEW')) { http_response_code(404); exit; } ?>
<?php $module = $modules[$page]; ?>
<?php if ($page === 'absensi'): ?>
  <section class="panel">
    <div class="panel-head"><div><h2>Isi absensi satu sesi</h2><p>Pilih pertemuan, lalu perbarui status semua anggota aktif dalam satu kali simpan.</p></div></div>
    <?php if (empty($sessionOptions)): ?><div class="notice">Belum ada sesi absensi. Buat pertemuan terlebih dahulu.</div>
    <?php else: ?>
      <form class="native-form" method="get" action="absensi.php"><div class="form-grid"><label>Pertemuan<select name="session_id" required><?php foreach ($sessionOptions as $sessionOption): ?><option value="<?= e($sessionOption['id_sesi_absensi']) ?>" <?= (int)$sessionOption['id_sesi_absensi'] === $selectedSessionId ? 'selected' : '' ?>><?= e($sessionOption['nama_extra'] . ' — ' . date('d-m-Y', strtotime($sessionOption['tanggal_sesi'])) . ' — ' . $sessionOption['hari']) ?></option><?php endforeach; ?></select></label></div><div class="form-actions"><button class="btn light" type="submit">Tampilkan anggota</button></div></form>
      <?php if ($attendanceSession): ?>
        <form method="post" action="absensi.php?session_id=<?= e($selectedSessionId) ?>" class="bulk-attendance-form">
          <?= csrf_field() ?><input type="hidden" name="module" value="absensi"><input type="hidden" name="action" value="bulk_save"><input type="hidden" name="id_sesi_absensi" value="<?= e($selectedSessionId) ?>">
          <div class="table-scroll"><table><thead><tr><th>NIS</th><th>Nama siswa</th><th>Status kehadiran</th></tr></thead><tbody>
            <?php if (!$attendanceRows): ?><tr><td colspan="3">Belum ada anggota aktif pada ekskul ini.</td></tr><?php endif; ?>
            <?php foreach ($attendanceRows as $attendanceRow): ?><tr><td><?= e($attendanceRow['nis']) ?></td><td><?= e($attendanceRow['nama_siswa']) ?></td><td><select name="status[<?= e($attendanceRow['id_siswa']) ?>]" aria-label="Status <?= e($attendanceRow['nama_siswa']) ?>"><option value="hadir" <?= ($attendanceRow['keterangan'] ?? 'hadir') === 'hadir' ? 'selected' : '' ?>>Hadir</option><option value="izin" <?= ($attendanceRow['keterangan'] ?? '') === 'izin' ? 'selected' : '' ?>>Izin</option><option value="sakit" <?= ($attendanceRow['keterangan'] ?? '') === 'sakit' ? 'selected' : '' ?>>Sakit</option><option value="alpa" <?= ($attendanceRow['keterangan'] ?? '') === 'alpa' ? 'selected' : '' ?>>Alpa</option></select></td></tr><?php endforeach; ?>
          </tbody></table></div>
          <?php if ($attendanceRows): ?><div class="form-actions"><button class="btn" type="submit">Simpan semua status</button></div><?php endif; ?>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php if ($page === 'pengguna'): ?><div class="notice">Akun Pengguna hanya dapat melihat katalog ekstrakurikuler. Siswa tetap dikelola sebagai data; akun lama ber-role siswa dapat dialihkan ke role Pengguna dari Kelola Role.</div><?php endif; ?>
<?php if ($page === 'siswa' && empty($optionSets['jurusan'])): ?>
  <div class="notice error">Tabel jurusan belum berisi data atau nama kolom jurusan tidak dikenali. Gunakan kolom nama_jurusan, jurusan, atau nama.</div>
<?php endif; ?>
<section class="panel">
  <div class="panel-head"><div><h2><?= $editMode ? 'Ubah data ' . e(strtolower($module['label'])) : 'Tambah data ' . e(strtolower($module['label'])) ?></h2><p>Form untuk fitur <?= e(strtolower($module['label'])) ?>.</p></div></div>
  <form class="native-form" method="post" action="<?= e($pageUrl) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="module" value="<?= e($page) ?>">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= e($editRow[$module['pk']] ?? 0) ?>">
    <div class="form-grid">
      <?php foreach ($module['fields'] as $field): ?>
        <?php $fieldName = $field['name']; $fieldValue = $fieldName === 'password_hash' ? '' : ($editRow[$fieldName] ?? ''); ?>
        <label><?= e($field['label']) ?>
          <?php if ($field['type'] === 'textarea'): ?>
            <textarea name="<?= e($fieldName) ?>" <?= (($field['required'] ?? false) && !($fieldName === 'password_hash' && $editMode)) ? 'required' : '' ?>><?= e($fieldValue) ?></textarea>
          <?php elseif ($field['type'] === 'select' || $field['type'] === 'foreign'): ?>
            <select name="<?= e($fieldName) ?>" <?= ($field['required'] ?? false) ? 'required' : '' ?>>
              <option value="">Pilih <?= e(strtolower($field['label'])) ?></option>
              <?php $options = $field['options'] ?? $optionSets[$fieldName] ?? []; ?>
              <?php foreach ($options as $value => $option): ?>
                <?php if (is_array($option)) { $optionValue = $option['id']; $optionLabel = $option['label']; } else { $optionValue = $value; $optionLabel = $option; } ?>
                <option value="<?= e($optionValue) ?>" <?= (string) $optionValue === (string) $fieldValue ? 'selected' : '' ?>><?= e($optionLabel) ?></option>
              <?php endforeach; ?>
            </select>
          <?php else: ?>
            <input type="<?= e($field['type']) ?>" name="<?= e($fieldName) ?>" value="<?= e($fieldValue) ?>" <?= (($field['required'] ?? false) && !($fieldName === 'password_hash' && $editMode)) ? 'required' : '' ?>>
          <?php endif; ?>
          <?php if (!empty($field['help'])): ?><small class="field-help"><?= e($field['help']) ?></small><?php endif; ?>
        </label>
      <?php endforeach; ?>
    </div>
        <div class="form-actions"><button class="btn" type="submit"><?= $editMode ? 'Simpan perubahan' : 'Simpan data' ?></button><?php if ($editMode): ?><a class="btn light" href="<?= e($pageUrl) ?>">Batal</a><?php endif; ?></div>
  </form>
</section>
<section class="panel">
  <div class="panel-head"><div><h2><?= $page === 'pengguna' ? 'Semua Akun' : 'Daftar ' . e($module['label']) ?></h2><p><?= count($rows) ?> data tersimpan</p></div></div>
  <div class="table-scroll"><table><thead><tr><?php foreach ($module['columns'] as $label): ?><th><?= e($label) ?></th><?php endforeach; ?><th>Aksi</th></tr></thead><tbody>
    <?php if (!$rows): ?><tr><td colspan="<?= count($module['columns']) + 1 ?>">Belum ada data.</td></tr><?php endif; ?>
    <?php foreach ($rows as $row): ?><tr>
      <?php foreach (array_keys($module['columns']) as $column): ?><td><?= e($row[$column] ?? '-') ?></td><?php endforeach; ?>
      <td class="row-actions">
        <?php if (empty($module['insert_only'])): ?>
          <?php if (!($page === 'pengguna' && ($row['nama_role'] ?? '') === 'siswa')): ?><a class="btn light small" href="<?= e($pageUrl) ?>?action=edit&id=<?= e($row[$module['pk']]) ?>">Ubah</a><?php endif; ?>
          <form method="post" action="<?= e($pageUrl) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="module" value="<?= e($page) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($row[$module['pk']]) ?>"><button class="btn danger small" type="submit">Hapus</button></form>
        <?php else: ?><span>—</span><?php endif; ?>
      </td>
    </tr><?php endforeach; ?>
  </tbody></table></div>
</section>
