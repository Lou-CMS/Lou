<?php
/**
 * The bar at the bottom of a form with data-unsaved (admin.js): Save, and once something has changed, a note and Discard.
 * Needs $saveLabel (HTML).
 * @var Lou\Admin\I18n $t
 */
?>
<div class="save-bar">
  <p class="save-state"><strong data-unsaved-only hidden role="status"><i class="state-dot state-dot-warn"></i> <?= $t('Unsaved changes') ?></strong>
    <span class="muted"><?= $t('Saving keeps the changes in your draft. Visitors see them once they are published.') ?></span></p>
  <button class="btn btn-link" type="button" data-discard data-unsaved-only hidden data-confirm="<?= $t('Discard what you changed here since the last save?') ?>"><?= $t('Discard') ?></button>
  <button class="btn btn-primary" type="submit"><?= $saveLabel ?></button>
</div>
