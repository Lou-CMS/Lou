<?php
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
/** @var Lou\Content\Collection $collection */
use Lou\Support\Languages;

$cid = $collection->id;
$live = rtrim((string) ($baseUrl ?? ''), '/');
$thumb = static fn (string $src): string => (str_starts_with($src, '/') ? $assets : '') . $src;

$render = require __DIR__ . '/_field.php';
$merged = array_replace($fields, $shared['fields'] ?? []);
$title = (string) ($data['title'] ?? '');
// short facts about the entry (its date, a choice, a switch) go in the side column; texts and pictures in the main one
$aside = array_filter($collection->fields->defs, static fn (array $d): bool => in_array($d['type'], ['date', 'datetime', 'boolean', 'number', 'select', 'entry'], true));
$ordered = ltrim($collection->sort, '-') === 'order';
$hasDetails = $aside !== [] || $terms !== [] || $ordered;
$own = in_array($ownVisibility, ['live', 'unlisted', 'hidden'], true) ? $ownVisibility : 'live';
$vis = $visibility;
?>
<p class="back-link"><a href="<?= $self ?>?r=entries&amp;collection=<?= $e($cid) ?>&amp;lang=<?= $e($lang) ?>">← <?= $e($collectionLabel) ?></a></p>
<div class="page-head">
  <h1><?= $id === '' ? $t('New: {type}', ['type' => $singular]) : $e($title !== '' ? $title : $id) ?></h1>
  <?php if ($id !== ''): ?>
  <div class="page-actions">
    <?php if ($url !== null): ?><a class="btn" href="<?= $self ?>?r=edit&amp;page=<?= $e("$cid/$id") ?>&amp;lang=<?= $e($lang) ?>"><?= $t('Edit on the page') ?></a><?php endif ?>
    <details class="more" data-popup>
      <summary class="btn" aria-label="<?= $t('More actions') ?>" title="<?= $t('More actions') ?>"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h.01M12 12h.01M19 12h.01"/></svg></summary>
      <div class="more-menu">
        <?php if ($url !== null && $published && $vis !== 'hidden' && in_array($lang, $existing, true)): ?>
        <a href="<?= $e($live . $url) ?>" target="_blank" rel="noopener"><?= $t('View on the site') ?></a>
        <?php endif ?>
        <form method="post" action="<?= $self ?>?r=entry-duplicate"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="collection" value="<?= $e($cid) ?>"><input type="hidden" name="id" value="<?= $e($id) ?>"><button type="submit"><?= $t('Duplicate') ?></button></form>
        <form method="post" action="<?= $self ?>?r=entry-delete"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="collection" value="<?= $e($cid) ?>"><input type="hidden" name="id" value="<?= $e($id) ?>"><button class="is-danger" type="submit" data-confirm="<?= $t('Delete “{title}” in every language? It disappears from the site when your changes are published.', ['title' => $title]) ?>"><?= $t('Delete…') ?></button></form>
      </div>
    </details>
  </div>
  <?php endif ?>
</div>
<?php require __DIR__ . '/_presence.php' ?>

<?php if ($id !== ''): // its buttons are in the Status card, inside the entry's own form ?>
<form id="visibility-form" method="post" action="<?= $self ?>?r=visibility" hidden><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $e("$cid/$id") ?>"><input type="hidden" name="back" value="entry"><input type="hidden" name="collection" value="<?= $e($cid) ?>"><input type="hidden" name="page" value="<?= $e($id) ?>"><input type="hidden" name="lang" value="<?= $e($lang) ?>"></form>
<?php endif ?>

