<?php
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
use Lou\Content\Visibility;
use Lou\Support\Languages;

$default = $site->defaultLanguage();
$live = rtrim((string) ($baseUrl ?? ''), '/');
$langs = $site->languages();
$many = count($langs) > 1;
$link = static fn (string $show): string => $self . '?r=pages' . ($show !== '' ? '&amp;show=' . $show : '');
$filtered = $show !== '' || $q !== '';
?>
<div class="page-head">
  <h1><?= $t('Pages') ?></h1>
  <span class="muted hide-sm"><?= $many ? $t('{pages} in {languages}', ['pages' => $t->plain('{n} page|{n} pages', ['n' => $counts['']]), 'languages' => $t->plain('{n} language|{n} languages', ['n' => count($langs)])]) : $t('{n} page|{n} pages', ['n' => $counts['']]) ?></span>
  <div class="page-actions">
    <a class="btn" href="<?= $self ?>?r=site-menu"><?= $t('Edit the menu') ?></a>
    <a class="btn btn-primary" href="<?= $self ?>?r=page-new"><?= $t('Add a page') ?></a>
  </div>
</div>
<?php foreach ($warnings as $w): ?><p class="notice notice-warn"><?= $e($w) ?></p><?php endforeach ?>

<div class="list-bar">
  <?php if ($counts['hidden'] > 0 || $counts['missing'] > 0 || $show !== ''): ?>
  <nav class="tabs" aria-label="<?= $t('Filter') ?>">
    <?php foreach (['' => $t('All'), 'hidden' => $t('Hidden'), 'missing' => $t('Missing a translation')] as $k => $label): if ($k !== '' && $counts[$k] === 0 && $show !== $k) { continue; } ?>
    <a href="<?= $link($k) ?>"<?= $show === $k ? ' aria-current="page"' : '' ?>><?= $label ?> <span class="muted"><?= (int) $counts[$k] ?></span></a>
    <?php endforeach ?>
  </nav>
  <?php endif ?>
  <form class="list-search" method="get" action="<?= $self ?>" role="search">
    <input type="hidden" name="r" value="pages"><?php if ($show !== ''): ?><input type="hidden" name="show" value="<?= $e($show) ?>"><?php endif ?>
    <input type="search" name="q" value="<?= $e($q) ?>" placeholder="<?= $t('Find a page') ?>" aria-label="<?= $t('Find a page') ?>" data-filter-rows="#page-list">
  </form>
</div>

