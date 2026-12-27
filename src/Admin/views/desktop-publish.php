<?php
/**
 * Lou Desktop's Publish page, in the place of Review: one person, so a draft and a review step mean nothing there. Left:
 * what changed since the last publish (their own changes, and what an assistant or an upload sent), right: where it goes.
 * One button publishes it all; a plugin adds the places (Registry::publishPlaces()).
 * @var callable $e
 * @var Lou\Admin\I18n $t
 */
use Lou\Content\ChangeGroups;
use Lou\Content\ChangeList;

$ico = static fn (string $d): string => '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
$new = $ico('M14 5h5v5M19 5l-8 8M17 14v5H5V7h5');
$undo = $ico('M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3');
$problems = $open ? $problems : [];
$conflicts = $open ? $conflicts : [];
$changesN = static fn (int $n): string => $t->plain('{n} change|{n} changes', ['n' => $n]);
$show = require __DIR__ . '/_changes.php';

// who sent each change that is not from this draft
$by = [];
foreach ($open ? $meta['submissions'] : [] as $sub) {
    foreach ($sub['files'] as $f) {
        $by[$f][$who($sub['by'])] = true;
    }
}

/** A button that opens the site with every change in a new tab, at one address. */
$preview = static function (string $path, string $label, string $class) use ($e, $self, $csrf, $new): void { ?>
            <form method="post" action="<?= $self ?>?r=draft-preview" class="inline" target="_blank" data-no-busy>
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="path" value="<?= $e($path) ?>">
              <button class="<?= $class ?>" type="submit"><?= $new ?> <?= $label ?></button>
            </form>
<?php };

/** Undo of some files: 'revert' (this draft) or 'staging-revert' (what was sent). @param list<string> $files */
$undoForm = static function (string $route, array $files, string $title, string $label, string $class) use ($e, $t, $self, $csrf): void { ?>
          <form method="post" action="<?= $self ?>?r=<?= $route ?>" class="inline" data-confirm="<?= $t('Undo your change to {label}?', ['label' => $title]) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <?php foreach ($files as $file): ?><input type="hidden" name="files[]" value="<?= $e($file) ?>"><?php endforeach ?>
            <button class="<?= $class ?>" type="submit"><?= $label ?></button>
          </form>
<?php };

/** Preview, Edit and Undo of a change. @param array<string, string> $paths file => the page's address */
$actions = static fn (string $route, array $paths): \Closure => static function (array $b) use ($route, $paths, $e, $t, $self, $undo, $preview, $undoForm): void {
    $path = null;
    foreach ($b['files'] as $file) {
        $path ??= $paths[$file] ?? null;
    }
    if ($path !== null) {
        $preview($path, $t('Preview'), 'btn btn-quiet');
    }
    if ($b['page'] !== null): $inForm = $path === null && str_contains($b['page']['id'], '/'); [$c, $id] = explode('/', $b['page']['id'] . '/'); ?>
          <a class="btn btn-quiet" href="<?= $self ?>?r=<?= $inForm ? 'entry&amp;collection=' . $e(rawurlencode($c)) . '&amp;id=' . $e(rawurlencode($id)) : 'edit&amp;page=' . $e(rawurlencode($b['page']['id'])) ?>&amp;lang=<?= $e($b['page']['lang']) ?>"><?= $t('Edit') ?></a>
    <?php endif;
    $undoForm($route, $b['files'], $b['title'], $undo . ' ' . $t('Undo'), 'btn btn-quiet');
};

