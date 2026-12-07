<?php
// $tables = [['name' => 'products', 'rows' => 8], ...] - this organization's rows only (K1)
$totalRows = 0;
foreach ($tables as $t) { $totalRows += $t['rows']; }
?>
<div class="cash-actions">
  <div class="panel">
    <h3>Download your data</h3>
    <p class="muted small">Saves this organization's data (<?= $tablesTotal ?> tables, <?= number_format($totalRows) ?> records)
      in one .zip file with a CSV file per table. Passwords are never included.
      Keep copies on a USB drive or another computer.</p>
    <form method="post" action="<?= e(url('backup/download')) ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-primary">Download export (.zip)</button>
    </form>
  </div>

  <div class="panel">
    <h3>Full backup and restore</h3>
    <p class="muted small">Full database backups are made by the platform administrator.
      Restoring a database is a platform operation: contact the platform administrator.</p>
  </div>
</div>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>Table</th><th class="right">Records</th></tr></thead>
    <tbody>
    <?php foreach ($tables as $t): ?>
      <tr><td><?= e($t['name']) ?></td><td class="right"><?= e(number_format($t['rows'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php render_pagination($tablesTotal, $tablesPage, PER_PAGE, 'tables'); ?>
<footer class="orders__footer">
  <p class="muted small">The export contains only this organization's records. Keep export files private.</p>
  <p class="orders__results" aria-live="polite">Tables: <?= $tablesTotal ?></p>
</footer>