<table class="table page-list" id="page-list">
  <thead><tr><th><?= $t('Page') ?></th><th><?= $t('Address') ?></th><?php if ($many): ?><th><?= $t('Languages') ?></th><?php endif ?><th><?= $t('Status') ?></th><th><span class="visually-hidden"><?= $t('Actions') ?></span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
      $main = $r['translations'][$default] ?? reset($r['translations']);
      $isHome = $main->id === 'home';
      $own = Visibility::of($main->data);
      $vis = $main->visibility;
      $edit = $self . '?r=edit&amp;page=' . $e($main->id) . '&amp;lang=' . $e($main->lang);
      $canView = !$main->isSpecial() && $vis !== 'hidden' && $r['published'];
      $titles = array_map(static fn ($p) => $p->title . ' ' . $site->path($p->id, $p->lang), $r['translations']); ?>
    <tr data-find="<?= $e(implode(' ', $titles)) ?>">
      <td class="page-name<?= !$filtered && $r['depth'] > 0 ? ' depth-' . min(4, $r['depth']) : '' ?>">
        <a class="row-title" href="<?= $edit ?>"><?= $isHome ? $t('Home page') : $e($main->title) ?></a>
        <?php if ($isHome): ?><span class="muted small page-note"><?= $e($main->title) ?></span><?php elseif ($main->isSpecial()): ?><span class="muted small page-note"><?= $t('Shown for wrong addresses') ?></span><?php endif ?>
        <?php $pid = $r['id']; require __DIR__ . '/_presence-badge.php' ?>
      </td>
      <td class="page-address"><?= $main->isSpecial() ? '' : $e($site->path($main->id, $main->lang)) ?></td>
      <?php if ($many): ?>
      <td class="page-langs">
        <?php foreach ($langs as $l): if (isset($r['translations'][$l])): $p = $r['translations'][$l]; $off = $p->visibility !== $vis; ?>
        <a class="chip<?= $off ? ' chip-off' : '' ?>" href="<?= $self ?>?r=edit&amp;page=<?= $e($p->id) ?>&amp;lang=<?= $e($l) ?>" title="<?= $e(Languages::native($l) . ': ' . $p->title) ?>"><?= $e(strtoupper($l)) ?><?php if ($off): ?>: <?= $p->visibility === 'hidden' ? $t('hidden') : ($p->visibility === 'unlisted' ? $t('only with the link') : $t('live')) ?><?php endif ?></a>
        <?php else: ?>
        <form class="inline" method="post" action="<?= $self ?>?r=page-language"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="page" value="<?= $e($r['id']) ?>"><input type="hidden" name="lang" value="<?= $e($l) ?>"><button class="chip chip-add" type="submit" title="<?= $t('Not translated yet. Start this version from the texts there are.') ?>"><?= $t('{lang}: add', ['lang' => strtoupper($l)]) ?></button></form>
        <?php endif; endforeach ?>
      </td>
      <?php endif ?>
      <td class="page-status">
        <?php if ($vis === 'hidden'): ?>
        <i class="state-dot"></i> <span title="<?= $t('Not on the live site. It stays here and can be shown again.') ?>"><?= $own === 'hidden' ? $t('Hidden') : $t('Hidden with its parent') ?></span>
        <?php elseif (!$r['published']): ?>
        <i class="state-dot state-dot-warn"></i> <?= $t('Not published yet') ?>
        <?php elseif ($r['changed']): ?>
        <i class="state-dot state-dot-warn"></i> <a href="<?= $self ?>?r=review"><?= $t('Changed in your draft') ?></a>
        <?php elseif ($vis === 'unlisted'): ?>
        <i class="state-dot state-dot-ok"></i> <span title="<?= $t('On the site for anyone with the link, but not in the menu, lists, search or the sitemap.') ?>"><?= $own === 'unlisted' ? $t('Only with the link') : $t('Only with the link, like its parent') ?></span>
        <?php else: ?>
        <i class="state-dot state-dot-ok"></i> <?= $t('Live') ?>
        <?php endif ?>
        <?php if ($r['changed'] && $r['published'] && $vis === 'hidden'): ?><small class="muted"><?= $t('changed in your draft') ?></small><?php elseif ($r['changed'] && $r['published'] && $vis === 'unlisted'): ?><small class="muted"><?= $t('Only with the link') ?></small><?php endif ?>
      </td>
      <td class="page-acts">
        <div class="page-acts-row">
          <a class="btn btn-small hover-act" href="<?= $edit ?>"><?= $t('Edit') ?></a>
          <?php if ($canView): ?><a class="btn btn-small hover-act" href="<?= $e($live . $site->path($main->id, $main->lang)) ?>" target="_blank" rel="noopener"><?= $t('View') ?></a><?php endif ?>
          <details class="more" data-popup>
            <summary class="btn btn-quiet" aria-label="<?= $t('More actions for {title}', ['title' => $main->title]) ?>"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h.01M12 12h.01M19 12h.01"/></svg></summary>
            <div class="more-menu">
              <a href="<?= $edit ?>"><?= $t('Edit') ?></a>
              <?php if ($canView): ?><a href="<?= $e($live . $site->path($main->id, $main->lang)) ?>" target="_blank" rel="noopener"><?= $t('View on the site') ?></a><?php endif ?>
              <?php if (!empty($r['schema'])): ?><a href="<?= $self ?>?r=page-fields&amp;page=<?= $e($main->id) ?>&amp;lang=<?= $e($main->lang) ?>"><?= $t('Page fields') ?></a><?php endif ?>
              <?php if (!$main->isSpecial()): ?><a href="<?= $self ?>?r=page-new&amp;parent=<?= $e($main->id) ?>"><?= $t('Add a page under it') ?></a><?php endif ?>
              <?php if (!$isHome && !$main->isSpecial()): ?>
              <?php foreach ($own === 'hidden' ? ['live' => $t('Show on the site')] : (($own === 'unlisted' ? ['live' => $t('List it again')] : []) + ($vis !== 'hidden' ? ['hidden' => $t('Hide from the site')] : [])) as $to => $label): ?>
              <form method="post" action="<?= $self ?>?r=visibility"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $e($main->id) ?>"><input type="hidden" name="back" value="pages"><input type="hidden" name="visibility" value="<?= $to ?>"><button type="submit"><?= $label ?></button></form>
              <?php endforeach ?>
              <form method="post" action="<?= $self ?>?r=page-duplicate"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="page" value="<?= $e($r['id']) ?>"><button type="submit"><?= $t('Duplicate') ?></button></form>
              <?php if (!empty($r['deletable'])): ?><a class="is-danger" href="<?= $self ?>?r=page-delete&amp;page=<?= $e($r['id']) ?>"><?= $t('Delete…') ?></a><?php endif ?>
              <?php endif ?>
              <p class="muted small">id: <code><?= $e($r['id']) ?></code></p>
            </div>
          </details>
        </div>
      </td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<p class="empty" data-filter-empty<?= $rows === [] ? '' : ' hidden' ?>><?= $t('No page matches.') ?> <a href="<?= $self ?>?r=pages"><?= $t('Show all pages') ?></a></p>

<?php if (!empty($collections)): ?>
<p class="muted"><?= $t('Entries of collections have their own lists:') ?>
  <?php foreach ($collections as $c): ?><a href="<?= $self ?>?r=entries&amp;collection=<?= $e($c['id']) ?>"><?= $e($c['label']) ?></a> (<?= count($c['entries']) ?>) <?php endforeach ?>
</p>
<?php endif ?>
<p class="muted small"><?= $t('New pages and copies start hidden, so you can fill them in first. Hiding a page also hides the pages under it, and visitors who open its address are sent to the page above it.') ?></p>
