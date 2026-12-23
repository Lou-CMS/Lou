<?php
/**
 * Theme → Options: one group of radio cards per option the theme offers, with colour swatches or a type sample.
 * The samples are SVG attributes, because the admin's CSP allows no inline styles.
 * @var callable $e
 * @var Lou\Admin\I18n $t
 * @var array<string, array{label: array<string, string>|string, help: array<string, string>|string, choices: array<string, array{label: array<string, string>|string, colours: list<string>, font: string}>}> $options
 * @var array<string, string> $chosen
 * @var ?string $error
 * @var bool $drafted
 * @var bool $staged
 */
use Lou\Content\Collection;
?>
<div class="page-head"><h1><?= $t('Theme options') ?></h1></div>

<?php if ($error !== null): ?>
  <div class="alert alert-error" role="alert"><strong><?= $t('The theme\'s options can\'t be read.') ?></strong> <?= $e($error) ?></div>
<?php elseif (!$options): ?>
  <p class="muted"><?= $t('This theme has no options. Its look is changed in its own files, or with {!css}.', ['css' => '<a href="' . $self . '?r=custom-css">' . $t('Custom CSS') . '</a>']) ?></p>
<?php else: ?>
<?php if ($staged): ?>
  <div class="alert"><?= $t('A change to the theme options is waiting for review.') ?> <a href="<?= $self ?>?r=review#staging"><?= $t('Go to Review') ?></a></div>
<?php endif ?>
<?php if ($drafted): ?>
  <div class="alert"><?= $t('Your draft changes the theme options. Open the preview on the Review page to see them, then publish them.') ?> <a href="<?= $self ?>?r=review#draft"><?= $t('Go to Review') ?></a></div>
<?php endif ?>
<form method="post" action="<?= $self ?>?r=theme-options" class="widget settings-section theme-options">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <?php foreach ($options as $id => $o): $help = Collection::in($o['help'], $t->lang); ?>
  <fieldset class="plain">
    <legend><?= $e(Collection::in($o['label'], $t->lang)) ?></legend>
    <?php if ($help !== ''): ?><p class="muted small"><?= $e($help) ?></p><?php endif ?>
    <div class="pick-cards">
      <?php foreach ($o['choices'] as $cid => $c): ?>
      <label class="pick-card">
        <?php if ($c['colours']): $n = count($c['colours']); ?>
        <svg class="pick-sample" viewBox="0 0 <?= $n * 40 ?> 40" preserveAspectRatio="none" aria-hidden="true"><?php foreach ($c['colours'] as $i => $hex): ?><rect x="<?= $i * 40 ?>" width="40" height="40" fill="<?= $e($hex) ?>"/><?php endforeach ?></svg>
        <?php elseif ($c['font'] !== ''): ?>
        <svg class="pick-sample pick-type" viewBox="0 0 120 40" aria-hidden="true"><text x="60" y="29" text-anchor="middle" font-size="26" fill="currentColor" font-family="<?= $e($c['font']) ?>">Aa Gg</text></svg>
        <?php endif ?>
        <span><input type="radio" name="option[<?= $e($id) ?>]" value="<?= $e($cid) ?>"<?= $chosen[$id] === $cid ? ' checked' : '' ?>> <?= $e(Collection::in($c['label'], $t->lang)) ?></span>
      </label>
      <?php endforeach ?>
    </div>
  </fieldset>
  <?php endforeach ?>
  <p class="muted"><?= $t('Saving puts the changes in your draft. Nothing changes on the live site until they are published on the Review page.') ?></p>
  <p><button class="btn btn-primary" type="submit"><?= $t('Save theme options') ?></button></p>
</form>
<?php endif ?>
