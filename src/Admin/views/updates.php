<?php
/** @var callable $e */
use Lou\Admin\FoldCard;
?>
<div class="page-head"><h1><?= $t('Updates') ?></h1></div>
<p class="lead"><?= $t('Updating changes Lou itself only. Your content, images, design, form submissions, settings and passwords stay as they are, and the site keeps running.') ?> <a href="<?= $self ?>?r=theme"><?= $t('The site\'s look is changed under Theme.') ?></a></p>

<section class="widget settings-section">
  <h2>Lou <?= $e($version) ?><?php if ($sameAs !== ''): ?> <small class="muted"><?= $t('same as release {version}', ['version' => $sameAs]) ?></small><?php endif ?></h2>
  <?php if ($updated && !empty($updated['back'])): ?>
    <div class="alert alert-ok"><?= $t('Went back from {from} to {to} on {!time}.', ['from' => $updated['from'], 'to' => $updated['to'], 'time' => $time((string) $updated['at'])]) ?></div>
  <?php elseif ($updated): ?>
    <div class="alert alert-ok"><?= $t('Updated from {from} to {to} on {!time}.', ['from' => $updated['from'], 'to' => $updated['to'], 'time' => $time((string) $updated['at'])]) ?><?= empty($updated['signed']) ? ' ' . $t('The zip was not signed.') : '' ?></div>
  <?php endif ?>
  <?php if ($needsBuild): ?>
    <div class="notice notice-warn"><strong><?= $t('Rebuild the site once so it uses this version.') ?></strong>
      <form method="post" action="<?= $self ?>?r=rebuild" class="inline"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="btn btn-primary" type="submit"<?= $jobWaiting ? ' disabled aria-describedby="update-job"' : '' ?>><?= $t('Rebuild now') ?></button></form></div>
  <?php endif ?>
  <?php if ($blocked): ?>
    <p><?= $e($blocked) ?></p>
  <?php else: ?>
    <?php if ($channel === 'candidates'): ?>
      <div class="alert"><?= $t('This install follows <strong>release candidates</strong> too: versions that are tried out before a release, signed like releases. <code>.env.php</code> sets this (<code>update_channel</code>).') ?></div>
    <?php endif ?>
    <?php if ($channel === 'main'): ?>
      <div class="alert"><?= $t('This install follows the <strong>main branch</strong>: pre-release builds with the newest changes, signed like releases but less tested. <code>.env.php</code> sets this (<code>update_channel</code>).') ?></div>
    <?php endif ?>
    <details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
      <p class="muted"><?= $t('The update replaces Lou\'s code, then the site is rebuilt with it.') ?> <?= $signed ? $t('Every update zip is checked against Lou’s release signature.') : $t('This install does not check release signatures yet (no release key), only that the files match the zip’s own list.') ?></p>
      <?php if ($commit !== ''): ?>
        <p class="muted"><?= $t('Built from commit {commit}.', ['commit' => substr($commit, 0, 12)]) ?><?php if ($sameAs !== ''): ?> <?= $t('Release {version} was made from the same commit, so this build has exactly its code.', ['version' => $sameAs]) ?><?php endif ?></p>
      <?php endif ?>
      <?php if ($channel === 'main'): ?>
        <p class="muted"><?= $t('Releases are made from the main branch, so the newest main build always has everything a release has. This install is never offered a release, only newer main builds, and not a build of the commit it already runs.') ?></p>
      <?php endif ?>
    </details>

    <?php if ($jobWaiting): /** @var Lou\Build\Job $jobWaiting */ ?>
      <div class="notice notice-warn" id="update-job"><strong><?= $jobWaiting->kind() === Lou\Build\Job::REBUILD ? $t('Finish the rebuild first.') : $t('Finish the publish first.') ?></strong>
        <?= $t('It isn\'t done yet, so the live site doesn\'t show it. Lou can be updated once it is finished or cancelled.') ?>
        <a class="btn" href="<?= $self ?>?r=job&amp;job=<?= $e($jobWaiting->id) ?>"><?= $jobWaiting->paused() ? $t('Continue') : $t('Show progress') ?></a></div>
    <?php endif ?>
    <?php if ($checkError): ?><div class="alert alert-error"><?= $e($checkError) ?></div><?php endif ?>
    <?php if ($check): ?>
      <?php if (!empty($check['newer']) && (string) $check['version'] !== $version && ($check['channel'] ?? 'stable') === $channel): ?>
        <div class="alert"><strong><?= $t('Lou {version} is available.', ['version' => $check['version']]) ?></strong> <a href="<?= $e($check['page']) ?>" target="_blank" rel="noopener"><?= $t('What’s new') ?></a></div>
        <form method="post" action="<?= $self ?>?r=update" class="inline" data-confirm="<?= $t('Update Lou to {version}? A backup first is a good idea.', ['version' => $check['version']]) ?>">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button class="btn btn-primary" type="submit"<?= $jobWaiting ? ' disabled aria-describedby="update-job"' : '' ?>><?= $t('Update to {version}', ['version' => $check['version']]) ?></button>
        </form>
      <?php else: ?>
        <p><?= $t('You have the latest version (checked {!time}).', ['time' => $time((string) $check['checked'])]) ?></p>
      <?php endif ?>
    <?php endif ?>
    <?php if ($check && !empty($check['major']) && ($check['channel'] ?? 'stable') === $channel && ($check['current'] ?? '') === $version): ?>
      <div class="notice"><strong><?= $t('Lou {version} is out: a new major version.', ['version' => (string) $check['major']['version']]) ?></strong>
        <?= $t('It can need changes to the site first, so it is not installed from here with one click.') ?> <a href="<?= $e((string) $check['major']['page']) ?>" target="_blank" rel="noopener"><?= $t('What changes') ?></a>.
        <?= $t('To move to it, download its zip there and upload it under “Upload a release” with “Allow a new major version” ticked.') ?></div>
    <?php endif ?>
    <form method="post" action="<?= $self ?>?r=update-check" class="inline">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <button class="btn" type="submit"><?= $t('Check for updates') ?></button>
    </form>

    <?php if ($previous): ?>
    <details class="fold" id="go-back"><summary><h3><?= $t('Go back to Lou {version}', ['version' => $previous['version']]) ?></h3> <small class="muted"><?= $t('if something stopped working since the update') ?></small></summary>
    <p><?= $t('This puts back the version that ran before the last update ({!time}). Your content, settings and form messages stay as they are now.', ['time' => $time($previous['at'])]) ?></p>
    <p class="muted"><?= $t('Newer versions also fix security problems, so update again once the problem is solved.') ?></p>
    <form method="post" action="<?= $self ?>?r=update-back" data-confirm="<?= $t('Go back to Lou {version}? The site has to be rebuilt afterwards.', ['version' => $previous['version']]) ?>">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <p><button class="btn" type="submit"<?= $jobWaiting ? ' disabled aria-describedby="update-job"' : '' ?>><?= $t('Go back to {version}', ['version' => $previous['version']]) ?></button></p>
    </form>
    <details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
      <p class="muted"><?= $t('Lou keeps the code it replaced in <code>var/previous/</code>. Official plugins go back with it only if their newer version doesn’t run on the older Lou. If the admin stops opening after an update, run this in the install folder:') ?></p>
      <?= Lou\Admin\CopyField::text('update-back-cli', 'php var/previous/lou update --back --root=.', $t('Copy {what}', ['what' => 'php var/previous/lou update --back --root=.']), $t('Copy')) ?>
    </details>
    </details>
    <?php endif ?>

    <details class="fold"><summary><h3><?= $t('Upload a release') ?></h3> <small class="muted"><?= $t('for servers that can\'t reach GitHub') ?></small></summary>
    <p class="muted"><?= $t('For servers that can\'t reach GitHub: download <code>lou-&lt;version&gt;.zip</code> from the {!releases} and upload it here (up to {max}). Unpacking the zip over the install with FTP works too, then rebuild here.', ['max' => $maxUpload, 'releases' => '<a href="' . $e($releases) . '" target="_blank" rel="noopener">' . $t('releases page') . '</a>']) ?></p>
    <form method="post" action="<?= $self ?>?r=update-upload" enctype="multipart/form-data" class="stack">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <?= Lou\Admin\FileDrop::html($t('Release zip'), $t('Drop the file here, or choose it.'), $t('Choose file'), ['name' => 'release', 'accept' => '.zip', 'required' => true]) ?>
      <label class="check"><input type="checkbox" name="allow_older" value="1"> <?= $t('Allow an older version (going back after a bad update)') ?></label>
      <label class="check"><input type="checkbox" name="allow_major" value="1"> <?= $t('Allow a new major version (after reading what changes in it)') ?></label>
      <?php if ($unsignedAllowed): ?><p class="muted"><?= $t('Unsigned zips (test builds) are allowed on this install by <code>.env.php</code>. You’ll see a security warning and confirm before one is installed.') ?></p><?php endif ?>
      <p><button class="btn" type="submit"<?= $jobWaiting ? ' disabled aria-describedby="update-job"' : '' ?>><?= $t('Upload and update') ?></button></p>
    </form>
    </details>
  <?php endif ?>

