<?php
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
// the side menu is declared in _menu.php; Menu::build() keeps what this role sees and marks the current page
// Small stroke icons (24×24 viewBox), drawn with currentColor so they follow the menu colours.
$icons = [
    'home'    => '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
    'layout'  => '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 8h18M3 16h18"/>',
    'file'    => '<path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4"/><path d="M9 12h6M9 16h6"/>',
    'image'   => '<rect x="3" y="4" width="18" height="16" rx="1"/><circle cx="9" cy="10" r="2"/><path d="M3 18l5-5 4 4 3-3 6 6"/>',
    'check'   => '<path d="M4 12l5 5L20 6"/>',
    'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'inbox'   => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
    'mail'    => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 7l9 6 9-6"/>',
    'spark'   => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6"/>',
    'archive' => '<rect x="3" y="4" width="18" height="4"/><path d="M5 8v12h14V8"/><path d="M10 12h4"/>',
    'gear'    => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
    'brush'   => '<path d="M14.5 4.5l5 5L11 18l-5-5z"/><path d="M6 13c-2 0-3 1.5-3 3.5S2 20 2 20s3 .5 5-1 1.5-3 1.5-3"/>',
    'download' => '<path d="M12 4v11M7 10l5 5 5-5"/><path d="M4 19h16"/>',
    'upload'  => '<path d="M12 15V4M7 9l5-5 5 5"/><path d="M4 19h16"/>',
    'ext'     => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v6H4V6h6"/>',
    'menu'    => '<path d="M4 6h16M4 12h16M4 18h16"/>',
    'stack'   => '<rect x="4" y="3" width="16" height="6" rx="1"/><rect x="4" y="11" width="16" height="6" rx="1"/><path d="M6 21h12"/>',
    'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    'tools'   => '<path d="M18.9 2.8A4.5 4.5 0 0 0 13 8.4L3.4 18A1.9 1.9 0 0 0 6 20.6l9.6-9.6a4.5 4.5 0 0 0 5.6-5.9l-2.8 2.8h-2.3V5.6z"/><path d="M10.7 10.7L3.5 3.5M14.7 11.9l5.7 5.7a2 2 0 0 1-2.8 2.8l-5.7-5.7"/>',
    'users'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c0-3.5 3-5.5 7-5.5s7 2 7 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c2.4.6 4 2.4 4 5.5"/>',
];
$menu = Lou\Admin\Menu::build(require __DIR__ . '/_menu.php', (string) ($role ?? ''), $requestQuery ?? ['r' => $route],
    !empty($desktop) ? Lou\Admin\Desktop::SERVER_ONLY : []);