<form method="post" action="<?= $self ?>?r=entry" enctype="multipart/form-data" class="entry-form" data-unsaved autocomplete="off">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="collection" value="<?= $e($cid) ?>">
  <input type="hidden" name="id" value="<?= $e($id) ?>">
  <input type="hidden" name="lang" value="<?= $e($lang) ?>">
  <div class="entry-cols<?= $id === '' && !$hasDetails ? ' is-single' : '' ?>">
    <div class="card entry-main">
      <?php if (count($languages) > 1 && $id !== ''): ?>
      <nav class="lang-switch" aria-label="<?= $t('Language') ?>">
        <?php foreach ($languages as $l): $has = in_array($l, $existing, true); ?>
        <a href="<?= $self ?>?r=entry&amp;collection=<?= $e($cid) ?>&amp;id=<?= $e($id) ?>&amp;lang=<?= $e($l) ?>"<?= $l === $lang ? ' aria-current="page"' : '' ?><?= $has ? '' : ' title="' . $t('Not translated yet') . '"' ?>><span lang="<?= $e($l) ?>"><?= $e(Languages::native($l)) ?></span><?= $has ? '' : ' <span aria-hidden="true">+</span><span class="visually-hidden">' . $t('Not translated yet') . '</span>' ?></a>
        <?php endforeach ?>
      </nav>
      <?php endif ?>
      <div class="stack">
        <?php if ($copiedFrom !== null): ?>
        <div class="alert"><strong><?= $t('This entry has no {lang} version yet.', ['lang' => Languages::native($lang)]) ?></strong> <?= $t('The form starts with the {from} text: translate it and save to add this language.', ['from' => Languages::native($copiedFrom)]) ?></div>
        <?php elseif (count($languages) > 1 && $id === ''): ?>
        <p class="muted"><?= $t('You are writing the {lang} version. Other languages can be added after saving.', ['lang' => Languages::native($lang)]) ?></p>
        <?php endif ?>
        <label class="title-field"><span class="field-label"><?= $t('Title') ?> <span class="req" title="<?= $t('required') ?>">*</span></span><input name="title" value="<?= $e($title) ?>" required maxlength="200"></label>

        <?php foreach (array_diff_key($collection->fields->defs, $aside) as $name => $def): ?>
          <?= $render($def, $name, $merged[$name] ?? null, "f[$name]", $name) ?>
        <?php endforeach ?>

        <details class="fold"><summary><?= $t('Web address and search engines') ?><?php if ($url !== null): ?> <small class="muted"><?= $e($url) ?></small><?php endif ?></summary>
          <div class="stack">
            <?php if ($canSlug): ?>
              <label><?= $t('Web address (slug)') ?> <input name="slug" value="<?= $e((string) ($data['slug'] ?? '')) ?>" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="<?= $t('made from the title') ?>"></label>
            <?php endif ?>
            <label><?= $t('Search engine description') ?> <textarea name="description" rows="2" maxlength="500"><?= $e((string) ($data['description'] ?? '')) ?></textarea></label>
            <label><?= $t('Search engine title') ?> <input name="seo_title" value="<?= $e((string) ($data['seo_title'] ?? '')) ?>" maxlength="200"></label>
            <label class="check"><input type="checkbox" name="noindex" value="1"<?= !empty($data['noindex']) ? ' checked' : '' ?>> <?= $t('Hide from search engines') ?></label>
            <?php if ($id !== ''): ?><p class="muted small">id: <code><?= $e($id) ?></code></p><?php endif ?>
          </div>
        </details>
      </div>
    </div>

    <?php if ($id !== ''): ?>
    <section class="card entry-status">
      <h2><?= $t('Status') ?></h2>
      <div class="status-row">
        <?php if ($vis !== 'live'): require __DIR__ . '/_visibility-badge.php'; elseif (!$published): ?><span class="badge badge-muted"><?= $t('Not published yet') ?></span><?php else: ?><span class="badge"><?= $t('Live') ?></span><?php endif ?>
        <?php if ($own === 'hidden'): ?>
        <button class="link" type="submit" form="visibility-form" name="visibility" value="live"><?= $t('Show on the site') ?></button>
        <?php elseif ($vis !== 'hidden'): ?>
        <?php if ($own === 'unlisted'): ?><button class="link" type="submit" form="visibility-form" name="visibility" value="live"><?= $t('List it again') ?></button><?php endif ?>
        <button class="link" type="submit" form="visibility-form" name="visibility" value="hidden" title="<?= $t('Takes it off the site but keeps it here, so it can be shown again with one click.') ?>"><?= $t('Hide') ?></button>
        <?php endif ?>
      </div>
      <?php if ($published && $lastPublish !== null): ?><p class="muted small"><?= $t('Published {!time} by {name}', ['time' => $time((string) ($lastPublish['live_at'] ?? $lastPublish['at'])), 'name' => $who((string) $lastPublish['by'])]) ?></p><?php endif ?>
      <?php if ($changed): ?><p class="small"><a href="<?= $self ?>?r=review"><?= $published ? $t('Changed in your draft') : $t('In your draft') ?></a></p><?php endif ?>
    </section>
    <?php endif ?>

    <?php if ($hasDetails): $oneNote = count($languages) > 1 && array_diff_key($aside, array_flip($collection->fields->sharedNames())) === []; ?>
    <section class="card stack entry-details<?= $oneNote ? ' one-note' : '' ?>">
      <h2><?= $t('Details') ?></h2>
      <?php foreach ($aside as $name => $def): ?>
        <?= $render($def, $name, $merged[$name] ?? null, "f[$name]", $name) ?>
      <?php endforeach ?>
      <?php foreach ($terms as $tid => $tx): $picked = $shared['terms'][$tid] ?? $data['terms'][$tid] ?? []; ?>
        <fieldset class="choices"><legend><?= $e($tx['label']) ?> <small class="muted shared-note"><?= $t('the same in every language') ?></small></legend>
          <?php foreach ($tx['terms'] as $tm): ?>
            <label class="check"><input type="checkbox" name="terms[<?= $e($tid) ?>][]" value="<?= $e($tm->id) ?>"<?= in_array($tm->id, (array) $picked, true) ? ' checked' : '' ?>> <?= $e($tm->name) ?></label>
          <?php endforeach ?>
          <?php if ($tx['terms'] === []): ?><p class="muted"><?= $t('No terms yet.') ?></p><?php endif ?>
          <a class="small" href="<?= $self ?>?r=terms&amp;taxonomy=<?= $e($tid) ?>&amp;collection=<?= $e($cid) ?>"><?= $t('Manage {name}', ['name' => $tx['label']]) ?></a>
        </fieldset>
      <?php endforeach ?>
      <?php if ($ordered): ?>
        <label><?= $t('Position in the list') ?> <input type="number" name="order" value="<?= $e((string) ($shared['order'] ?? $data['order'] ?? '')) ?>"><small class="muted"><?= $t('Lower numbers come first.') ?></small></label>
      <?php endif ?>
      <?php if ($oneNote): ?><p class="muted small"><?= $t('Same in every language') ?></p><?php endif ?>
    </section>
    <?php endif ?>
  </div>
  <?php $saveLabel = $id === '' ? $t('Create') : $t('Save'); require __DIR__ . '/_save-bar.php' ?>
</form>
