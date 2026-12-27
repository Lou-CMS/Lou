<?php
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
use Lou\Content\ChangeGroups;
use Lou\Content\History;

$last = null;
foreach ($history as $h) {
    if (History::isLive($h)) {
        $last = $h;
        break;
    }
}
$titles = implode(' · ', array_slice($draftTitles, 0, 4)) . (count($draftTitles) > 4 ? ' ' . $t->plain('and {n} more', ['n' => count($draftTitles) - 4]) : '');
$pending = $drafted || $stagingOpen || $unpublished;

// what needs someone's attention, each with a link to where it is fixed
$attention = [];
if (!empty($envProblem)) {
    $attention[] = '<span><strong>' . $t('<code>.env.php</code> does not return an array, so none of its settings apply.') . '</strong> '
        . $t('It is empty or has no {!code} line. Add one, or delete the file if you don’t need it.', ['code' => '<code>' . $e('return [ ... ];') . '</code>']) . '</span>';
}
if (!empty($adminUrlHint)) {
    $attention[] = '<span>' . $t('The login address is easy to guess, so anyone can try passwords on it.') . '</span> <a href="' . $self . '?r=security#admin-address">' . $t('Hide it') . '</a>';
}
if (!empty($newProblems)) {
    $attention[] = '<span>' . $t('{n} new problem was noted on the site|{n} new problems were noted on the site', ['n' => (int) $newProblems]) . '</span> <a href="' . $self . '?r=site-health">' . $t('Take a look') . '</a>';
}
array_push($attention, ...$pluginDashboard['attention']);
if (!empty($updateAvailable)) {
    $attention[] = '<span>' . $t('A new version of Lou is ready.') . '</span> <a href="' . $self . '?r=updates">' . $t('Update') . '</a>';
}
?>
<div class="page-head">
  <h1><?= empty($desktop) ? $t('Hello, {name}', ['name' => $user]) : $t('Dashboard') ?></h1>
</div>

<section class="card publish-card">
  <div class="publish-now">
    <div>
      <?php if ($drafted): ?>
      <h2><?= $t('You have {n} change that visitors don’t see yet|You have {n} changes that visitors don’t see yet', ['n' => $drafted]) ?></h2>
      <p class="muted"><?= $e($titles) ?></p>
      <?php elseif ($stagingOpen): ?>
      <h2><?= $t('{n} change is waiting for review|{n} changes are waiting for review', ['n' => $staged]) ?></h2>
      <p class="muted"><?= $canPublish ? $t('Look them over and publish them.') : $t('Someone who may publish will look them over.') ?></p>
      <?php elseif ($unpublished): ?>
      <h2><?= $t('The live site is not up to date') ?></h2>
      <p class="muted"><?= $t('Site changes (such as redirects) are not live yet') ?></p>
      <?php else: ?>
      <h2><?= $t('Everything is published') ?></h2>
      <p class="muted"><?= empty($desktop) ? $t('Visitors see the latest version of the site.') : $t('The copy on this computer has all your changes.') ?></p>
      <?php endif ?>
    </div>
    <?php if ($pending): ?><a class="btn btn-primary" href="<?= $self ?>?r=review"><?= $canPublish ? $t('Review and publish') : $t('Review and submit') ?></a><?php endif ?>
  </div>
  <ol class="publish-steps">
    <li><strong><i class="state-dot<?= $drafted ? ' state-dot-warn' : '' ?>"></i> <?= $t('Your draft') ?></strong>
      <span><?= $drafted ? $t('{n} change, only you see it|{n} changes, only you see them', ['n' => $drafted]) : $t('No changes') ?></span></li>
    <?php if (empty($desktop)): // Lou Desktop: nobody reviews ?>
    <li><strong><i class="state-dot<?= $stagingOpen ? ' state-dot-warn' : '' ?>"></i> <?= $t('Waiting for review') ?></strong>
      <span><?= $stagingOpen ? $t('{n} change|{n} changes', ['n' => $staged]) : $t('Nothing') ?></span></li>
    <?php endif ?>
    <li><strong><i class="state-dot<?= $unpublished && !$stagingOpen ? ' state-dot-warn' : ' state-dot-ok' ?>"></i> <?= $t('Live') ?></strong>
      <span><?= $last !== null ? $t('Published {!time} by {name}', ['time' => $time((string) ($last['live_at'] ?? $last['at'])), 'name' => $who($last['by'])])
          : ($live ? $t('Published {!time}', ['time' => $time($live['at'])]) : $t('The live site has not been published from the admin yet.')) ?></span></li>
  </ol>