$svg = static fn (string $name): string => '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $icons[$name] . '</svg>';
$siteUrl = rtrim((string) ($baseUrl ?? ''), '/') . '/';
// in maintenance mode the site link hands out a pass, so signed-in people still see the live site (AdminApp::siteLink())
$siteLink = !empty($siteLink) ? $siteLink : (!empty($maintenance) ? $maintenance['siteUrl'] : $siteUrl);
// the admin's frame (menu, notices) for signed-in people; oauth.php's sign-in screens show none of it
$shell = !empty($user) && empty($flow);
?>
<!doctype html>
<html lang="<?= $e($uiLang) ?>"<?php if (!empty($theme)): ?> data-theme="<?= $e($theme) ?>"<?php endif ?><?php if (!empty($accent)): ?> data-accent="<?= $e($accent) ?>"<?php endif ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="<?= $e(!empty($theme) ? $theme : 'light dark') ?>">
<title><?= $e($title) ?> · <?= $e($siteName) ?> · Lou</title>
<?php // the live site's own icon when it has one (Lou\Build\SiteIcon), Lou's otherwise ?>
<link rel="icon" href="<?= $e($tabIcon['href'] ?? $endpoint . '/icon.svg') ?>" type="<?= $e($tabIcon['type'] ?? 'image/svg+xml') ?>">
<link rel="stylesheet" href="<?= $e($endpoint) ?>/admin.css">
<?php if (!empty($refreshUrl)): ?><noscript><meta http-equiv="refresh" content="1;url=<?= $e($refreshUrl) ?>"></noscript><?php endif ?>
</head>
<body class="<?= $shell ? 'shell' : 'guest' ?>" data-csrf="<?= $e($csrf) ?>" data-self="<?= $e($self) ?>" data-date="<?= $e($datePatterns[0]) ?>" data-time="<?= $e($datePatterns[1]) ?>"<?= $dateWords ? ' data-words' : '' ?> data-image-max="<?= (int) ($imageMax ?? 1920) ?>"<?= !empty($updateCheckDue) ? ' data-update-check' : '' ?><?php if ($t->js()): ?> data-i18n="<?= $e(json_encode($t->js(), JSON_UNESCAPED_UNICODE)) ?>"<?php endif ?>>
<?php if ($shell): ?>
<header class="topbar">
  <button class="topbar-toggle" type="button" id="menu-toggle" aria-controls="sidebar" aria-expanded="false"><?= $svg('menu') ?><span class="sr"><?= $t('Menu') ?></span></button>
  <a class="topbar-brand" href="<?= $self ?>?r=dashboard" title="<?= $t('Dashboard') ?>"><img class="brand-icon" src="<?= $e($endpoint) ?>/icon.svg" alt="" width="20" height="20"><?= \Lou\Admin\Brand::wordmark() ?></a>
  <?php if (!empty($desktop)): // Lou Desktop: the copy on this computer, and the site visitors see ?>
  <a class="topbar-site" href="<?= $e($siteLink) ?>" target="_blank" rel="noopener" title="<?= $t('Opens the site as it is on this computer') ?>"><?= $t('Local copy') ?> <?= $svg('ext') ?></a>
  <?php if (!empty($publishedLink)): ?>
  <a class="topbar-site" href="<?= $e($publishedLink) ?>" target="_blank" rel="noopener" title="<?= $t('Opens the published site: {url}', ['url' => $publishedLink]) ?>"><span class="topbar-url"><?= $e((string) preg_replace('#^https?://|/$#i', '', $publishedLink)) ?></span> <?= $svg('ext') ?></a>
  <?php endif ?>
  <?php else: ?>
  <a class="topbar-site" href="<?= $e($siteLink) ?>" target="_blank" rel="noopener"><?= $e($siteName) ?> <?= $svg('ext') ?><span class="sr"><?= $t('(opens the live site)') ?></span></a>
  <?php endif ?>
  <?php if (!empty($desktop) && $toPublish): // one count, whoever made the changes ?>
    <a class="topbar-status" href="<?= $self ?>?r=review" title="<?= $t('Visitors don’t see these changes yet') ?>"><?= $t('{n} change|{n} changes', ['n' => $toPublish]) ?></a>
  <?php elseif ($drafted): ?>
    <a class="topbar-status" href="<?= $self ?>?r=review" title="<?= $t('Visitors don’t see these changes yet') ?>"><span class="hide-sm"><?= $t('Draft') ?>:&nbsp;</span><?= $t('{n} change|{n} changes', ['n' => $drafted]) ?></a>
  <?php elseif ($staged): $waiting = $t('{n} waiting for review', ['n' => $staged]); /* phones: only the count, like the menu's badge */ ?>
    <a class="topbar-status" href="<?= $self ?>?r=review" title="<?= $waiting ?>" aria-label="<?= $waiting ?>"><span class="hide-sm"><?= $waiting ?></span><span class="count" aria-hidden="true"><?= (int) $staged ?></span></a>
  <?php endif ?>
  <span class="topbar-spacer"></span>
  <?php if (!empty($maintenance)): ?>
    <?php $maintTitle = $t('The site is down for visitors: they see the maintenance page.') ?>
    <?php if ($role === 'admin'): ?>
      <a class="topbar-maint is-on" href="<?= $self ?>?r=maintenance" title="<?= $maintTitle ?>"><span class="switch" aria-hidden="true"></span><span class="maint-label"><span class="label-long"><?= $t('Maintenance on') ?></span><span class="label-short"><?= $t('Maintenance') ?></span><?= $svg('tools') ?></span></a>
    <?php else: ?>
      <span class="topbar-maint is-on" title="<?= $maintTitle ?>"><span class="switch" aria-hidden="true"></span><span class="maint-label"><span class="label-long"><?= $t('Maintenance on') ?></span><span class="label-short"><?= $t('Maintenance') ?></span><?= $svg('tools') ?></span></span>
    <?php endif ?>
  <?php endif ?>
  <?php if (!empty($mcpState) && ($mcpState['enabled'] || $role === 'admin')): $mcpOn = $mcpState['enabled']; ?>
    <?php // MCP status (Users → AI assistants), the same switch as maintenance: admins always see it (it often needs turning on) and click it for Users → AI assistants; editors only see it while it is on ?>
    <span class="topbar-mcp<?= $mcpOn ? ' is-on' : '' ?>">
      <?php $label = '<span class="switch" aria-hidden="true"></span><span class="label-long">' . $t('MCP access') . '</span><span class="label-short">MCP</span><span class="sr">: ' . ($mcpOn ? $t('On') : $t('Off')) . '</span>'
          . ($mcpOn && $mcpState['until'] ? '<span class="hide-sm">&nbsp;' . $t('until {!time}', ['time' => $time($mcpState['until'])]) . '</span>' : ''); ?>
      <?php if ($role === 'admin'): ?>
        <a href="<?= $self ?>?r=assistants#mcp" title="<?= $mcpOn ? $t('Assistants can connect to this site. Click for MCP settings.') : $t('Assistants can\'t connect to this site. Click for MCP settings.') ?>"><?= $label ?></a>
      <?php else: ?>
        <span class="topbar-mcp-label" title="<?= $t('Assistants can connect to this site.') ?>"><?= $label ?></span>
      <?php endif ?>
    </span>
  <?php endif ?>
  <?php if (!empty($desktop)): // Lou Desktop: one person, no account to sign out of ?>
  <a class="topbar-user" href="<?= $self ?>?r=profile" title="<?= $t('Your profile and preferences') ?>"><?= $t('Profile') ?></a>
  <?php else: ?>
  <details class="topbar-account" data-popup>
    <summary aria-label="<?= $t('Your account') ?>: <?= $e($user) ?>"><span class="avatar" aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($user, 0, 1))) ?></span><span class="topbar-name"><?= $e($user) ?></span></summary>
    <div class="account-menu">
      <p><strong><?= $e($user) ?></strong> <span class="topbar-role"><?= $e(mb_strtolower($roleName($role))) ?></span></p>
      <a href="<?= $self ?>?r=profile"><?= $t('Your profile and preferences') ?></a>
      <form method="post" action="<?= $self ?>?r=logout">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <button type="submit"><?= $t('Log out') ?></button>
      </form>
    </div>
  </details>
  <?php endif ?>
