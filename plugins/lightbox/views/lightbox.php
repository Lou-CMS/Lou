<?php
/** The Lightbox page: how the picture viewer looks (Lou\Plugin\Lightbox\AdminPages). */
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
/** @var Lou\Plugin\Lightbox\Options $options */
/** @var ?array{values: array<string, bool|string>, drafted: bool, staged: bool} $draft null: saving goes live at once (Lou up to 0.15.1) */
/** @var list<string> $usage */
use Lou\Admin\CopyField;

$checked = static fn (bool $on): string => $on ? ' checked' : '';
$backgrounds = [
    'dark'  => [$t('Dark'), $t('Suits most photos.')],
    'light' => [$t('Light'), $t('Suits products and drawings on white.')],
    'auto'  => [$t('Like the visitor’s device'), $t('Dark or light, as their phone or computer is set.')],
];
?>
<div class="page-head"><h1><?= $t('Lightbox') ?></h1></div>
<p class="lead"><?= $t('A click on a picture opens it full screen. Visitors swipe, drag or use the arrows to see the next one.') ?></p>

<?php if (!$usage): ?>
<div class="notice">
  <p><?= $t('No page uses the lightbox yet. Ask your assistant to set it up:') ?></p>
  <?= CopyField::prose('lightbox-prompt', $t->plain('Make the pictures of the site’s galleries open full screen with the Lightbox plugin. describe_site explains how to use it in the templates.'), $t('Prompt for your assistant'), $t('Copy')) ?>
</div>
<?php endif ?>

<?php if ($draft && $draft['staged']): ?>
<div class="alert"><?= $t('A change to the plugin settings is waiting for review.') ?> <a href="<?= $self ?>?r=review#staging"><?= $t('Go to Review') ?></a></div>
<?php endif ?>
<?php if ($draft && $draft['drafted']): ?>
<div class="alert"><?= $t('Your draft changes the plugin settings. Open the preview on the Review page to see them, then publish them.') ?> <a href="<?= $self ?>?r=review#draft"><?= $t('Go to Review') ?></a></div>
<?php endif ?>
<form method="post" action="<?= $self ?>?r=lightbox" class="card stack">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <fieldset class="plain"><legend><?= $t('Background') ?></legend>
    <ul class="choices">
      <?php foreach ($backgrounds as $value => [$label, $hint]): ?>
      <li><label class="choice"><input type="radio" name="background" value="<?= $e($value) ?>"<?= $checked($options->background === $value) ?>>
        <span><?= $label ?><br><small class="muted"><?= $hint ?></small></span></label></li>
      <?php endforeach ?>
    </ul>
  </fieldset>
  <fieldset class="plain"><legend><?= $t('In the viewer') ?></legend>
    <ul class="choices">
      <li><label class="choice"><input type="checkbox" name="counter" value="1"<?= $checked($options->counter) ?>>
        <span><?= $t('Show which picture this is, such as 3 / 12') ?></span></label></li>
      <li><label class="choice"><input type="checkbox" name="captions" value="1"<?= $checked($options->captions) ?>>
        <span><?= $t('Show the picture’s description under it') ?><br><small class="muted"><?= $t('The description you give a picture when you add it.') ?></small></span></label></li>
      <li><label class="choice"><input type="checkbox" name="loop" value="1"<?= $checked($options->loop) ?>>
        <span><?= $t('After the last picture, start again from the first') ?></span></label></li>
      <li><label class="choice"><input type="checkbox" name="slide" value="1"<?= $checked($options->slide) ?>>
        <span><?= $t('Slide to the next picture with the arrows too') ?><br><small class="muted"><?= $t('Off: the arrow buttons and arrow keys show the next picture at once. A swipe always slides.') ?></small></span></label></li>
    </ul>
  </fieldset>
  <p class="muted"><?= $draft ? $t('Saving puts the changes in your draft. Nothing changes on the live site until they are published on the Review page.') : $t('Saving rebuilds the live site straight away.') ?></p>
  <p><button class="btn btn-primary" type="submit"><?= $t('Save') ?></button></p>
</form>

<details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
  <ul>
    <?php if ($draft): ?><li><?= $t('Stored in <code>site/plugin-options.json</code>. AI assistants can change these settings too. Their changes go through Review like yours.') ?></li><?php endif ?>
    <?php if ($usage): ?><li><?= $t('Used in: {files}', ['files' => implode(', ', $usage)]) ?></li><?php endif ?>
    <li><?= $t('Only pages with such pictures load the script and its styles. Without JavaScript a click opens the picture file.') ?></li>
    <li><?= $t('For the site’s own colours, set <code>--lightbox-bg</code> and <code>--lightbox-text</code> on <code>:root</code> (Theme → Custom CSS). They win over the background chosen here.') ?></li>
    <li><?= $t('Button names come from the site’s texts <code>lightbox.close</code>, <code>lightbox.prev</code>, <code>lightbox.next</code>, <code>lightbox.label</code> and <code>lightbox.open</code>. English, Hungarian and German are built in.') ?></li>
  </ul>
</details>
