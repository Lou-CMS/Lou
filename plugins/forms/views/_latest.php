<?php
/** Dashboard widget: the latest submissions. @var callable $e @var list<array<string, mixed>> $latest @var int $submissions */
use Lou\Plugin\Forms\Names;
?>
  <section class="widget">
    <h2><?= $t('Messages from your forms') ?><?php if ($latest): ?> <a href="<?= $self ?>?r=submissions"><?= $t('All {n} messages', ['n' => $submissions]) ?></a><?php endif ?></h2>
    <?php if (!$latest): ?>
      <p class="muted"><?= $t('No form submissions yet.') ?></p>
    <?php else: ?>
      <ul class="rows feed">
        <?php foreach ($latest as $r): $d = json_decode($r['data'], true) ?: [];
            $name = (string) (($d['name'] ?? '') !== '' ? $d['name'] : ($d['email'] ?? '#' . $r['id'])); $line = Names::preview($d); ?>
          <li<?= $r['read_at'] === null ? ' class="is-unread"' : '' ?>><span class="avatar" aria-hidden="true"><?= $e(mb_strtoupper(mb_substr(ltrim($name, '#'), 0, 1))) ?></span>
            <div><a href="<?= $self ?>?r=submission&amp;id=<?= (int) $r['id'] ?>"><?= $e($name) ?></a>
            <?php if ($r['read_at'] === null): ?><span class="badge badge-new"><?= $t('New') ?></span><?php endif ?>
            <?php if ($r['status'] !== 'ok'): ?><span class="badge badge-warn"><?= $t(Names::problem((string) $r['results'])) ?></span><?php endif ?>
            <small class="muted row-line"><?= $e($line !== '' ? $line : Names::words($r['form'])) ?></small></div>
            <small class="muted row-when"><?= $time($r['created_at']) ?></small></li>
        <?php endforeach ?>
      </ul>
    <?php endif ?>
  </section>
