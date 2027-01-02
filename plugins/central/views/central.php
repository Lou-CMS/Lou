<?php
/**
 * Settings → Lou Central (Lou\Plugin\Central\AdminPages).
 * @var callable $e
 * @var callable $time
 * @var Lou\Admin\I18n $t
 * @var ?array<string, mixed> $connection
 * @var bool $work whether it may make backups and install updates
 * @var ?string $connectLink
 * @var ?int $codeUntil
 * @var ?string $impossible
 * @var bool $hasTotp
 * @var string $address
 */
use Lou\Admin\CopyField;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$form = static function (string $route, string $more, string $button, bool $primary) use ($self, $csrfField, $t, $hasTotp): string {
    return '<form method="post" action="' . $self . '?r=' . $route . '" class="stack">' . $csrfField . $more
        . '<label>' . $t('Your password') . ' <input type="password" name="password" autocomplete="current-password" required></label>'
        . ($hasTotp ? '<label>' . $t('Two-step code') . ' <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required></label>' : '')
        . '<p><button class="btn' . ($primary ? ' btn-primary' : '') . '" type="submit">' . $button . '</button></p></form>';
};
$code = static fn (bool $primary): string => $form('central-code', '<label class="check"><input type="checkbox" name="work" value="1" checked> '
    . $t('Let Lou Central also make backups and install updates') . '</label>', $t('Make a connection link'), $primary);
$until = $codeUntil !== null ? $time(gmdate('c', $codeUntil)) : '';
?>
<h1>Lou Central</h1>
<p class="lead muted"><?= $connection !== null ? $t('Lou Central is a separate app that shows how all your Lou sites are doing in one place.') : $t('Lou Central is a separate app that shows how all your Lou sites are doing in one place. Connect this site to see it there too.') ?></p>

<?php if ($connectLink !== null): ?>
<section class="widget settings-section">
<h2><?= $t('Connect this site') ?></h2>
<p><strong><?= $t('Copy this link now, it is shown only once.') ?></strong></p>
<?= CopyField::value('central-link', $connectLink, $t('Connection link'), $t('Copy'), true) ?>
<p><?= $t('Paste it into Lou Central under “Connect a site”. It works once, until {!time}.', ['time' => $until]) ?></p>
<p class="widget-actions"><a class="btn" href="<?= $self ?>?r=central"><?= $t('I pasted it') ?></a></p>
</section>
<?php elseif ($codeUntil !== null): ?>
<p class="notice"><?= $t('A connection link is waiting to be used, until {!time}. If you didn’t copy it, make a new one.', ['time' => $until]) ?></p>
<?php endif ?>

<?php if ($connection !== null): ?>
<section class="widget settings-section">
<h2><?= $t('Connection') ?> <span class="badge"><?= $t('Connected') ?></span></h2>
<dl class="dl">
  <dt><?= $t('Connected to') ?></dt>
  <dd><?= $e($connection['name'] !== '' ? $connection['name'] : 'Lou Central') ?><?php if ($connection['address'] !== ''): ?><br><small class="muted"><?= $e($connection['address']) ?></small><?php endif ?></dd>
  <dt><?= $t('Connected by') ?></dt>
  <dd><?= $e($connection['by']) ?>, <?= $time(gmdate('c', (int) $connection['at'])) ?></dd>
  <dt><?= $t('Last asked') ?></dt>
  <dd><?= $connection['last'] === null ? $t('Not yet') : $time(gmdate('c', (int) $connection['last'])) ?></dd>
</dl>
<form method="post" action="<?= $self ?>?r=central-disconnect" class="widget-actions" data-confirm="<?= $t('Disconnect? Lou Central stops seeing this site at once. To connect it again you need a new link.') ?>"><?= $csrfField ?>
  <button class="btn btn-danger" type="submit"><?= $t('Disconnect') ?></button></form>
<?php if ($connectLink === null && $impossible === null): ?>
<details class="fold fold-small"><summary><?= $t('Connect another Lou Central instead') ?></summary>
  <p><?= $t('The one connected now stays until the new link is used.') ?></p>
  <?= $code(false) ?>
</details>
<?php endif ?>
</section>
<?php elseif ($impossible !== null): ?>
<p class="notice"><?= $e($impossible) ?></p>
<?php elseif ($connectLink === null): ?>
<section class="widget settings-section">
<h2><?= $t('Connect this site') ?></h2>
<p><?= $t('Make a connection link here, then paste it into Lou Central within 15 minutes.') ?></p>
<?= $code(true) ?>
</section>
<?php endif ?>

<section class="widget settings-section">
<h2><?= $t('What it may do') ?></h2>
<ul class="rows may-do">
  <li><div><strong><?= $t('See how the site is doing') ?></strong> <span class="badge"><?= $t('Always') ?></span>
    <details class="fold fold-small"><summary><?= $t('What Lou Central can see') ?></summary>
    <ul>
      <li><?= $t('Versions of Lou, PHP and the plugins, and whether there are updates') ?></li>
      <li><?= $t('The problems listed on Site health') ?></li>
      <li><?= $t('When the last backup was made, how much disk space is free, and when the site’s certificate expires') ?></li>
      <li><?= $t('When the site was last published, and whether changes are waiting for review') ?></li>
      <li><?= $t('How many messages are unread, and how many administrators have no two-step login') ?></li>
      <li><?= $t('Whether assistants (MCP) and maintenance mode are on') ?></li>
      <li><?= $t('The address of this admin, to link to it. Signing in still takes a password.') ?></li>
    </ul></details></div></li>
  <li><div><strong><?= $t('Make backups and install updates') ?></strong>
    <?php if ($connection === null): ?><span class="badge badge-muted"><?= $t('If you allow it') ?></span>
    <?php elseif ($work): ?><span class="badge"><?= $t('Allowed') ?></span>
    <?php else: ?><span class="badge badge-muted"><?= $t('Not allowed') ?></span><?php endif ?>
    <details class="fold fold-small"><summary><?= $t('How it works') ?></summary>
    <ul>
      <li><?= $t('Make a backup on this server. The newest {n} it made are kept, your other backups are never deleted.', ['n' => (string) Lou\Plugin\Central\Work::KEEP]) ?></li>
      <li><?= $t('Install the newest Lou and newer versions of the official plugins, after a backup, and rebuild the site') ?></li>
    </ul>
    <p><?= $t('This site downloads updates from Lou’s own releases and checks their signature, exactly as on the Updates page. Lou Central can’t send files or go back to an older version.') ?></p></details>
    <?php if ($connection !== null && !$work): ?>
    <details class="fold fold-small"><summary><?= $t('Allow backups and updates') ?></summary>
      <?= $form('central-allow', '<input type="hidden" name="work" value="1">', $t('Allow'), true) ?>
    </details>
    <?php endif ?></div>
    <?php if ($connection !== null && $work): ?>
    <form method="post" action="<?= $self ?>?r=central-allow"><?= $csrfField ?>
      <button class="btn" type="submit"><?= $t('Stop allowing') ?></button></form>
    <?php endif ?></li>
</ul>
<p class="muted"><?= $t('It can’t sign in, change your pages or settings, or read your pages, users or messages.') ?></p>
</section>

<details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
  <p><?= $t('Lou Central asks this address: {!address}. Until you make a link, and after you disconnect, it answers “page not found”.', ['address' => '<code>' . $e($address) . '</code>']) ?></p>
  <p><?= $t('Every request is signed with a key that only Lou Central has (Ed25519). This site keeps the matching public key, accepts each request once and only within 5 minutes, and stores the link’s code only as a SHA-256 hash.') ?></p>
</details>
