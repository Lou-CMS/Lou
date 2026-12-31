<?php
/**
 * One place copies go to. Secrets are write-only: the page says whether one is saved, never what it is.
 * @var callable $e
 * @var Lou\Admin\I18n $t
 * @var array<string, mixed> $place
 * @var ?Lou\Plugin\ScheduledBackups\UnknownServer $unknown
 */
use Lou\Admin\CopyField;
use Lou\Plugin\ScheduledBackups\Places;

$type = $place['type'];
$id = (string) ($place['id'] ?? '');
$v = static fn (string $k, string $default = ''): string => $e((string) ($place[$k] ?? $default));
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$secret = static fn (string $name, string $label): string => '<label>' . $label . (!empty($saved[$name]) ? ' <small class="muted">' . $t('saved') . '</small>' : '')
    . '<input type="password" name="' . $name . '" value="" autocomplete="new-password"' . (!empty($saved[$name]) ? ' placeholder="' . $t('Leave empty to keep the saved one') . '"' : '') . '></label>';
$withKey = !empty($saved['private_key']);
?>
<div class="page-head"><h1><?= $id !== '' ? $v('name') : $t('Add a place: {type}', ['type' => Places::NAMES[$type]]) ?></h1>
  <div class="page-actions"><a class="btn" href="<?= $self ?>?r=scheduled-backups"><?= $t('Scheduled backups') ?></a></div>
</div>

<?php if ($errors): ?>
<div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= $e($err) ?></li><?php endforeach ?></ul></div>
<?php endif ?>

<?php if ($unknown !== null): ?>
<section class="notice notice-warn" role="alert">
  <h2><?= $t('Is this your server?') ?></h2>
  <?php if ($type === 'sftp'): ?>
  <p><?= $changed ? $t('{host} shows another key than the one you accepted. That happens when the host moves to a new server. If you didn’t expect it, someone may be in between.', ['host' => $place['host']])
      : $t('This is the first connection to {host}. Nothing was sent yet, not even the password.', ['host' => $place['host']]) ?></p>
  <?php else: ?>
  <p><?= $changed ? $t('{host} shows another certificate than the one you accepted. Hosts renew them every few months. Nothing was sent.', ['host' => $place['host']])
      : $t('The certificate of {host} doesn’t prove that it is the right server. That is common on shared hosting. Nothing was sent yet, not even the password.', ['host' => $place['host']]) ?>
    <?php if ($unknown->names): ?><?= $t('The certificate is for: {names}', ['names' => implode(', ', $unknown->names)]) ?><?php endif ?></p>
  <?php endif ?>
  <p><?= $t('Its fingerprint, to compare with what your hosting provider says:') ?><br><code><?= $e($unknown->key) ?></code></p>
  <form method="post" action="<?= $self ?>?r=backup-place-trust"><?= $csrfField ?>
    <input type="hidden" name="id" value="<?= $e($id) ?>"><input type="hidden" name="key" value="<?= $e($unknown->key) ?>">
    <button class="btn btn-primary" type="submit"><?= $t('Yes, trust this server') ?></button></form>
</section>
<?php endif ?>

<?php if ($connect !== null && !$connect['open']): ?>
<p class="notice notice-ok"><?= $t('Connected.') ?> <a href="<?= $self ?>?r=backup-place&amp;id=<?= $e($id) ?>&amp;connect=1"><?= $t('Connect again, for example with another account') ?></a></p>
<?php elseif ($connect !== null): ?>
<section class="widget settings-section">
  <h2><?= $t('Connect to {service}', ['service' => Places::NAMES[$type]]) ?></h2>
  <?php if ($type === 'dropbox'): ?>
  <ol>
    <li><a href="<?= $e($connect['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $t('Open the Dropbox page') ?></a> <?= $t('and allow access. Dropbox then shows a code.') ?></li>
    <li><?= $t('Paste the code here.') ?></li>
  </ol>
  <form method="post" action="<?= $self ?>?r=backup-place-connect" class="stack"><?= $csrfField ?><input type="hidden" name="id" value="<?= $e($id) ?>">
    <label><?= $t('Code from Dropbox') ?> <input type="text" name="code" autocomplete="off" spellcheck="false" required></label>
    <p><button class="btn btn-primary" type="submit"><?= $t('Connect') ?></button></p></form>
  <?php elseif (isset($connect['code'])): ?>
  <ol>
    <li><a href="<?= $e($connect['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $t('Open the Google page') ?></a> <?= $t('and type this code:') ?>
      <?= CopyField::value('drive-code', $connect['code'], $t('Code for Google'), $t('Copy')) ?></li>
    <li><?= $t('Choose your account and allow access.') ?></li>
  </ol>
  <form method="post" action="<?= $self ?>?r=backup-place-connect" class="inline"><?= $csrfField ?><input type="hidden" name="id" value="<?= $e($id) ?>">
    <button class="btn btn-primary" type="submit"><?= $t('Done, I allowed it') ?></button></form>
  <form method="post" action="<?= $self ?>?r=backup-place-connect" class="inline"><?= $csrfField ?><input type="hidden" name="id" value="<?= $e($id) ?>"><input type="hidden" name="step" value="start">
    <button class="btn" type="submit"><?= $t('New code') ?></button></form>
  <?php else: ?>
  <p><?= $t('Google gives you a short code to type on its page.') ?></p>
  <form method="post" action="<?= $self ?>?r=backup-place-connect"><?= $csrfField ?><input type="hidden" name="id" value="<?= $e($id) ?>"><input type="hidden" name="step" value="start">
    <button class="btn btn-primary" type="submit"><?= $t('Get a code') ?></button></form>
  <?php endif ?>