</section>

<?php if (!$blocked && $channel !== 'main'): // Git installs and main builds get no update emails (Lou\Setup\UpdateNotice) ?>
<div class="fold-cards">
<?= FoldCard::open('update-emails', $t('Update emails'), $emails['address'] !== ''
    ? $t('New versions of Lou are emailed to {email}.', ['email' => $emails['address']])
    : $t('Off. A new version only shows as a badge in the admin.'),
    $emails['address'] !== '' ? [$t('On'), 'ok'] : [$t('Off'), 'muted'], $emails['saved']) ?>
  <?php if ($emails['saved']): ?><div class="alert alert-ok"><?= $t('Update email settings saved.') ?></div><?php endif ?>
  <p><?= $t('Get an email when a new version of Lou is out, with what’s new in it. One email per version.') ?></p>
  <?php if (!$mailReady): ?><div class="alert alert-error"><?= $t('Emails can’t be sent yet. Set them up on Settings → Email first.') ?> <a href="<?= $self ?>?r=email"><?= $t('Email') ?></a></div><?php endif ?>
  <form method="post" action="<?= $self ?>?r=update-email" class="stack">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <label><?= $t('Email new versions to') ?> <input type="email" name="email" value="<?= $e($emails['address']) ?>" maxlength="200" placeholder="developer@example.com" autocomplete="off"></label>
    <p class="muted"><?= $t('Leave the address empty to turn emails off.') ?><?php if ($emails['sent']): ?> <?= $t('Last email: {!time}.', ['time' => $time($emails['sent'])]) ?><?php endif ?></p>
    <p><button class="btn btn-primary" type="submit"><?= $t('Save') ?></button></p>
  </form>
  <details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
    <p class="muted"><?= $t('With an address set, Lou looks for a new version once a day when someone uses the admin, sends a form or connects an assistant. If the site can go days without any of these, add this as a daily cron job, with the full path of the install folder:') ?></p>
    <?= Lou\Admin\CopyField::text('update-notify-cli', 'php lou update --notify', $t('Copy {what}', ['what' => 'php lou update --notify']), $t('Copy')) ?>
  </details>
