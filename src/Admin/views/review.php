<?php
/**
 * Review: draft → staging → live. Plain-language change lists first (with Edit and Undo on each change),
 * the decision beside them; file paths, build warnings and code diffs sit under "Files and code changes".
 * @var callable $e
 * @var Lou\Admin\I18n $t
 */
use Lou\Content\ChangeGroups;
use Lou\Content\ChangeList;

$changesN = static fn (int $n): string => $t->plain('{n} change|{n} changes', ['n' => $n]);
$ico = static fn (string $d): string => '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
$nMine = $mine ? ChangeGroups::count(array_column($mine['items'], 'path')) : 0;
$nStaged = $open ? ChangeGroups::count(array_column($items, 'path')) : 0;

// Who submitted each staged file (a file can be in several submissions).
$by = [];
foreach ($open ? $meta['submissions'] : [] as $sub) {
    foreach ($sub['files'] as $f) {
        $by[$f][$who($sub['by'])] = true;
    }
}

$show = require __DIR__ . '/_changes.php';
$diffPre = $show['diff'];
$views ??= [];
/**
 * Preview, Edit and Undo of a change. $where: 'draft' (Undo = revert in my draft) or 'staging' (Undo = take it off staging).
 * @param array<string, string> $links file => the page's address in the preview (staging) or on the site (draft)
 */
$actions = static fn (string $where, array $links): \Closure => static function (array $b) use ($where, $links, $e, $t, $self, $csrf, $canPublish, $ico): void {
    $link = null;
    foreach ($b['files'] as $file) {
      $link ??= $links[$file] ?? null;
    } ?>
          <?php if ($link !== null && $where === 'staging'): ?>
            <a class="btn btn-quiet" href="<?= $e($link) ?>" target="_blank" rel="noopener"><?= $ico('M14 5h5v5M19 5l-8 8M17 14v5H5V7h5') ?> <?= $t('Preview') ?></a>
          <?php elseif ($link !== null): ?>
            <form method="post" action="<?= $self ?>?r=draft-preview" class="inline" target="_blank" data-no-busy>
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="path" value="<?= $e($link) ?>">
              <button class="btn btn-quiet" type="submit"><?= $ico('M14 5h5v5M19 5l-8 8M17 14v5H5V7h5') ?> <?= $t('Preview') ?></button>
            </form>
          <?php endif ?>
          <?php if ($b['page'] !== null): $inForm = $link === null && str_contains($b['page']['id'], '/'); [$c, $id] = explode('/', $b['page']['id'] . '/'); ?>
            <a class="btn btn-quiet" href="<?= $self ?>?r=<?= $inForm ? 'entry&amp;collection=' . $e(rawurlencode($c)) . '&amp;id=' . $e(rawurlencode($id)) : 'edit&amp;page=' . $e(rawurlencode($b['page']['id'])) ?>&amp;lang=<?= $e($b['page']['lang']) ?>"<?= $where === 'staging' ? ' title="' . $t('Your edit goes into your draft, on top of this change.') . '"' : '' ?>><?= $t('Edit') ?></a>
          <?php endif ?>
          <?php if ($where === 'draft' || $canPublish): ?>
          <form method="post" action="<?= $self ?>?r=<?= $where === 'draft' ? 'revert' : 'staging-revert' ?>" class="inline"
                data-confirm="<?= $where === 'draft' ? $t('Undo your change to {label}?', ['label' => $b['title']]) : $t('Take back the change to {label}, which is waiting for review? It goes back to the live version.', ['label' => $b['title']]) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <?php foreach ($b['files'] as $file): ?><input type="hidden" name="files[]" value="<?= $e($file) ?>"><?php endforeach ?>
            <button class="btn btn-quiet" type="submit"><?= $ico('M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-3') ?> <?= $t('Undo') ?></button>
          </form>
          <?php endif ?>
<?php };

