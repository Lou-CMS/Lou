<h1><?= $t('Subscribers') ?></h1>
<?php if (!$rows): ?><div class="empty"><p><strong><?= $t('No subscribers yet.') ?></strong></p><p class="muted"><?= $t('People who sign up to your newsletter on the site show up here, with whether they were passed on to your newsletter service.') ?></p></div><?php else: ?>
<table class="table list">
  <thead><tr><th><?= $t('Email') ?></th><th><?= $t('Name') ?></th><th><?= $t('Provider') ?></th><th><?= $t('Status') ?></th><th><?= $t('Updated') ?></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= $e($r['email']) ?></td><td><?= $e($r['name']) ?></td>
      <td><?= $e($r['provider']) ?> <small class="muted"><?= $e($r['list']) ?></small></td>
      <td><span class="badge<?= $r['status'] === 'synced' ? '' : ' badge-warn' ?>" title="<?= $e($r['error']) ?>"><?= $r['status'] === 'synced' ? $t('Added to the list') : $t('Not added to the list') ?></span></td>
      <td><?= $time($r['updated_at']) ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
