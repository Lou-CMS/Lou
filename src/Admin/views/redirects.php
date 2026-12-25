<?php
$targets = [];
foreach ($site->allPages() as $p) {
    if (!$p->isSpecial()) {
        $targets[$p->id . '|' . $p->lang] = $site->path($p->id, $p->lang) . ' (' . $p->title . ')';
    }
}
asort($targets);
?>
<div class="page-head">
  <h1><?= $t('Redirects') ?></h1>
  <div class="page-actions">
    <a class="btn" href="<?= $self ?>?r=redirects-import"><?= $t('Import') ?></a>
    <?php if ($entries): ?><a class="btn" href="<?= $self ?>?r=redirects-export&amp;format=xlsx" download><?= $t('Export to Excel') ?></a>
    <a class="btn" href="<?= $self ?>?r=redirects-export&amp;format=csv" download><?= $t('Export as CSV') ?></a><?php endif ?>
  </div>
</div>
<?php if ($undo): ?>
<div class="alert">
  <form method="post" action="<?= $self ?>?r=redirects-import-undo" class="inline" data-confirm="<?= $t('Put the redirects back as they were before importing {file}?', ['file' => $undo['name']]) ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <?= $t('{name} imported <strong>{file}</strong> {!when}.', ['name' => $who((string) $undo['by']), 'file' => $undo['name'], 'when' => $time($undo['at'])]) ?>
    <button class="btn btn-link" type="submit"><?= $t('Undo the import') ?></button>
  </form>
</div>
<?php endif ?>
<p class="lead muted"><?= $t('Created automatically when pages are renamed, moved or deleted. Removed pages point to the home page until you choose a better target.') ?></p>
<?php if (!$entries): ?><div class="empty"><p><strong><?= $t('No redirects yet.') ?></strong></p><p class="muted"><?= $t('A redirect sends visitors from an old address to a page that exists now. Add one below, or import a list from a spreadsheet.') ?></p></div><?php else: ?>
<table class="table page-list redirects">
  <thead><tr><th><?= $t('From') ?></th><th><?= $t('To') ?></th><th><span class="visually-hidden"><?= $t('Actions') ?></span></th></tr></thead>
  <tbody>
  <?php foreach ($entries as $r): $current = is_array($r['to'] ?? null) ? $r['to']['page'] . '|' . $r['to']['lang'] : ''; ?>
    <tr>
      <td class="page-name"><code><?= $e($r['from']) ?></code><?php if (($r['auto'] ?? '') === 'gone'): ?> <span class="badge badge-warn"><?= $t('page removed') ?></span><?php endif ?></td>
      <td class="redirect-to"><?php
        if ((int) ($r['status'] ?? 301) === 410) { echo '410 Gone'; }
        elseif (is_array($r['to'] ?? null)) { echo $e($targets[$r['to']['page'] . '|' . $r['to']['lang']] ?? $r['to']['page']); }
        else { echo $e($r['to'] ?? ''); }
        if (!in_array((int) ($r['status'] ?? 301), [301, 410], true)) { echo ' <span class="badge badge-muted">' . (int) $r['status'] . '</span>'; }
      ?></td>
      <td class="page-acts">
        <details class="more" data-popup>
          <summary class="btn btn-quiet" aria-label="<?= $t('Change the redirect from {from}', ['from' => $r['from']]) ?>"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h.01M12 12h.01M19 12h.01"/></svg></summary>
          <form method="post" action="<?= $self ?>?r=redirect" class="more-menu redirect-menu">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="from" value="<?= $e($r['from']) ?>">
            <label><?= $t('To page') ?> <select name="target"><?php foreach ($targets as $k => $label): ?><option value="<?= $e($k) ?>"<?= $k === $current ? ' selected' : '' ?>><?= $e($label) ?></option><?php endforeach ?></select></label>
            <button class="btn btn-primary" name="action" value="page" type="submit"><?= $t('Point here') ?></button>
            <button name="action" value="410" type="submit"><?= $t('Say the page is gone (410)') ?></button>
            <button class="is-danger" name="action" value="delete" type="submit" data-confirm="<?= $t('Delete the redirect from {from}? Visitors to that address will get the not found page.', ['from' => $r['from']]) ?>"><?= $t('Delete…') ?></button>
          </form>
        </details>
      </td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
<form method="post" action="<?= $self ?>?r=redirect" class="widget settings-section stack">
  <h2><?= $t('Add a redirect') ?></h2>
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <label><?= $t('From path') ?> <input name="from" placeholder="/old-campaign/" required pattern="/.*"></label>
  <label><?= $t('To page') ?> <select name="target"><?php foreach ($targets as $k => $label): ?><option value="<?= $e($k) ?>"><?= $e($label) ?></option><?php endforeach ?></select></label>
  <label><?= $t('or external URL') ?> <input name="url" type="url" placeholder="https://…"></label>
  <button class="btn btn-primary" name="action" value="page" type="submit"><?= $t('Add redirect') ?></button>
</form>
<p class="muted"><?= $t('Redirect changes go live with the next publish.') ?></p>
