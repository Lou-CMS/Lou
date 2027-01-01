<?php
/** Everything that was published, newest first, by day. @var callable $e @var Lou\Admin\I18n $t @var list<array{entry: array, titles: list<string>, live: bool, undo: bool}> $rows */
use Lou\Content\History;

$ico = static fn (string $d): string => '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
// Copies of the site are named before-YYYYMMDD-HHMMSS-xxxxxx (UTC): show the date, keep the name for reference.
$builtAt = static fn (string $name): string => preg_match('/^before-(\d{4})(\d{2})(\d{2})-(\d{2})(\d{2})(\d{2})-/', $name, $m)
    ? $time("$m[1]-$m[2]-$m[3]T$m[4]:$m[5]:$m[6]Z") : '';
$day = null;
?>
<?php if ($file !== ''): ?><p class="back-link"><a href="<?= $self ?>?r=history">← <?= $t('The whole history') ?></a></p><?php endif ?>
<div class="page-head">
  <h1><?= $t('History') ?></h1>
  <?php if (count($rows) > 5): ?>
  <form class="list-search" role="search"><input type="search" data-filter-rows="#history-list" placeholder="<?= $t('Find a change') ?>" aria-label="<?= $t('Find a change') ?>"></form>
  <?php endif ?>
</div>
<?php if (!$enabled): ?><p class="alert alert-error"><?= $t('History is turned off in site/config.json (<code>history</code> is <code>false</code>).') ?></p><?php endif ?>
<p class="lead muted"><?= $file !== '' ? $t('Every publish that changed {!file}.', ['file' => '<code>' . $e($file) . '</code>']) : $t('Everything that was published. You can bring back any earlier version.') ?></p>
<?php if ($rolledBack): ?><div class="notice notice-warn"><strong><?= $t('The live site shows an earlier copy.') ?></strong> <?= $t('Your content has not changed. {!review} to bring the live site up to date again.', ['review' => '<a href="' . $self . '?r=review">' . $t('Publish it') . '</a>']) ?></div><?php endif ?>
<?php if (!$rows): ?><div class="empty"><p><strong><?= $t('No history yet.') ?></strong></p><p class="muted"><?= $t('Every publish shows up here with who changed what, and you can go back to an earlier version.') ?></p><p><a class="btn" href="<?= $self ?>?r=review"><?= $t('Go to Review') ?></a></p></div><?php else: ?>
<div id="history-list" class="history">
  <?php foreach ($rows as ['entry' => $en, 'titles' => $titles, 'live' => $live, 'undo' => $undo]):
      $first = $en['submissions'][0] ?? null;
      $from = $first !== null ? $who($first['by']) : $who($en['by']);
      $names = implode(', ', array_slice($titles, 0, 4)) . (count($titles) > 4 ? ' ' . $t->plain('and {n} more', ['n' => count($titles) - 4]) : '');
      $title = $first !== null && $first['summary'] !== '' ? mb_strimwidth((string) strtok($first['summary'], "\n"), 0, 120, '…') : $names;
      $heading = $time($en['at'], true);
      if (strip_tags($heading) !== $day): ?><?= $day !== null ? '</ul></section>' : '' ?>
  <section class="history-day"><h2><?= $heading ?></h2><ul class="card rows feed">
      <?php $day = strip_tags($heading); endif ?>
    <li data-find="<?= $e(implode(' ', [$title, $names, $from, $who($en['by']), ...array_column($en['submissions'], 'summary')])) ?>"><span class="avatar" aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($from, 0, 1))) ?></span>
      <div><a href="<?= $self ?>?r=history-entry&amp;id=<?= $e($en['id']) ?>"><?= $e($title) ?></a>
        <?php if ($live): ?><span class="badge"><?= $t('Live now') ?></span><?php elseif (!History::isLive($en)): ?><span class="badge badge-warn" title="<?= $t('The publish was not finished, so the live site doesn\'t show these changes yet. They go live with the next publish or rebuild.') ?>"><?= $t('Not live yet') ?></span><?php endif ?>
        <small class="muted"><?= $t('{!time} by {name}', ['time' => $time($en['at']), 'name' => $from]) ?><?= $from !== $who($en['by']) ? ', ' . $t('published by {name}', ['name' => $who($en['by'])]) : '' ?><?= $title !== $names ? ' · ' . $e($names) : '' ?></small></div>
      <?php if ($undo): ?>
      <form method="post" action="<?= $self ?>?r=history-undo" class="inline" data-confirm="<?= $t('Undo this publish? What it changed goes back to how it was, on the live site too.') ?>">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $e($en['id']) ?>"><input type="hidden" name="side" value="before">
        <button class="btn" type="submit"><?= $ico('M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3') ?> <?= $t('Undo this publish') ?></button>
      </form>
      <?php endif ?>
      <details class="more" data-popup>
        <summary class="btn btn-quiet" aria-label="<?= $t('More actions for {title}', ['title' => $title]) ?>"><?= $ico('M5 12h.01M12 12h.01M19 12h.01') ?></summary>
        <div class="more-menu">
          <a href="<?= $self ?>?r=history-entry&amp;id=<?= $e($en['id']) ?>"><?= $t('See changes') ?></a>
          <?php foreach (['before' => [$t('Go back to before this'), $t('What this publish changed goes back to how it was before it, in your draft. Nothing is live until you publish.')],
              'after' => [$t('Bring this version back'), $t('What this publish changed gets the version it had then, in your draft. Nothing is live until you publish.')]] as $side => [$label, $ask]): ?>
          <form method="post" action="<?= $self ?>?r=history-restore" data-confirm="<?= $ask ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $e($en['id']) ?>"><input type="hidden" name="side" value="<?= $side ?>">
            <?php if ($file !== ''): ?><input type="hidden" name="files[]" value="<?= $e($file) ?>"><?php endif ?>
            <button type="submit"><?= $label ?></button>
          </form>
          <?php endforeach ?>
        </div>
      </details></li>
  <?php endforeach ?>
  </ul></section>
</div>
<p class="empty" data-filter-empty hidden><?= $t('No publish matches.') ?></p>
<?php endif ?>
<?php if ($copies): ?>
<details class="fold fold-small" id="copies">
  <summary><?= $t('Earlier copies of the whole site') ?> <small class="muted"><?= $t('{n} kept, for when something looks broken', ['n' => count($copies)]) ?></small></summary>
  <p class="muted"><?= $t('The live site as it was before each publish. Putting a copy back replaces the live site at once. Your content doesn’t change, so the next publish builds the site from it again.') ?></p>
  <table class="table list">
    <thead><tr><th><?= $t('Live until') ?></th><th><span class="sr"><?= $t('Actions') ?></span></th></tr></thead>
    <tbody>
    <?php foreach ($copies as $b): ?>
      <tr><td><?= $builtAt($b) ?> <small class="muted"><code><?= $e(substr($b, 7)) ?></code></small></td><td class="cell-actions">
        <form method="post" action="<?= $self ?>?r=rollback" data-confirm="<?= $t('Put this copy back on the live site?') ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="build" value="<?= $e($b) ?>">
          <button class="btn" type="submit"><?= $t('Put this copy back') ?></button>
        </form></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
</details>
<?php endif ?>
