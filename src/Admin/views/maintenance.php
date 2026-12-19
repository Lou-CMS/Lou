<?php
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
/** @var array{on: bool, since: int, until: ?int, by: string, messages: array<string, string>, links: list<array{id: string, label: string, by: string, created: int, used: ?int}>} $state */
/** @var string $linkBase the address of maintenance.php, up to and with the "?" */
/** @var callable(string): string $linkQuery */
use Lou\Admin\CopyField;

$on = $state['on'];
$length = static fn (int $min): string => match (true) {
    $min === 0     => $t->plain('Until I turn it off'),
    $min < 60      => $t->plain('{n} minutes', ['n' => $min]),
    $min === 60    => $t->plain('1 hour'),
    $min < 1440    => $t->plain('{n} hours', ['n' => intdiv($min, 60)]),
    default        => $t->plain('1 day'),
};
?>
<div class="page-head"><h1><?= $t('Maintenance mode') ?></h1></div>

<section class="widget settings-section">
<?php if (!empty($server)): ?>
  <div class="notice notice-error"><strong><?= $t('This site runs on {server}, which doesn’t read <code>.htaccess</code>.', ['server' => $server]) ?></strong>
    <?= $t('Maintenance mode only takes the site down after a developer adds a few lines to the server’s configuration once. They are under Technical details below. Without them, visitors keep seeing the site.') ?></div>
<?php endif ?>
<?php if ($on): ?>
  <div class="notice notice-warn maint-state">
    <strong><?= $t('The site is down for visitors.') ?></strong>
    <?= $t('Since {!time}, turned on by {user}.', ['time' => $time($state['since']), 'user' => $state['by']]) ?>
    <?= $state['until'] ? $t('It comes back by itself at {!time}.', ['time' => $time($state['until'])]) : $t('It stays down until someone turns it off.') ?>
  </div>
  <form method="post" action="<?= $self ?>?r=maintenance" class="actions">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="action" value="off">
    <button class="btn btn-primary" type="submit"><?= $t('Turn off maintenance mode') ?></button>
    <a href="<?= $e($maintenance['siteUrl'] ?? '') ?>" target="_blank" rel="noopener"><?= $t('View the site') ?></a>
    <a href="<?= $e($showUrl) ?>" target="_blank" rel="noopener"><?= $t('See what visitors see') ?></a>
  </form>
<?php else: ?>
  <p class="muted"><?= $t('Takes the site down for visitors for a while, for example during a bigger change. They see a short message instead of the pages. You and everyone signed in to the admin can still look at the site and the previews.') ?></p>
<?php endif ?>

  <form method="post" action="<?= $self ?>?r=maintenance" class="stack"<?= $on ? '' : ' data-confirm="' . $t('Take the site down for visitors now?') . '"' ?>>
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <?php if ($on): ?><h3><?= $t('Change the message or the end time') ?></h3><?php endif ?>
    <label><?= $t('How long?') ?>
      <select name="for">
        <?php if ($on): ?><option value="keep" selected><?= $t('No change') ?></option><?php endif ?>
        <?php foreach ($lengths as $min): ?><option value="<?= $min ?>"><?= $e($length($min)) ?></option><?php endforeach ?>
      </select>
    </label>
    <p class="muted"><?= $t('With a time set, the site comes back by itself.') ?></p>
    <details class="fold"<?= $on || $state['messages'] ? ' open' : '' ?>><summary><?= $t('Message for visitors') ?></summary>
      <?php foreach ($defaults as $lang => $default): ?>
        <label><?= count($defaults) > 1 ? $e(strtoupper($lang)) : $t('Message') ?>
          <textarea name="message[<?= $e($lang) ?>]" rows="3" maxlength="1000" lang="<?= $e($lang) ?>"><?= $e($state['messages'][$lang] ?? $default) ?></textarea>
        </label>
      <?php endforeach ?>
      <p class="muted"><?= $t('The page uses the site’s design. Its heading and the starting text come from the site’s texts (<code>maintenance.title</code> and <code>maintenance.text</code>).') ?></p>
    </details>
    <p><button class="btn <?= $on ? '' : 'btn-primary' ?>" type="submit"><?= $on ? $t('Save') : $t('Turn on maintenance mode') ?></button></p>
  </form>

  <h3><?= $t('Bypass links') ?></h3>
  <p class="muted"><?= $t('For people without an account, such as a client checking a change before visitors see it. Whoever opens one sees the site while it is down. These links don’t expire and work every time maintenance mode is on, until you revoke them.') ?></p>