/** Code diffs of the given files, folded. */
$diffList = static function (array $list, array $diffs, string $route) use ($e, $t, $show, $undoForm): void {
    foreach ($list as $it):
        if (!isset($diffs[$it['path']])) continue; ?>
        <details class="diff">
          <summary><code><?= $e($it['path']) ?></code> <span class="badge<?= $it['kind'] === 'deleted' ? ' badge-warn' : '' ?>"><?= $t($it['kind']) ?></span></summary>
          <?php $show['diff']($diffs[$it['path']]) ?>
          <?php $undoForm($route, [$it['path']], $it['label'], $t('Undo just this file'), 'btn btn-link') ?>
        </details>
    <?php endforeach;
};
?>
<h1><?= $t('Publish') ?></h1>
<?php require __DIR__ . '/_deprecations.php' ?>
<div class="review-cols with-places">
  <div class="review-main">
    <section id="draft">
    <?php if ($count === 0): ?>
      <div class="empty review-empty">
        <p><strong><?= $t('No new changes') ?></strong></p>
        <p class="muted"><?= $t('Changes you make to the site are listed here until you publish them.') ?></p>
        <p><a class="btn" href="<?= $self ?>?r=pages"><?= $t('Edit pages') ?></a></p>
      </div>
    <?php else: ?>
      <div class="fold-head">
        <h2><?= $e($changesN($count)) ?></h2>
        <div class="actions">
          <?php if (!$problems) { $preview('/', $t('Preview the whole site'), 'btn'); } ?>
          <form method="post" action="<?= $self ?>?r=revert" class="inline" data-confirm="<?= $t('Undo all changes since the last publish?') ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <button class="btn btn-danger" type="submit"><?= $t('Undo all changes') ?></button>
          </form>
        </div>
      </div>
      <?php if ($problems): ?>
      <div class="alert alert-error"><strong><?= $t('This can\'t be published yet.') ?></strong> <?= $t('Undo the change that causes it, or ask whoever made it to fix it:') ?>
        <ul><?php foreach ($problems as $p): ?><li class="pre"><?= $e($p) ?></li><?php endforeach ?></ul></div>
      <?php endif ?>
      <?php if ($conflicts): ?>
      <div class="alert alert-error"><strong><?= $t('Some of this was also changed on the live site since') ?></strong> <?= $t('(for example by restoring a backup):') ?>
        <?= $e(implode(', ', array_map(static fn (string $c): string => ChangeList::label($c, null, $t->plain(...)), $conflicts))) ?>.
        <?= $t('Publishing with “Overwrite” replaces the live version with the one here.') ?></div>
      <?php endif ?>
      <?php if ($mine) { $show['blocks']($mine['blocks'], $mine['diffs'], $actions('revert', $mine['paths'])); } ?>
      <?php if ($open): ?>
      <?php if ($meta['submissions']): ?>
      <ul class="notes" id="staging">
        <?php foreach ($meta['submissions'] as $sub): ?>
        <li><strong><?= $e($who($sub['by'])) ?></strong> <small class="muted"><?= $time($sub['at']) ?></small>
          <?php if ($sub['summary'] !== ''): ?><span class="note pre"><?= $e($sub['summary']) ?></span><?php endif ?></li>
        <?php endforeach ?>
      </ul>
      <?php endif ?>
      <?php $show['blocks']($blocks, $diffs, $actions('staging-revert', $paths), $by) ?>
      <?php endif ?>
      <details class="fold fold-small tech">
        <summary><?= $t('Files and code changes') ?> <small class="muted"><?= $t('for developers') ?></small></summary>
        <?php if ($mine) { $diffList($mine['items'], $mine['diffs'], 'revert'); } ?>
        <?php if ($open) { $diffList($items, $diffs, 'staging-revert'); } ?>
      </details>
    <?php endif ?>
    </section>
  </div>

  <aside class="review-side">
    <?php // the card's fields belong to this form by its id, so a place can have small forms of its own (a form can't hold another) ?>
    <form id="publish-form" method="post" action="<?= $self ?>?r=publish" hidden>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <?php if ($mine): ?><input type="hidden" name="draft" value="1"><input type="hidden" name="draft_rev" value="<?= $e($mine['rev']) ?>"><?php endif ?>
      <?php if ($open): ?><input type="hidden" name="rev" value="<?= $e($meta['rev']) ?>"><?php endif ?>
    </form>
    <section class="card stack">
      <h2><?= $places !== null ? $t('Put it online') : $t('Ready to publish?') ?></h2>
      <?php if ($mine): ?>
      <label><?= $t('What did you change?') ?>
        <textarea name="summary" rows="2" maxlength="2000" form="publish-form"></textarea>
        <small class="muted"><?= $t('Optional. It names this publish in the history.') ?></small></label>
      <?php endif ?>
      <?php if ($conflicts): ?><label class="check"><input type="checkbox" name="force" value="1" form="publish-form"> <?= $t('Overwrite') ?></label><?php endif ?>
      <?php if ($places !== null): ?>
      <?= $places /* the plugin's own escaped HTML (Registry::publishPlaces()) */ ?>
      <?php else: ?>
      <button class="btn btn-primary" type="submit" form="publish-form"<?= $ready ? '' : ' disabled' ?>><?= $count > 0 ? $t('Publish {changes}', ['changes' => $changesN($count)]) : $t('Publish') ?></button>
      <p class="muted"><?= $t('A backup is made first, and you can undo a publish under {!history}.', ['history' => '<a href="' . $self . '?r=history">' . $t('History') . '</a>']) ?></p>
      <?php endif ?>
    </section>
    <?php if ($customCode && $count > 0): ?><p class="muted"><?= $t('Previews don\'t include the custom code (analytics, tracking). It only runs on the live site.') ?></p><?php endif ?>
  </aside>
</div>