/** Code diffs of the given files, folded. */
$diffList = static function (array $list, array $diffs, string $where) use ($e, $t, $self, $csrf, $diffPre, $canPublish): void {
    foreach ($list as $it):
        if (!isset($diffs[$it['path']])) continue; ?>
      <details class="diff">
        <summary><code><?= $e($it['path']) ?></code> <span class="badge<?= $it['kind'] === 'deleted' ? ' badge-warn' : '' ?>"><?= $t($it['kind']) ?></span></summary>
        <?php $diffPre($diffs[$it['path']]) ?>
        <?php if ($where === 'draft' || $canPublish): ?>
        <form method="post" action="<?= $self ?>?r=<?= $where === 'draft' ? 'revert' : 'staging-revert' ?>" class="inline" data-confirm="<?= $t('Undo your change to {label}?', ['label' => $it['label']]) ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="files[]" value="<?= $e($it['path']) ?>">
          <button class="btn btn-link" type="submit"><?= $t('Undo just this file') ?></button>
        </form>
        <?php endif ?>
      </details>
    <?php endforeach;
};

// one step: my draft goes live together with what already waits, unless something there stops it
$oneStep = $canPublish && (!$open || (!$problems && !$conflicts));
?>
<h1><?= $t('Review and publish') ?></h1>
<?php require __DIR__ . '/_deprecations.php' ?>

<?php if (!$mine && !$open): ?>
  <section class="empty review-empty">
    <p><strong><?= $t('Nothing to review.') ?></strong> <?= $t('Edit a page under {!pages}: your changes are saved to your own draft and show up here, ready to submit.', ['pages' => '<a href="' . $self . '?r=pages">' . $t('Pages') . '</a>']) ?></p>
    <?php if ($unpublished && $canPublish): ?>
      <form method="post" action="<?= $self ?>?r=publish" class="inline">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <button class="btn" type="submit"><?= $t('Rebuild the live site') ?></button> <span class="muted"><?= $t('Redirects or other site changes are not live yet.') ?></span>
      </form>
    <?php endif ?>
  </section>
<?php endif ?>

