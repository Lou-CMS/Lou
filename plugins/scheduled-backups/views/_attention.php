<?php /** Dashboard → Needs a look. @var bool $failed @var bool $late @var list<string> $names */ ?>
<span><?= $failed ? $t('The last scheduled backup failed.') : ($late ? $t('A scheduled backup is late: nothing has started it.') : $t('Backups are not arriving at: {places}', ['places' => implode(', ', $names)])) ?></span> <a href="<?= $self ?>?r=scheduled-backups"><?= $t('Take a look') ?></a>
