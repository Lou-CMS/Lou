<?php
/**
 * Templates that still use helpers which moved into a plugin and were removed (Lou\Plugin\Deprecations): on Settings → Plugins,
 * Site health and Review, with a prompt to paste into an assistant.
 * @var list<array{file: string, line: int, old: string, new: string}> $deprecated
 */
?>
<?php if ($deprecated): ?>
  <div class="notice notice-error"><strong><?= $t('The site\'s templates use old form helpers.') ?></strong>
    <?= $t('Lou 0.13 removed them, so the site can\'t be published until they are updated. Ask your assistant to update them: copy this prompt and paste it into the chat.') ?>
    <?= Lou\Admin\CopyField::prose('deprecation-prompt', Lou\Plugin\Deprecations::prompt($deprecated), $t->plain('Prompt for your assistant'), $t->plain('Copy')) ?>
    <details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
      <ul><?php foreach ($deprecated as $d): ?><li><code><?= $e($d['file']) ?>:<?= (int) $d['line'] ?></code> <code><?= $e($d['old']) ?></code> → <code><?= $e($d['new']) ?></code></li><?php endforeach ?></ul>
    </details></div>
<?php endif ?>
