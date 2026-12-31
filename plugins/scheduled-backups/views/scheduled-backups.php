<?php
/**
 * Backups → Scheduled backups (Lou\Plugin\ScheduledBackups\AdminPages).
 * @var callable $e
 * @var callable $time
 * @var Lou\Admin\I18n $t
 * @var Lou\Plugin\ScheduledBackups\Schedule $schedule
 */
use Lou\Admin\CopyField;
use Lou\Plugin\ScheduledBackups\Places;

$checked = static fn (bool $on): string => $on ? ' checked' : '';
$sel = static fn (string $a, string $b): string => $a === $b ? ' selected' : '';
$mb = static fn (int $bytes): string => $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
$days = [1 => $t('Monday'), $t('Tuesday'), $t('Wednesday'), $t('Thursday'), $t('Friday'), $t('Saturday'), $t('Sunday')];
$parts = [
    'content'  => $t('Pages and texts'),
    'media'    => $t('Uploaded images'),
    'design'   => $t('Design'),
    'database' => $t('Form submissions and subscribers'),
    'history'  => $t('Edit history'),
    'themes'   => $t('Stored themes'),
];
$one = array_sum(array_intersect_key($sizes, array_flip($chosen)));
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$groups = [];
foreach ($zones as $z) {
    $groups[str_contains($z, '/') ? strstr($z, '/', true) : 'UTC'][] = $z;
}
$blocked = $on && !$byItself && $cron === null && !$desktop;   // nothing on this server would start a backup
?>
<div class="page-head"><h1><?= $t('Scheduled backups') ?></h1>
  <div class="page-actions"><form method="post" action="<?= $self ?>?r=scheduled-backups-run" class="inline"><?= $csrfField ?>
    <button class="btn" type="submit"><?= $t('Back up now') ?></button></form></div>
</div>
<p class="lead muted"><?= $t('Lou backs up the site by itself, keeps the newest backups here, and can send a copy somewhere else, so you still have one if this server is lost.') ?></p>

<?php if ($desktop): ?><p class="notice"><?= $t('Lou Desktop makes no backups by itself. “Back up now” works, and sends copies too.') ?></p><?php endif ?>
<?php if ($lastError !== null): ?>
<div class="alert alert-error" role="alert"><strong><?= $t('The last scheduled backup failed.') ?></strong> <?= $e($lastError) ?></div>
<?php elseif ($blocked): ?>
<div class="notice notice-warn" role="alert"><strong><?= $t('This server needs a cron job.') ?></strong> <?= $t('Without it no backup is started. The line to add is at the bottom of this page.') ?></div>
<?php endif ?>

  <dl class="dl">
    <dt><?= $t('Next backup') ?></dt>
    <dd><?php if ($next === null): ?><?= $t('Not scheduled') ?><?php elseif ($missed !== null): ?><?= $byItself ? $t('Due now. It starts by itself in a moment.') : $t('Due now. It starts with the next cron run.') ?><?php else: ?><?= $time(gmdate('c', $next)) ?><?php endif ?></dd>
    <dt><?= $t('Last backup') ?></dt>
    <dd><?php if ($last === null): ?><?= $t('None yet') ?><?php else: ?><?= $time(gmdate('c', (int) $last['at'])) ?><?php if ($lastError !== null): ?> <span class="badge badge-err"><?= $t('Failed') ?></span><?php else: ?>, <?= $e($mb((int) $last['size'])) ?><?php if ($here): ?> · <a href="<?= $self ?>?r=download&amp;file=<?= $e(rawurlencode($last['file'])) ?>"><?= $t('Download') ?></a><?php endif ?><?php endif ?><?php endif ?></dd>
  </dl>

<section class="widget settings-section" id="places">
<h2><?= $t('Copies in other places') ?></h2>
<?php if (!$places): ?>
<p><?= $t('Backups are only on this server so far. If its disk fails or someone breaks in, they can be lost together with the site.') ?></p>
<?php else: ?>
<table class="table list table-stack">
  <thead><tr><th><?= $t('Place') ?></th><th><?= $t('Last copy') ?></th><th><?= $t('Status') ?></th><th><span class="sr"><?= $t('Actions') ?></span></th></tr></thead>
  <tbody>
  <?php foreach ($places as $id => $p): $id = (string) $id; ?>
    <tr>
      <td><strong><?= $e($p['place']['name']) ?></strong><br><small class="muted"><?php if ($p['place']['name'] !== Places::NAMES[$p['place']['type']]): ?><?= $e(Places::NAMES[$p['place']['type']]) ?> · <?php endif ?><?= $e(Places::where($p['place'])) ?></small></td>
      <td><?= $p['last'] !== null ? $time(gmdate('c', (int) $p['last']['at'])) . '<br><small class="muted">' . $t('{n} copy kept there|{n} copies kept there', ['n' => $p['sent']]) . '</small>' : $t('None yet') ?></td>
      <td><?php if (!$p['ready']): ?><span class="badge badge-warn"><?= $t('Not connected') ?></span>
        <?php elseif ($p['error'] !== null): ?><span class="badge badge-err"><?= $p['waiting'] ? $t('Failed, trying again') : $t('Failed') ?></span><br><small><?= $e($p['error']) ?></small>
        <?php elseif ($p['waiting']): ?><span class="badge badge-muted"><?= $t('Being sent') ?></span>
        <?php elseif ($p['last'] !== null): ?><span class="badge"><?= $t('Up to date') ?></span>
        <?php else: ?><span class="badge badge-muted"><?= $t('Waiting for the next backup') ?></span><?php endif ?></td>
      <td class="cell-actions"><a class="btn" href="<?= $self ?>?r=backup-place&amp;id=<?= $e($id) ?>"><?= $t('Change') ?></a>
        <?php if ($p['ready']): ?><form method="post" action="<?= $self ?>?r=backup-place-test" class="inline"><?= $csrfField ?><input type="hidden" name="id" value="<?= $e($id) ?>">
          <button class="btn" type="submit"><?= $t('Test') ?></button></form><?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php if (!$encrypted): ?><p class="muted"><small><?= $t('Tip: these copies hold everything visitors sent through forms. Encrypt backups with a password below, so nobody else can read them.') ?></small></p><?php endif ?>
