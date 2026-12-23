<?php
/**
 * How changes are shown on Review and in the history. Include it as: $show = require __DIR__ . '/_changes.php'; with $e, $t, $self
 * and $pictures (whether a picture still exists, by its address) set. Returns ['diff' => a unified diff, 'blocks' => a list of changes].
 */
/** @var callable $e */
/** @var Lou\Admin\I18n $t */

/** A picture with its name; only the name once the file is gone. */
$image = static fn (string $src): string => ($pictures($src) ? '<img class="thumb" src="' . $self . '?r=media-file&amp;src=' . $e(rawurlencode($src)) . '" alt="" loading="lazy"> ' : '')
    . '<small class="muted">' . $e(basename($src)) . '</small>';

/** A unified diff as coloured lines (hunk headers, additions, removals). */
$diffPre = static function (string $diff) use ($e): void { ?>
  <pre class="diff-lines"><?php foreach (explode("\n", rtrim($diff, "\n")) as $line):
    $c = match ($line[0] ?? ' ') { '+' => 'add', '-' => 'del', '@' => 'hunk', default => '' };
    ?><span class="<?= $c ?>"><?= $e($line) ?></span><?php endforeach ?></pre>
<?php };

/** One changed field: old → new, or a word diff for long text. */
$field = static function (array $f) use ($e, $t, $image): void { ?>
  <li><span class="field-name"><?= $e($f['name']) ?></span>
    <span class="field-value"><?php if (!empty($f['image'])): ?><span class="image-change"><?= $f['old'] !== null ? $image($f['old']) : '' ?><?php
        if ($f['new'] !== null): ?><?= $f['old'] !== null ? ' <span aria-label="' . $t('replaced by') . '">→</span> ' : '' ?><?= $image($f['new']) ?><?php
        else: ?> <small class="muted"><?= $t('(removed)') ?></small><?php endif ?></span><?php
      elseif ($f['diff']):
        foreach ($f['diff'] as [$op, $text]): ?><?= match ($op) { '-' => '<del>' . $e($text) . '</del>', '+' => '<ins>' . $e($text) . '</ins>', default => $e($text) } ?><?php endforeach;
      elseif ($f['old'] === null): ?><ins><?= $e($f['new']) ?></ins><?php
      elseif ($f['new'] === null): ?><del><?= $e($f['old']) ?></del> <small class="muted"><?= $t('(removed)') ?></small><?php
      else: ?><del><?= $e($f['old']) ?></del> → <ins><?= $e($f['new']) ?></ins><?php endif ?></span></li>
<?php };

/**
 * The changes, one block per page, entry or other thing.
 * @param list<array> $blocks ChangeList::blocks()
 * @param array<string, string> $diffs file => unified diff
 * @param \Closure(array): void $actions prints a block's buttons
 * @param array<string, array<string, true>> $by file => who submitted it
 */
return ['diff' => $diffPre, 'blocks' => static function (array $blocks, array $diffs, \Closure $actions, array $by = []) use ($e, $t, $field, $diffPre, $image): void { ?>
  <div class="card change-blocks">
  <?php foreach ($blocks as $b):
      $from = [];
      foreach ($b['files'] as $file) {
          $from += $by[$file] ?? [];
      } ?>
    <section class="change">
      <div class="change-head">
        <h3><?= $e($b['title']) ?></h3>
        <span class="badge badge-muted"><?= $e($b['badge']) ?></span>
        <?php if ($b['kind'] !== 'changed'): ?><span class="badge<?= $b['kind'] === 'deleted' ? ' badge-warn' : '' ?>"><?= $b['kind'] === 'added' ? $t('new') : $t('removed') ?></span><?php endif ?>
        <?php if ($from): ?><small class="muted"><?= $t('by {name}', ['name' => implode(', ', array_keys($from))]) ?></small><?php endif ?>
        <span class="change-actions">
          <?php $actions($b) ?>
        </span>
      </div>
      <?php foreach ($b['notes'] as $note): ?><p class="change-note muted"><?= $e($note) ?></p><?php endforeach ?>
      <?php if ($b['images']): ?>
        <p class="image-change"><?php foreach (array_slice($b['images'], 0, 8) as $src): ?><?= $image('/' . $src) ?> <?php endforeach ?><?php if (count($b['images']) > 8): ?><small class="muted"><?= $t('and {n} more', ['n' => count($b['images']) - 8]) ?></small><?php endif ?></p>
      <?php endif ?>
      <?php if ($b['fields']): ?>
        <ul class="fields"><?php foreach ($b['fields'] as $f) $field($f) ?></ul>
        <?php if ($b['rest']): ?>
          <details class="fold fold-small change-more">
            <summary><?= $t('Show {n} more', ['n' => count($b['rest'])]) ?></summary>
            <ul class="fields"><?php foreach ($b['rest'] as $f) $field($f) ?></ul>
          </details>
        <?php endif ?>
      <?php elseif ($b['kind'] === 'changed' && !$b['notes'] && !$b['images'] && !array_filter(array_column($b['items'], 'lines')) && $b['page'] !== null): ?>
        <p class="change-note muted"><?= $t('Saved again, but nothing visitors see has changed.') ?></p>
      <?php endif ?>
      <?php foreach ($b['items'] as $it): if (!$it['lines']) continue;
        [$added, $removed] = $it['lines'];
        $note = match (true) {
            $it['kind'] === 'added' || !$removed => $t('{lines} added', ['lines' => $t->plain('{n} line|{n} lines', ['n' => $added])]),
            $it['kind'] === 'deleted' || !$added => $t('{lines} removed', ['lines' => $t->plain('{n} line|{n} lines', ['n' => $removed])]),
            default => $t('{added} added, {removed} removed', ['added' => $t->plain('{n} line|{n} lines', ['n' => $added]), 'removed' => (int) $removed]),
        }; ?>
        <?php if (isset($diffs[$it['path']])): ?>
          <details class="fold fold-small change-diff">
            <summary title="<?= $t('Show the changed lines') ?>"><?= $note ?></summary>
            <?php $diffPre($diffs[$it['path']]) ?>
          </details>
        <?php else: ?>
          <p class="change-note muted"><?= $note ?></p>
        <?php endif ?>
      <?php endforeach ?>
    </section>
  <?php endforeach ?>
  </div>
<?php }];
