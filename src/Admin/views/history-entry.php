<?php
/** One publish: what it changed, and going back. @var callable $e @var Lou\Admin\I18n $t */
use Lou\Content\ChangeGroups;
use Lou\Content\History;

$ico = static fn (string $d): string => '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
$show = require __DIR__ . '/_changes.php';
$first = $entry['submissions'][0] ?? null;
$title = $first !== null && $first['summary'] !== '' ? (string) strtok($first['summary'], "\n") : implode(', ', array_slice($titles, 0, 3));
$back = static function (string $route, string $side, string $label, string $ask, string $class, array $files = []) use ($e, $self, $csrf, $entry): void { ?>
  <form method="post" action="<?= $self ?>?r=<?= $route ?>" class="inline" data-confirm="<?= $ask ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="id" value="<?= $e($entry['id']) ?>">
    <input type="hidden" name="side" value="<?= $side ?>">
    <?php foreach ($files as $f): ?><input type="hidden" name="files[]" value="<?= $e($f) ?>"><?php endforeach ?>
    <button class="<?= $class ?>" type="submit"><?= $label ?></button>
  </form>
<?php };
$n = ChangeGroups::count(array_map('strval', array_keys($entry['files'])));
?>
<p class="back-link"><a href="<?= $self ?>?r=history">← <?= $t('History') ?></a></p>
<div class="page-head">
  <h1><?= $e(mb_strimwidth($title, 0, 120, '…')) ?> <?php if ($live): ?><span class="badge"><?= $t('Live now') ?></span><?php endif ?></h1>
  <div class="page-actions">
    <?php if ($undo): $back('history-undo', 'before', $ico('M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3') . ' ' . $t('Undo this publish'), $t('Undo this publish? What it changed goes back to how it was, on the live site too.'), 'btn'); else:
        $back('history-restore', 'after', $t('Bring this version back'), $t('What this publish changed gets the version it had then, in your draft. Nothing is live until you publish.'), 'btn');
        $back('history-restore', 'before', $t('Go back to before this'), $t('What this publish changed goes back to how it was before it, in your draft. Nothing is live until you publish.'), 'btn');
    endif ?>
  </div>
</div>
<p class="lead muted"><?= $t('Published {!time} by {name}', ['time' => $time($entry['at']), 'name' => $who($entry['by'])]) ?>
  <?php if (History::isLive($entry) && isset($entry['live_at']) && strtotime($entry['live_at']) - strtotime($entry['at']) > 60): /* later than its publish: it waited (paused or cancelled) */ ?> · <?= $t('Live since {!time}.', ['time' => $time($entry['live_at'])]) ?><?php endif ?></p>
<?php if (!History::isLive($entry)): ?>
  <div class="notice notice-warn"><strong><?= $t('Not live yet.') ?></strong> <?= $t('The publish was not finished, so the live site doesn\'t show these changes yet. They go live with the next publish or rebuild.') ?></div>
<?php endif ?>
<?php if (count($entry['submissions']) > 1 || ($first !== null && ($who($first['by']) !== $who($entry['by']) || str_contains(trim($first['summary']), "\n")))): ?>
<ul class="notes">
  <?php foreach ($entry['submissions'] as $sub): ?>
  <li><strong><?= $e($who($sub['by'])) ?></strong> <small class="muted"><?= $time($sub['at']) ?></small><?php if ($sub['summary'] !== ''): ?><span class="note pre"><?= $e($sub['summary']) ?></span><?php endif ?></li>
  <?php endforeach ?>
</ul>
<?php endif ?>
<h2><?= $t('{n} change|{n} changes', ['n' => $n]) ?></h2>
<?php $show['blocks']($blocks, $diffs, static function (array $b) use ($back, $t, $ico, $undo, $blocks): void {
    if (count($blocks) > 1) {
        $back('history-restore', 'before', $ico('M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3') . ' ' . $t('Undo just this'), $t('{title} goes back to how it was before this publish, in your draft. Nothing is live until you publish.', ['title' => $b['title']]), 'btn btn-quiet', $b['files']);
    }
}) ?>
<details class="fold fold-small tech">
  <summary><?= $t('Files and code changes') ?> <small class="muted"><?= $t('for developers') ?></small></summary>
  <?php if (isset($entry['build'])): ?><p class="muted"><?= $t('Build') ?> <code><?= $e($entry['build']) ?></code></p><?php endif ?>
  <?php foreach ($diffs as $path => $diff): ?>
  <details class="diff">
    <summary><code><?= $e($path) ?></code> <span class="badge badge-muted"><?= $t($entry['files'][$path]) ?></span>
      <a href="<?= $self ?>?r=history&amp;file=<?= $e(rawurlencode($path)) ?>"><?= $t('file history') ?></a></summary>
    <?php $show['diff']($diff) ?>
    <?php $back('history-restore', 'before', $t('Undo just this file'), $t('{title} goes back to how it was before this publish, in your draft. Nothing is live until you publish.', ['title' => $path]), 'btn btn-link', [$path]) ?>
  </details>
  <?php endforeach ?>
</details>