</section>
<?php endif ?>

<form method="post" action="<?= $self ?>?r=backup-place" class="widget settings-section" autocomplete="off">
  <h2><?= $t('Settings') ?></h2>
  <?= $csrfField ?>
  <input type="hidden" name="id" value="<?= $e($id) ?>">
  <input type="hidden" name="type" value="<?= $e($type) ?>">
  <div class="stack">
  <?php if ($type === 'dropbox'): ?>
  <details class="fold fold-small"<?= $id === '' ? ' open' : '' ?>><summary><?= $t('How to get an app key (once, about 3 minutes)') ?></summary>
    <ol>
      <li><?= $t('Open {!link} and create an app: Scoped access, App folder, any name.', ['link' => '<a href="https://www.dropbox.com/developers/apps" target="_blank" rel="noopener noreferrer">dropbox.com/developers/apps</a>']) ?></li>
      <li><?= $t('Under Permissions, tick <code>files.content.write</code> and click Submit.') ?></li>
      <li><?= $t('Under Settings, copy the App key. The App secret isn’t needed.') ?></li>
    </ol>
    <p class="muted"><?= $t('One app key works for all your sites. Lou only sees the app’s own folder, nothing else in your Dropbox.') ?></p>
  </details>
  <label><?= $t('App key') ?> <input type="text" name="app_key" value="<?= $v('app_key') ?>" spellcheck="false" required></label>
  <?php elseif ($type === 'drive'): ?>
  <details class="fold fold-small"<?= $id === '' ? ' open' : '' ?>><summary><?= $t('How to get a client ID (once, about 10 minutes)') ?></summary>
    <ol>
      <li><?= $t('Open {!link}, create a project and enable the Google Drive API in it.', ['link' => '<a href="https://console.cloud.google.com/" target="_blank" rel="noopener noreferrer">console.cloud.google.com</a>']) ?></li>
      <li><?= $t('Set up the consent screen (External), then publish the app. While it is in testing, Google ends the connection after 7 days.') ?></li>
      <li><?= $t('Create an OAuth client ID of the type “TVs and Limited Input devices”, and copy its ID and secret.') ?></li>
    </ol>
    <p class="muted"><?= $t('One client ID works for all your sites. Lou only sees the files it made, nothing else in your Drive.') ?></p>
  </details>
  <label><?= $t('Client ID') ?> <input type="text" name="client_id" value="<?= $v('client_id') ?>" spellcheck="false" required></label>
  <?= $secret('client_secret', $t('Client secret')) ?>
  <?php elseif ($type === 's3'): ?>
  <label><?= $t('Address of the storage') ?> <input type="text" name="endpoint" value="<?= $v('endpoint') ?>" placeholder="https://s3.eu-central-1.amazonaws.com" spellcheck="false" inputmode="url" required></label>
  <p class="muted"><?= $t('Often called endpoint. Without the bucket’s name.') ?></p>
  <div class="cols">
    <label><?= $t('Bucket') ?> <input type="text" name="bucket" value="<?= $v('bucket') ?>" spellcheck="false" required></label>
    <label><?= $t('Region') ?> <input type="text" name="region" value="<?= $v('region') ?>" placeholder="auto" spellcheck="false"></label>
  </div>
  <label><?= $t('Folder (optional)') ?> <input type="text" name="folder" value="<?= $v('folder') ?>" spellcheck="false"></label>
  <label><?= $t('Access key ID') ?> <input type="text" name="key_id" value="<?= $v('key_id') ?>" spellcheck="false" required></label>
  <?= $secret('secret_key', $t('Secret key')) ?>
  <?php elseif ($type === 'webdav'): ?>
  <label><?= $t('Address of the folder') ?> <input type="text" name="url" value="<?= $v('url') ?>" placeholder="https://cloud.example.com/remote.php/dav/files/me/backups" spellcheck="false" inputmode="url" required></label>
  <p class="muted"><?= $t('In Nextcloud: Files → Files settings → WebDAV shows the address. Add the folder’s name at the end.') ?></p>
  <label><?= $t('User name') ?> <input type="text" name="user" value="<?= $v('user') ?>" spellcheck="false" required></label>
  <?= $secret('password', $t('Password')) ?>
  <p class="muted"><?= $t('With two-step login, make an app password for this.') ?></p>
  <?php else: ?>
  <div class="cols">
    <label><?= $t('Server') ?> <input type="text" name="host" value="<?= $v('host') ?>" placeholder="backup.example.com" spellcheck="false" required></label>
    <label><?= $t('Port') ?> <input type="number" name="port" min="1" max="65535" value="<?= $v('port', $type === 'sftp' ? '22' : '21') ?>"></label>
  </div>
  <label><?= $t('User name') ?> <input type="text" name="user" value="<?= $v('user') ?>" spellcheck="false" required></label>
  <?php if ($type === 'sftp'): ?>
  <fieldset class="plain"><legend><?= $t('Sign in with') ?></legend><ul class="choices">
    <li><label class="choice"><input type="radio" name="sign_in" value="password"<?= $withKey ? '' : ' checked' ?>> <span><?= $t('A password') ?></span></label></li>
    <li><label class="choice"><input type="radio" name="sign_in" value="key"<?= $withKey ? ' checked' : '' ?>> <span><?= $t('A private key') ?></span></label>
      <div class="choice-more"><label><?= $t('Private key') ?><?php if ($withKey): ?> <small class="muted"><?= $t('saved') ?></small><?php endif ?>
        <textarea name="private_key" rows="4" class="code" spellcheck="false" autocomplete="off" placeholder="<?= $withKey ? $t('Leave empty to keep the saved one') : '-----BEGIN OPENSSH PRIVATE KEY-----' ?>"></textarea></label></div></li>
  </ul></fieldset>
  <?= $secret('password', $t('Password, or the key’s passphrase if it has one')) ?>
  <?php else: ?>
  <?= $secret('password', $t('Password')) ?>
  <?php endif ?>
  <label><?= $t('Folder') ?> <input type="text" name="folder" value="<?= $v('folder') ?>" placeholder="/backups" spellcheck="false"></label>
  <p class="muted"><?= $t('Pick one that is not inside a website, or visitors could download the backups. It is made if it doesn’t exist.') ?></p>
  <?php if ($type === 'ftp'): ?>
  <details class="fold fold-small"<?= $v('plain') === '1' ? ' open' : '' ?>><summary><?= $t('The server has no encryption') ?></summary>
    <label class="check"><input type="checkbox" name="plain" value="1"<?= $v('plain') === '1' ? ' checked' : '' ?>> <?= $t('Send without encryption (plain FTP)') ?></label>
    <p class="muted"><?= $t('The password and the backup can then be read on the way. Only for a server that offers nothing else.') ?></p>
  </details>
  <?php endif ?>
  <?php endif ?>
  <label><?= $t('Copies to keep there (0 keeps all)') ?> <input type="number" name="keep" min="0" max="1000" value="<?= $v('keep', '7') ?>" required></label>
  <p class="muted"><?= $t('Lou only deletes copies it sent there itself.') ?></p>
  <label><?= $t('Name in this list (optional)') ?> <input type="text" name="name" value="<?= $id !== '' ? $v('name') : '' ?>" maxlength="80" placeholder="<?= $e(Places::NAMES[$type]) ?>"></label>
  <p class="muted"><small><?= $t('Passwords and keys are stored outside the web root, and are never shown again or put into a backup.') ?></small></p>
  <p><button class="btn btn-primary" type="submit"><?= in_array($type, Places::SIGN_IN, true) && empty($connect['connected']) ? $t('Save and connect') : $t('Save and test') ?></button></p>
  </div>
</form>

<?php if ($id !== ''): ?>
<form method="post" action="<?= $self ?>?r=backup-place-remove" class="inline" data-confirm="<?= $t('Remove {name}? Backups will no longer be sent there. The copies already there stay.', ['name' => $place['name']]) ?>">
  <?= $csrfField ?><input type="hidden" name="id" value="<?= $e($id) ?>">
  <button class="btn btn-danger" type="submit"><?= $t('Remove') ?></button></form>
<?php endif ?>
