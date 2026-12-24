<?php
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
/** @var Lou\Content\Fields $schema */
$thumb = static fn (string $src): string => (str_starts_with($src, '/') ? $assets : '') . $src;
$render = require __DIR__ . '/_field.php';
?>
<p class="back-link"><a href="<?= $self ?>?r=pages">← <?= $t('Pages') ?></a></p>
<div class="page-head">
  <h1><?= $e($pageTitle) ?></h1>
  <div class="page-actions"><a class="btn" href="<?= $self ?>?r=edit&amp;page=<?= $e($pageId) ?>&amp;lang=<?= $e($lang) ?>"><?= $t('Edit on the page') ?></a></div>
</div>
<?php require __DIR__ . '/_presence.php' ?>

<form method="post" action="<?= $self ?>?r=page-fields" enctype="multipart/form-data" class="entry-form" data-unsaved autocomplete="off">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="page" value="<?= $e($pageId) ?>">
  <input type="hidden" name="lang" value="<?= $e($lang) ?>">
  <div class="entry-cols is-single">
    <div class="card entry-main">
      <?php if (count($languages) > 1): ?>
      <nav class="lang-switch" aria-label="<?= $t('Language') ?>">
        <?php foreach ($languages as $l): ?>
        <a href="<?= $self ?>?r=page-fields&amp;page=<?= $e($pageId) ?>&amp;lang=<?= $e($l) ?>"<?= $l === $lang ? ' aria-current="page"' : '' ?>><span lang="<?= $e($l) ?>"><?= $e(Lou\Support\Languages::native($l)) ?></span></a>
        <?php endforeach ?>
      </nav>
      <?php endif ?>
      <div class="stack">
        <p class="muted"><?= $t('Every field of this page in one place, including the ones that have no visible spot on the page.') ?></p>
        <?php foreach ($schema->defs as $name => $def): ?>
          <?= $render($def, $name, $fields[$name] ?? null, "f[$name]", $name) ?>
        <?php endforeach ?>
        <details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
          <p class="muted"><?= $t('The fields come from {!file}. Your assistant can add or change them.', ['file' => '<code>site/fields/' . $e($template) . '.json</code>']) ?></p>
        </details>
      </div>
    </div>
  </div>
  <?php $saveLabel = $t('Save'); require __DIR__ . '/_save-bar.php' ?>
</form>
