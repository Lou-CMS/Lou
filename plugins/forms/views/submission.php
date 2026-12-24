<?php $d = json_decode($row['data'], true) ?: []; $results = json_decode($row['results'], true) ?: []; ?>
<p class="back-link"><a href="<?= $self ?>?r=submissions">← <?= $t('Submissions') ?></a></p>
<h1><?= $t('Submission #{id}', ['id' => $row['id']]) ?></h1>
<dl class="dl">
  <dt><?= $t('Form') ?></dt><dd><?= $e(Lou\Plugin\Forms\Names::words($row['form'])) ?> (<?= $e(strtoupper((string) $row['lang'])) ?>)</dd>
  <dt><?= $t('Date') ?></dt><dd><?= $time($row['created_at']) ?></dd>
  <?php if (!empty($row['read_by'])): ?><dt><?= $t('Read by') ?></dt><dd><?= $e($row['read_by']) ?> <small class="muted"><?= $time($row['read_at']) ?></small></dd><?php endif ?>
  <?php foreach ($d as $k => $v): ?>
    <dt><?= $e(Lou\Plugin\Forms\Names::words((string) $k)) ?></dt><dd class="pre"><?= in_array((string) $k, $yesNo, true) ? ($v !== '' ? $t('yes') : $t('no')) : $e($v) ?></dd>
  <?php endforeach ?>
</dl>
<?php foreach ($extra ?? [] as $html): ?><?= $html ?><?php endforeach ?>
<?php if ($results): ?>
<h2><?= $t('Actions') ?></h2>
<ul>
  <?php foreach ($results as $r): ?>
  <li><?= $r['ok']
      ? match ($r['action']) { 'email' => $t('Email sent'), 'subscribe' => $t('Added to the newsletter'), 'webhook' => $t('Sent to the webhook'), default => $e(Lou\Plugin\Forms\Names::words((string) $r['action'])) . ': ' . $t('ok') }
      : match ($r['action']) { 'email' => $t('Email not sent'), 'subscribe' => $t('Not added to the newsletter'), 'webhook' => $t('Not sent to the webhook'), default => $e(Lou\Plugin\Forms\Names::words((string) $r['action'])) } . ': ' . $e((string) ($r['error'] ?? '')) ?></li>
  <?php endforeach ?>
</ul>
<?php if ($row['status'] === 'partial'): ?><p class="muted"><?= $t('Failed actions can be re-run with <code>php lou retry</code>.') ?></p><?php endif ?>
<?php endif ?>
<div class="actions">
<form method="post" action="<?= $self ?>?r=submission-read" class="inline">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
  <input type="hidden" name="read" value="0">
  <button class="btn" type="submit"><?= $t('Mark as unread') ?></button>
</form>
<?php if ($role === 'admin'): ?>
<form method="post" action="<?= $self ?>?r=delete-submission" class="inline" data-confirm="<?= $t('Delete this submission permanently?') ?>">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
  <button class="btn btn-danger" type="submit"><?= $t('Delete') ?></button>
</form>
<?php endif ?>
</div>