<?php endif ?>
<p><a class="btn" href="<?= $self ?>?r=backup-place"><?= $t('Add a place') ?></a></p>
</section>

<form method="post" action="<?= $self ?>?r=scheduled-backups" class="widget settings-section" autocomplete="off">
<h2><?= $t('Schedule') ?></h2>
<?= $csrfField ?>
<div class="stack">
  <div class="reveal">
  <label class="check"><input type="checkbox" name="on" value="1"<?= $checked($on) ?>> <?= $t('Back up by itself') ?></label>
  <div class="reveal-body stack">
    <fieldset class="plain"><legend><?= $t('How often') ?></legend>
      <ul class="choices">
        <li><label class="choice"><input type="radio" name="every" value="day"<?= $checked($schedule->every === 'day') ?>> <span><?= $t('Every day') ?></span></label></li>
        <li><label class="choice"><input type="radio" name="every" value="week"<?= $checked($schedule->every === 'week') ?>> <span><?= $t('Every week') ?></span></label>
          <div class="choice-more"><label><?= $t('On') ?> <select name="weekday"><?php foreach ($days as $n => $day): ?><option value="<?= $n ?>"<?= $sel((string) $n, (string) $schedule->weekday) ?>><?= $day ?></option><?php endforeach ?></select></label></div></li>
        <li><label class="choice"><input type="radio" name="every" value="month"<?= $checked($schedule->every === 'month') ?>> <span><?= $t('Every month') ?></span></label>
          <div class="choice-more"><label><?= $t('On day (1 to 28)') ?> <input type="number" name="day" min="1" max="28" value="<?= $schedule->day ?>"></label></div></li>
      </ul>
    </fieldset>
    <div class="cols">
      <label><?= $t('Time') ?> <input type="time" name="time" value="<?= $e($schedule->time) ?>" required></label>
      <label><?= $t('Time zone') ?>
        <select name="zone"><?php foreach ($groups as $region => $list): ?><optgroup label="<?= $e($region) ?>"><?php foreach ($list as $z): ?><option value="<?= $e($z) ?>"<?= $sel($z, $schedule->zone) ?>><?= $e(str_replace('_', ' ', $z)) ?></option><?php endforeach ?></optgroup><?php endforeach ?></select></label>
    </div>
  </div>
  </div>

  <label><?= $t('Backups to keep on this server') ?> <input type="number" name="keep" min="1" max="1000" value="<?= (int) $keep ?>" required></label>
  <p class="muted"><?= $t('One backup is up to {one} now, so {n} of them can take {all}. Older scheduled backups are deleted; other backups are left alone.', ['one' => $mb($one), 'n' => $keep, 'all' => $mb($one * $keep)]) ?></p>

  <details class="fold fold-small"><summary><?= $t('What to include') ?></summary>
    <ul class="choices">
      <?php foreach ($parts as $part => $label): ?>
      <li><label class="choice"><input type="checkbox" name="parts[]" value="<?= $e($part) ?>"<?= $checked(in_array($part, $chosen, true)) ?>> <span><?= $label ?><?php if (isset($sizes[$part])): ?> <small class="muted"><?= $e($mb($sizes[$part])) ?></small><?php endif ?></span></label></li>
      <?php endforeach ?>
    </ul>
  </details>

  <div class="reveal">
  <label class="check"><input type="checkbox" name="encrypt" value="1"<?= $checked($encrypted) ?>> <?= $t('Encrypt backups with a password') ?></label>
  <div class="reveal-body stack">
    <label><?= $t('Password') ?><?php if ($encrypted): ?> <small class="muted"><?= $t('saved') ?></small><?php endif ?>
      <input type="password" name="password" value="" minlength="10" autocomplete="new-password"<?= $encrypted ? ' placeholder="' . $t('Leave empty to keep the saved password') . '"' : '' ?>></label>
    <p class="muted"><?= $t('Keep it somewhere safe outside this server: without it nobody can restore these backups. Encrypted backups also hold the passwords and keys in <code>.env.php</code>. File names stay readable.') ?></p>
  </div>
  </div>
  <p><button class="btn btn-primary" type="submit"><?= $t('Save') ?></button></p>
</div>
</form>

<?php if (!$desktop): ?>
<details class="fold"<?= $blocked ? ' open' : '' ?>><summary><?= $t('Exact times with a cron job') ?></summary>
  <p><?= $byItself
      ? $t('Without a cron job, a due backup starts the next time someone opens the admin. If nobody does for a week, no backup is made that week. A cron job makes them on time.')
      : $t('This server can’t start backups after an admin page, so it needs a cron job.') ?>
    <?php if ($cron !== null): ?><strong><?= $t('The cron job works. It last ran {!when}.', ['when' => $time(gmdate('c', $cron))]) ?></strong><?php endif ?></p>
  <p><?= $t('Add this line in your hosting’s control panel under Cron jobs (or with <code>crontab -e</code>):') ?></p>
  <?= CopyField::text('backup-cron', $command, $t('Copy the cron line'), $t('Copy')) ?>
  <p class="muted"><small><?= $t('It looks every 15 minutes whether something is due, and also sends copies that failed before. Some hosts need the full path of PHP instead of <code>php</code>.') ?></small></p>
</details>
<?php endif ?>
