<?php /** Dashboard → Needs a look: submissions of the last 7 days that were kept but not sent on. @var int $failed */ ?>
<span><?= $t('{n} form message was not sent on|{n} form messages were not sent on', ['n' => $failed]) ?></span> <a href="<?= $self ?>?r=submissions"><?= $t('See the messages') ?></a>
