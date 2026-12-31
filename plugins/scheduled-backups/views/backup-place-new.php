<?php
/** Backups → Scheduled backups → Add a place: which kind. @var callable $e @var Lou\Admin\I18n $t @var array<string, string> $types */
$about = [
    'sftp'    => $t('Any server you can reach over SSH: another hosting account, a NAS, a VPS.'),
    'ftp'     => $t('Another hosting account or a NAS with FTP. Encrypted (FTPS) unless you say otherwise.'),
    's3'      => $t('Amazon S3, Cloudflare R2, Backblaze B2, Hetzner, Wasabi and others that work the same way.'),
    'webdav'  => $t('Nextcloud, ownCloud, a Synology and other storage with a WebDAV address.'),
    'dropbox' => $t('A folder of its own in your Dropbox. Needs a free Dropbox app key, set up once.'),
    'drive'   => $t('A folder of its own in your Google Drive. Needs a free Google client ID, set up once.'),
];
?>
<div class="page-head"><h1><?= $t('Add a place') ?></h1>
  <div class="page-actions"><a class="btn" href="<?= $self ?>?r=scheduled-backups"><?= $t('Scheduled backups') ?></a></div>
</div>
<p class="lead muted"><?= $t('Where should copies of the backups go?') ?></p>
<table class="table list">
  <thead><tr><th><?= $t('Place') ?></th><th><span class="sr"><?= $t('Actions') ?></span></th></tr></thead>
  <tbody>
  <?php foreach ($types as $type => $name): ?>
  <tr><td><strong><?= $e($name) ?></strong><br><small class="muted"><?= $about[$type] ?></small></td>
    <td class="cell-actions"><a class="btn" href="<?= $self ?>?r=backup-place&amp;type=<?= $e($type) ?>"><?= $t('Set up') ?></a></td></tr>
  <?php endforeach ?>
  </tbody>
</table>