<?= FoldCard::close() ?>
</div>
<?php endif ?>

<section class="widget settings-section" id="rebuild">
  <h2><?= $t('Rebuild the live site') ?></h2>
  <p class="muted"><?= $t('Builds every page of the live site again from what is already published. Nothing new is published and no content changes. Use it after a Lou update, after files were changed on the server (for example over FTP), or when a page looks out of date.') ?></p>
  <form method="post" action="<?= $self ?>?r=rebuild" class="inline">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <button class="btn" type="submit"<?= $jobWaiting ? ' disabled aria-describedby="update-job"' : '' ?>><?= $t('Rebuild the live site') ?></button>
  </form>
  <details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
    <p class="muted"><?= $t('Lou renders every page from <code>site/</code> (content, templates, settings) into a new folder and swaps it in only when it is finished, so visitors never see a half-built site. Big sites are built in parts with a progress bar. If the page is left, the rebuild waits and can be continued from any admin page.') ?></p>
    <p class="muted"><?= $t('Changes waiting for review are not included: they go live when they are published on Review. Preview links are rebuilt after it.') ?></p>
    <p class="muted"><?= $t('The same from the command line, in the install folder:') ?></p>
    <?= Lou\Admin\CopyField::text('rebuild-cli', 'php lou build', $t('Copy {what}', ['what' => 'php lou build']), $t('Copy')) ?>
  </details>
</section>

<?php if (!empty($pluginUpdates)): ?>
<section class="widget settings-section">
  <h2><?= $t('Plugin updates') ?></h2>
  <ul>
    <?php foreach ($pluginUpdates as $p): ?>
      <li><?= $t('{name}: {from} → {to}', ['name' => $p['name'], 'from' => $p['from'], 'to' => $p['to']]) ?></li>
    <?php endforeach ?>
  </ul>
  <p><a class="btn btn-primary" href="<?= $self ?>?r=plugins"><?= $t('Update on the Plugins page') ?></a></p>
</section>
<?php endif ?>