<?php if ($mine || $open): ?>
<div class="review-cols">
  <div class="review-main">
  <?php if ($mine): ?>
    <section id="draft">
      <div class="fold-head">
        <h2><?= $t('{n} change in your draft|{n} changes in your draft', ['n' => $nMine]) ?></h2>
        <form method="post" action="<?= $self ?>?r=revert" class="inline" data-confirm="<?= $t('Throw away all of your unsubmitted changes?') ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button class="btn btn-danger" type="submit"><?= $t('Discard the whole draft') ?></button>
        </form>
      </div>
      <?php if ($mine['conflicts']): ?><p class="alert alert-error"><?= $t('Meanwhile, someone else submitted changes to some of the same things. You\'ll be asked what to do when you submit.') ?></p><?php endif ?>
      <?php $show['blocks']($mine['blocks'], $mine['diffs'], $actions('draft', $mine['paths'])) ?>
      <details class="fold fold-small tech">
        <summary><?= $t('Files and code changes') ?> <small class="muted"><?= $t('for developers') ?></small></summary>
        <?php $diffList($mine['items'], $mine['diffs'], 'draft') ?>
      </details>
    </section>
  <?php endif ?>
  <?php if ($open): ?>
    <section id="staging">
      <div class="fold-head">
        <h2><?= $t('{n} change waiting for review|{n} changes waiting for review', ['n' => $nStaged]) ?></h2>
        <?php if ($canPublish): ?>
        <form method="post" action="<?= $self ?>?r=reject" class="inline" data-confirm="<?= $t('Throw away all changes waiting for review? Drafts are not affected.') ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button class="btn btn-danger" type="submit"><?= $t('Reject all') ?></button>
        </form>
        <?php endif ?>
      </div>
    <?php if ($meta['submissions']): ?>
      <ul class="notes">
        <?php foreach ($meta['submissions'] as $sub): ?>
          <li><strong><?= $e($who($sub['by'])) ?></strong> <small class="muted"><?= $time($sub['at']) ?></small>
            <?php if ($sub['summary'] !== ''): ?><span class="note pre"><?= $e($sub['summary']) ?></span><?php endif ?></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>

    <?php if ($problems): ?>
      <div class="alert alert-error"><strong><?= $t('This can\'t be published yet.') ?></strong> <?= $t('Undo the change that causes it, or ask whoever made it to fix it:') ?>
        <ul><?php foreach ($problems as $p): ?><li class="pre"><?= $e($p) ?></li><?php endforeach ?></ul></div>
    <?php endif ?>
    <?php if ($conflicts): ?>
      <div class="alert alert-error"><strong><?= $t('Some of this was also changed on the live site since') ?></strong> <?= $t('(for example by restoring a backup):') ?>
        <?= $e(implode(', ', array_map(fn ($c) => ChangeList::label($c, null, $t->plain(...)), $conflicts))) ?>.
        <?= $t('Publishing with “Overwrite” replaces the live version with the one here.') ?></div>
    <?php endif ?>

      <?php $show['blocks']($blocks, $diffs, $actions('staging', $views), $by) ?>
    <?php if ($preview && ($preview['redirects']['moved'] || $preview['redirects']['gone'])): ?>
      <div class="alert"><strong><?= $t('Web addresses that change') ?></strong> <?= $t('(visitors and search engines using the old address are sent on automatically):') ?>
        <ul>
          <?php foreach ($preview['redirects']['moved'] as $m): ?><li><code><?= $e($m['from']) ?></code> → <code><?= $e($m['to']) ?></code></li><?php endforeach ?>
          <?php foreach ($preview['redirects']['gone'] as $g): ?><li><?= ($g['to'] ?? 'home') === 'home'
              ? $t('<code>{from}</code> is removed and sends visitors to the home page', ['from' => $g['from']])
              : $t('<code>{from}</code> is removed and sends visitors to the list it was on', ['from' => $g['from']]) ?></li><?php endforeach ?>
        </ul></div>
    <?php endif ?>
    <?php if ($preview && !empty($preview['hidden_links'])): $hl = $preview['hidden_links']; ?>
      <details class="fold hidden-links"><summary><?= $t('{n} page links to a hidden page|{n} pages link to a hidden page', ['n' => count(array_unique(array_column($hl, 'from')))]) ?></summary>
        <p class="muted"><?= $t('The links still work: they send visitors to the page above the hidden one. Change them if that isn’t what you want.') ?></p>
        <ul><?php foreach ($hl as $l): ?><li><?= $t('{from} ({lang}) links to {to}', ['from' => $l['from_title'], 'lang' => strtoupper($l['from_lang']), 'to' => $l['to_title']]) ?></li><?php endforeach ?></ul>
      </details>
    <?php endif ?>
    <?php if ($preview && !empty($preview['seo'])): ?>
      <details class="fold seo-checks"><summary><?= $t('Search engine suggestions ({n})', ['n' => count($preview['seo'])]) ?></summary>
        <p class="muted"><?= $t('Things that help search engines and social networks show the site well. They don’t stop publishing.') ?></p>
        <ul><?php foreach ($preview['seo'] as $s): ?><li><?= $e($s) ?></li><?php endforeach ?></ul>
      </details>
    <?php endif ?>

      <details class="fold fold-small tech">
        <summary><?= $t('Files and code changes') ?> <small class="muted"><?= $t('for developers') ?></small></summary>
        <?php if ($preview && $preview['warnings']): ?>
          <h4><?= $t('Build warnings') ?></h4><ul><?php foreach ($preview['warnings'] as $w): ?><li><?= $e($w) ?></li><?php endforeach ?></ul>
        <?php endif ?>
        <?php $diffList($items, $diffs, 'staging') ?>
      </details>
    </section>
  <?php endif ?>
  <?php if ($drafts): ?>
    <p class="muted"><?= $t('Also working on drafts:') ?> <?php foreach ($drafts as $i => $d): ?><?= $i ? ', ' : '' ?><?= $e($who($d['owner'])) ?> (<?= $e($changesN((int) $d['files'])) ?>)<?php endforeach ?>.</p>
  <?php endif ?>
  </div>

  <aside class="review-side">
  <?php if ($mine): ?>
    <form class="card stack" method="post" action="<?= $self ?>?r=<?= $oneStep ? 'publish' : 'submit' ?>">
      <h2><?= $canPublish ? $t('Ready to publish?') : $t('Ready for review?') ?></h2>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="draft" value="1">
      <input type="hidden" name="draft_rev" value="<?= $e($mine['rev']) ?>">
      <?php if ($open): ?><input type="hidden" name="rev" value="<?= $e($meta['rev']) ?>"><?php endif ?>
      <label><?= $t('What did you change?') ?>
        <textarea name="summary" rows="3" maxlength="2000"></textarea>
        <small class="muted"><?= $canPublish ? $t('Optional. It names this publish in the history.') : $t('Optional. The reviewer sees it, and it is kept in the history.') ?></small></label>
      <?php if ($oneStep): ?>
      <button class="btn btn-primary" type="submit"><?= $t('Publish {changes}', ['changes' => $changesN($nMine + $nStaged)]) ?></button>
      <?php if ($open): ?><p class="muted"><?= $t('That includes what is waiting for review.') ?></p><?php endif ?>
      <?php if (empty($desktop)): // Lou Desktop: one person ?>
      <button class="btn" type="submit" formaction="<?= $self ?>?r=submit"><?= $t('Send to someone for review') ?></button>
      <?php endif ?>
      <p class="muted"><?= $t('A backup is made first, and you can undo a publish under {!history}.', ['history' => '<a href="' . $self . '?r=history">' . $t('History') . '</a>']) ?></p>
      <?php else: ?>
      <button class="btn btn-primary" type="submit"><?= $t('Send for review') ?></button>
      <p class="muted"><?= $canPublish ? $t('What is waiting for review can’t be published yet. Settle that first.') : $t('An editor or administrator checks these changes and publishes them. Until then, nothing changes on the live site.') ?></p>
      <?php endif ?>
    </form>
  <?php endif ?>
  <?php if ($open): ?>
    <section class="card stack">
      <h2><?= $t('Waiting for review') ?></h2>
      <?php if ($preview && (int) $preview['rev'] === (int) $meta['rev']): ?>
        <a class="btn" href="<?= $e($preview['url']) ?>" target="_blank" rel="noopener"><?= $ico('M14 5h5v5M19 5l-8 8M17 14v5H5V7h5') ?> <?= $t('Open preview') ?></a>
        <p class="muted"><?= $t('The whole site with these changes, {n} pages. Anyone with the link can view it.', ['n' => $preview['pages']]) ?></p>
      <?php else: ?>
        <form method="post" action="<?= $self ?>?r=review-preview" class="stack">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button class="btn" type="submit"<?= $problems ? ' disabled' : '' ?>><?= $preview ? $t('Update the preview') : $t('Build a preview') ?></button>
          <p class="muted"><?= $problems ? $t('Fix the problems first.') : ($preview ? $t('The preview is older than the latest changes.') : $t('See the whole site with these changes before publishing.')) ?></p>
        </form>
      <?php endif ?>
      <?php if (!$canPublish): ?>
        <p class="muted"><?= $t('An editor or administrator checks these changes and publishes them. Until then, nothing changes on the live site.') ?></p>
      <?php else: ?>
        <form method="post" action="<?= $self ?>?r=publish" class="stack">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="rev" value="<?= $e($meta['rev']) ?>">
          <?php if ($conflicts): ?><label class="check"><input type="checkbox" name="force" value="1"> <?= $t('Overwrite') ?></label><?php endif ?>
          <button class="btn<?= $mine ? '' : ' btn-primary' ?>" type="submit"<?= $problems || !$items ? ' disabled' : '' ?>><?= $mine ? $t('Publish only these') : $t('Publish {changes}', ['changes' => $changesN($nStaged)]) ?></button>
        </form>
        <?php if (!$mine): ?><p class="muted"><?= $t('A backup is made first, and you can undo a publish under {!history}.', ['history' => '<a href="' . $self . '?r=history">' . $t('History') . '</a>']) ?></p><?php endif ?>
      <?php endif ?>
    </section>
  <?php endif ?>
  <?php if ($mine && empty($desktop)): // Lou Desktop: nobody else can open a link to this computer ?>
    <section class="card stack" data-share hidden>
      <h2><?= $t('Show it first') ?></h2>
      <p class="muted"><?= $t('A private link to the site with your changes, for people without an account.') ?></p>
      <button class="btn" type="button" data-share-make><?= $ico('M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1') ?> <span><?= $t('Copy a preview link') ?></span></button>
      <input class="code" readonly hidden data-select data-share-url aria-label="<?= $t('Preview link') ?>">
      <p class="muted" data-share-note role="status"></p>
    </section>
  <?php endif ?>
  <?php if ($customCode): ?><p class="muted"><?= $t('Previews don\'t include the custom code (analytics, tracking). It only runs on the live site.') ?></p><?php endif ?>
  </aside>
</div>
<?php elseif ($drafts): ?>
  <p class="muted"><?= $t('Also working on drafts:') ?> <?php foreach ($drafts as $i => $d): ?><?= $i ? ', ' : '' ?><?= $e($who($d['owner'])) ?> (<?= $e($changesN((int) $d['files'])) ?>)<?php endforeach ?>.</p>
<?php endif ?>