</header>
<nav class="sidebar" id="sidebar" aria-label="<?= $t('Admin menu') ?>">
  <ul>
  <?php foreach ($menu as $item):
      if ($item === '-'): ?><li class="sep" role="separator"></li><?php continue; endif;
      $sub = $item['children']; ?>
    <li<?= $sub ? ' class="has-sub' . ($item['open'] ? ' open' : '') . '"' : '' ?>><a href="<?= $self ?>?<?= $e($item['href']) ?>"<?= $item['current'] ? ' aria-current="page"' : '' ?>><?= $svg($item['icon']) ?><span><?= $e($item['label']) ?></span><?php if ($item['count']): ?><span class="count" title="<?= $e($item['title'] ?? '') ?>"><?= $item['count'] ?></span><?php endif ?></a>
    <?php if ($sub): ?>
      <ul class="sub" aria-label="<?= $e($item['label']) ?>">
      <?php foreach ($sub as $c): ?>
        <li><a href="<?= $self ?>?<?= $e($c['href']) ?>"<?= $c['current'] ? ' aria-current="page"' : '' ?>><span><?= $e($c['label']) ?></span><?php if ($c['count']): ?><span class="count" title="<?= $e($c['title'] ?? '') ?>"><?= $c['count'] ?></span><?php endif ?></a></li>
      <?php endforeach ?>
      </ul>
    <?php endif ?></li>
  <?php endforeach ?>
  <?php // phones: the top bar has no room for the account, so Log out sits at the end of the menu ?>
  <?php if (empty($desktop)): ?>
  <li class="sep side-account" role="separator"></li>
  <li class="side-account"><form method="post" action="<?= $self ?>?r=logout">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <button class="side-logout" type="submit"><?= $t('Log out') ?> <small><?= $e($user) ?></small></button>
  </form></li>
  <?php endif ?>
  </ul>