</section>

<div class="dash<?= $pluginDashboard['widgets'] === [] ? ' dash-single' : '' ?>">
  <?php if ($pluginDashboard['widgets'] !== []): ?>
  <div class="dash-main">
    <?php foreach ($pluginDashboard['widgets'] as $widget): ?>
    <?= $widget /* a plugin's own escaped HTML (Registry::dashboard()) */ ?>
    <?php endforeach ?>
  </div>
  <?php endif ?>
  <div class="dash-side">
    <?php if ($attention !== []): ?>
    <section class="widget dash-attention">
      <h2><?= $t('Needs a look') ?></h2>
      <ul class="rows">
        <?php foreach ($attention as $line): ?>
        <li><svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 4 2.8 20h18.4z"/><path d="M12 10v4.5M12 17.3h.01"/></svg> <?= $line /* escaped above, or a plugin's own escaped HTML */ ?></li>
        <?php endforeach ?>
      </ul>
    </section>
    <?php endif ?>

    <section class="widget">
      <h2><?= $t('Recently published') ?><?php if ($history): ?> <a href="<?= $self ?>?r=history"><?= $t('Full history') ?></a><?php endif ?></h2>
      <?php if (!$history): ?>
      <p class="muted"><?= $t('Nothing published from the admin yet.') ?></p>
      <?php else: ?>
      <ul class="rows feed">
        <?php foreach ($history as $h): $first = $h['submissions'][0] ?? null; ?>
        <li><div><a href="<?= $self ?>?r=history-entry&amp;id=<?= $e($h['id']) ?>"><?= $first && $first['summary'] !== '' ? $e(mb_strimwidth($first['summary'], 0, 80, '…')) : $t('{n} change|{n} changes', ['n' => ChangeGroups::count(array_map('strval', array_keys($h['files'])))]) ?></a>
          <small class="muted"><?= $t('{!time} by {name}', ['time' => $time($h['at']), 'name' => $who($h['by'])]) ?><?= $first && $who($first['by']) !== $who($h['by']) ? $t(', from {name}', ['name' => $who($first['by'])]) : '' ?></small></div>
          <?php if (!History::isLive($h)): ?><span class="badge badge-warn"><?= $t('Not live yet') ?></span><?php endif ?></li>
        <?php endforeach ?>
      </ul>
      <?php endif ?>
    </section>

    <section class="widget">
      <h2><?= $t('At a glance') ?></h2>
      <ul class="glance">
        <li><a href="<?= $self ?>?r=pages"><?= $t('<strong>{n}</strong> page|<strong>{n}</strong> pages', ['n' => $pageCount]) ?></a>
          <?php if (count($site->languages()) > 1): ?><small class="muted"><?= $t('in {languages}', ['languages' => implode(', ', array_map(Lou\Support\Languages::native(...), $site->languages()))]) ?></small><?php endif ?></li>
        <?php foreach ($pluginDashboard['glance'] as $line): ?>
        <li><?= $line /* a plugin's own escaped HTML (Registry::dashboard()) */ ?></li>
        <?php endforeach ?>
      </ul>
      <?php if ($role === 'admin' && !empty($desktop)): // elsewhere it is under Updates, which Lou Desktop doesn't have ?>
      <form method="post" action="<?= $self ?>?r=rebuild" class="widget-actions">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <button class="btn" type="submit"<?= !empty($activeJob) ? ' disabled' : '' ?>><?= $t('Rebuild the live site') ?></button>
      </form>
      <?php endif ?>
    </section>
  </div>
</div>