<?php if ($state['links']): ?>
  <table class="table list">
    <thead><tr><th><?= $t('Name') ?></th><th><?= $t('Link') ?></th><th><?= $t('Last opened') ?></th><th><span class="sr"><?= $t('Actions') ?></span></th></tr></thead>
    <tbody>
    <?php foreach ($state['links'] as $link): ?>
      <tr><td><?= $e($link['label']) ?> <small class="muted"><?= $t('by {name}', ['name' => $link['by']]) ?></small></td>
        <td><?= CopyField::value('maint-link-' . $link['id'], $linkBase . $linkQuery($link['id']), $t('Bypass link for {name}', ['name' => $link['label']]), $t('Copy')) ?></td>
        <td><?= $link['used'] ? $time($link['used']) : $t('Never') ?></td>
        <td class="cell-actions"><form method="post" action="<?= $self ?>?r=maintenance" class="inline" data-confirm="<?= $t('Revoke this link? Anyone who has it can no longer get past maintenance mode.') ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="revoke-link">
          <input type="hidden" name="link" value="<?= $e($link['id']) ?>">
          <button class="btn btn-danger" type="submit"><?= $t('Revoke') ?></button></form></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
<?php endif ?>
  <form method="post" action="<?= $self ?>?r=maintenance" class="stack">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="action" value="add-link">
    <label><?= $t('Who is it for?') ?>
      <input type="text" name="label" maxlength="100" required placeholder="<?= $t('For example: Example Ltd., marketing team') ?>">
    </label>
    <p><button class="btn" type="submit"><?= $t('Create a bypass link') ?></button></p>
  </form>

  <details class="fold fold-small"<?= !empty($server) ? ' open' : '' ?>><summary><?= $t('Technical details') ?></summary>
    <p class="muted"><?= $t('Visitors and search engines get a static page with status 503 (temporarily unavailable) and a Retry-After header, so search engines keep the pages and come back later. No PHP runs for them. Assets, the admin, previews and form submissions keep working. People signed in to the admin get a cookie for this site address through the site link in the top bar, which lets them past it.') ?></p>
    <p class="muted"><?= $t('A bypass link opens <code>maintenance.php</code>, which checks its signature and hands out a cookie of its own for this maintenance period. Revoking the link takes that cookie off the rule at once. A new maintenance period needs the link opened again.') ?></p>
    <p class="muted"><?= $t('On Apache and LiteSpeed it switches a rewrite rule in the web root’s <code>.htaccess</code> (needs mod_rewrite), so it needs no publish. The end time is part of that rule. The state is kept in <code>var/maintenance.json</code>. From the command line: <code>php lou maintenance on</code> and <code>off</code>.') ?></p>
    <p class="muted"><?= $t('nginx and Caddy don’t read <code>.htaccess</code>. Add these lines to the server’s configuration once; after that the switch works without a reload. They don’t check the end time: the admin or <code>php lou maintenance</code> (for example from cron) turns it off after that time.') ?></p>
    <h4>nginx</h4>
    <?= CopyField::text('maint-nginx', $nginx, $t('Copy {what}', ['what' => 'nginx']), $t('Copy')) ?>
    <h4>Caddy</h4>
    <?= CopyField::text('maint-caddy', $caddy, $t('Copy {what}', ['what' => 'Caddy']), $t('Copy')) ?>
  </details>
</section>