</nav>
<div class="menu-shade" id="menu-shade"></div>
<?php endif ?>
<main class="<?= $shell ? 'content' : 'wrap' ?>">
<?php if ($shell && !empty($baseUrlMissing) && $route === 'dashboard'): // on the Dashboard only, as something left to do: nothing is broken without it ?>
  <div class="notice notice-warn"><strong><?= $t('The site address is not set.') ?></strong> <?= empty($desktop) ? $t('The sitemap, search engine links and the bridge URL need it.') : $t('The sitemap and search engine links need it.') ?>
    <?php if ($role === 'admin'): ?><a href="<?= $self ?>?r=settings"><?= $t('Set it in Settings') ?></a>.<?php else: ?><?= $t('Ask an admin to set it under Settings.') ?><?php endif ?></div>
<?php endif ?>
<?php if ($shell && !empty($needsRebuild) && !in_array($route, ['rebuild', 'updates'], true)): ?>
  <div class="notice notice-warn"><strong><?= $t('Lou {version} is installed.', ['version' => $louVersion]) ?></strong> <?= $t('Rebuild the site once so it uses this version.') ?>
    <?php if ($role === 'admin'): ?><form method="post" action="<?= $self ?>?r=rebuild" class="inline"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><button class="btn" type="submit"><?= $t('Rebuild now') ?></button></form>
    <?php else: ?><?= $t('Ask an admin to rebuild it under Updates.') ?><?php endif ?></div>
<?php endif ?>
<?php if ($shell && !empty($activeJob) && $route !== 'job'): /** @var Lou\Build\Job $activeJob */ ?>
  <?php $jobVars = ['user' => $who($activeJob->by()), 'percent' => $activeJob->percent()]; $rebuild = $activeJob->kind() === Lou\Build\Job::REBUILD ?>
  <?php if ($activeJob->paused()): ?>
  <div class="notice notice-warn"><strong><?= $rebuild ? $t('A rebuild started by {user} isn\'t finished ({percent}%).', $jobVars) : $t('A publish started by {user} isn\'t finished ({percent}%).', $jobVars) ?></strong>
    <?= $t('The live site is unchanged until it is done.') ?>
    <a class="btn" href="<?= $self ?>?r=job&amp;job=<?= $e($activeJob->id) ?>"><?= $t('Continue') ?></a>
    <form method="post" action="<?= $self ?>?r=job-cancel" class="inline" data-confirm="<?= $t('Stop and throw away this unfinished build? The live site stays as it is.') ?>"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="job" value="<?= $e($activeJob->id) ?>"><button class="btn" type="submit"><?= $t('Cancel') ?></button></form></div>
  <?php else: ?>
  <div class="notice"><strong><?= $rebuild ? $t('The site is being rebuilt ({percent}%).', $jobVars) : $t('Changes are being published ({percent}%).', $jobVars) ?></strong>
    <a href="<?= $self ?>?r=job&amp;job=<?= $e($activeJob->id) ?>"><?= $t('Show progress') ?></a></div>
  <?php endif ?>
<?php endif ?>
<?php if (!empty($flash)): ?><div class="notice notice-ok" role="status"><?= $e($flash) ?></div><?php endif ?>
<?= $content ?>
</main>
<script src="<?= $e($endpoint) ?>/admin.js" defer></script>
<?php foreach (Lou\Admin\Scripts::for($content) as $script): ?><script src="<?= $e($endpoint) ?>/<?= $e($script) ?>" defer></script>
<?php endforeach ?>
</body>
</html>
