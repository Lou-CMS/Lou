<?php
/**
 * Settings → Lou Central (Lou\Plugin\Central\AdminPages).
 * @var callable $e
 * @var callable $time
 * @var Lou\Admin\I18n $t
 * @var ?array<string, mixed> $connection
 * @var ?string $connectLink
 * @var ?int $codeUntil
 * @var ?string $impossible
 * @var bool $hasTotp
 * @var string $address
 */
use Lou\Admin\CopyField;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$code = static function (string $button, bool $primary) use ($self, $csrfField, $t, $hasTotp): string {
    return '<form method="post" action="' . $self . '?r=central-code" class="stack">' . $csrfField
        . '<label>' . $t('Your password') . ' <input type="password" name="password" autocomplete="current-password" required></label>'
        . ($hasTotp ? '<label>' . $t('Two-step code') . ' <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required></label>' : '')
        . '<p><button class="btn' . ($primary ? ' btn-primary' : '') . '" type="submit">' . $button . '</button></p></form>';
};
?>
<h1>Lou Central</h1>
<p class="lead muted"><?= $t('Lou Central is a separate app that shows how all your Lou sites are doing in one place. Connect this site to see it there too.') ?></p>

<?php if ($connectLink !== null): ?>
<div class="alert alert-ok">
  <strong><?= $t('Copy this link now, it is shown only once.') ?></strong>
  <?= $t('Paste it into Lou Central under “Connect a site”. It works once, until {!time}.', ['time' => $time(gmdate('c', (int) $codeUntil))]) ?>
  <?= CopyField::value('central-link', $connectLink, $t('Connection link'), $t('Copy'), true) ?>
</div>
<?php elseif ($codeUntil !== null): ?>
<p class="notice"><?= $t('A connection link is waiting to be used, until {!time}. If you didn’t copy it, make a new one.', ['time' => $time(gmdate('c', $codeUntil))]) ?></p>
<?php endif ?>

<?php if ($connection !== null): ?>
<section class="widget settings-section">
<h2><?= $t('Connected') ?></h2>
<dl class="dl">
  <dt><?= $t('Connected to') ?></dt>
  <dd><?= $e($connection['name'] !== '' ? $connection['name'] : 'Lou Central') ?><?php if ($connection['address'] !== ''): ?><br><small class="muted"><?= $e($connection['address']) ?></small><?php endif ?></dd>
  <dt><?= $t('Connected by') ?></dt>
  <dd><?= $e($connection['by']) ?>, <?= $time(gmdate('c', (int) $connection['at'])) ?></dd>
  <dt><?= $t('Last asked') ?></dt>
  <dd><?= $connection['last'] === null ? $t('Not yet') : $time(gmdate('c', (int) $connection['last'])) ?></dd>
</dl>
<form method="post" action="<?= $self ?>?r=central-disconnect" data-confirm="<?= $t('Disconnect? Lou Central stops seeing this site at once. To connect it again you need a new link.') ?>"><?= $csrfField ?>
  <button class="btn btn-danger" type="submit"><?= $t('Disconnect') ?></button></form>
</section>
<?php elseif ($impossible !== null): ?>
<p class="notice"><?= $e($impossible) ?></p>
<?php elseif ($connectLink === null): ?>
<section class="widget settings-section">
<h2><?= $t('Connect this site') ?></h2>
<p><?= $t('Make a connection link here, then paste it into Lou Central within 15 minutes.') ?></p>
<?= $code($t('Make a connection link'), true) ?>
</section>
<?php endif ?>

<section class="widget settings-section">
<h2><?= $t('What Lou Central can see') ?></h2>
<ul>
  <li><?= $t('Versions of Lou, PHP and the plugins, and whether there are updates') ?></li>
  <li><?= $t('The problems listed on Site health') ?></li>
  <li><?= $t('When the last backup was made, how much disk space is free, and when the site’s certificate expires') ?></li>
  <li><?= $t('When the site was last published, and whether changes are waiting for review') ?></li>
  <li><?= $t('How many messages are unread, and how many administrators have no two-step login') ?></li>
  <li><?= $t('Whether assistants (MCP) and maintenance mode are on') ?></li>
</ul>
<p><?= $t('It can’t sign in, change anything, or read your pages, users or messages.') ?></p>
</section>

<details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
  <p><?= $t('Lou Central asks this address: {!address}. Until you make a link, and after you disconnect, it answers “page not found”.', ['address' => '<code>' . $e($address) . '</code>']) ?></p>
  <p><?= $t('Every request is signed with a key that only Lou Central has (Ed25519). This site keeps the matching public key, accepts each request once and only within 5 minutes, and stores the link’s code only as a SHA-256 hash.') ?></p>
</details>
<?php if ($connection !== null && $connectLink === null && $impossible === null): ?>
<details class="fold fold-small"><summary><?= $t('Connect another Lou Central instead') ?></summary>
  <p><?= $t('The one connected now stays until the new link is used.') ?></p>
  <?= $code($t('Make a connection link'), false) ?>
</details>
<?php endif ?>
