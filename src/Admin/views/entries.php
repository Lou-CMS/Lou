<?php
/** @var callable $e */
/** @var Lou\Admin\I18n $t */
/** @var Lou\Content\Collection $collection */
$live = rtrim((string) ($baseUrl ?? ''), '/');
$cid = $collection->id;
$link = static fn (array $params): string => $self . '?' . http_build_query(array_filter($params + ['r' => 'entries', 'collection' => $cid], fn ($v) => $v !== '' && $v !== null), '', '&amp;', PHP_QUERY_RFC3986);
$current = ['lang' => $lang, 'term' => $term, 'q' => $q, 'tab' => $tab];
$all = array_sum($counts);
$typeNames = [
    'text' => $t->plain('Short text'), 'textarea' => $t->plain('Longer text'), 'rich' => $t->plain('Formatted text'), 'number' => $t->plain('Number'),
    'date' => $t->plain('Date'), 'datetime' => $t->plain('Date and time'), 'boolean' => $t->plain('Yes or no'), 'select' => $t->plain('Choice'),
    'image' => $t->plain('Image'), 'gallery' => $t->plain('Images'), 'link' => $t->plain('Link'), 'url' => $t->plain('Web address'),
    'email' => $t->plain('Email address'), 'entry' => $t->plain('Link to an entry'), 'list' => $t->plain('Repeating rows'), 'group' => $t->plain('Group of fields'),
    'video' => $t->plain('Video'), 'file' => $t->plain('File to download'), 'oembed' => $t->plain('Embedded video or audio'), 'html' => $t->plain('HTML'),
];
?>
<div class="page-head">
  <h1><?= $e($label) ?></h1>
  <a class="btn btn-primary" href="<?= $self ?>?r=entry&amp;collection=<?= $e($cid) ?>&amp;new=1&amp;lang=<?= $e($lang) ?>"><?= $t('Add new') ?></a>
  <span class="muted hide-sm"><?= $t('{n} entry|{n} entries', ['n' => $all]) ?></span>
</div>
<?php if ($siteError): ?><p class="notice notice-warn"><?= $t('The site can\'t be built with your draft right now:') ?> <?= $e($siteError) ?></p><?php endif ?>

<div class="list-bar">
  <?php if ($counts['hidden'] + $counts['unlisted'] > 0 || $tab !== ''): ?>
  <nav class="tabs" aria-label="<?= $t('Show') ?>">
    <?php foreach (['' => [$t('All'), $all], 'live' => [$t('Live'), $counts['live']], 'unlisted' => [$t('Only with the link'), $counts['unlisted']], 'hidden' => [$t('Hidden'), $counts['hidden']]] as $k => [$name, $n]): if ($k !== '' && $n === 0 && $tab !== $k) { continue; } ?>
    <a href="<?= $link(['tab' => $k] + $current) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= $name ?> <span class="muted"><?= (int) $n ?></span></a>
    <?php endforeach ?>
  </nav>
  <?php endif ?>
  <form class="list-search list-filters" method="get" action="<?= $self ?>" role="search" data-autosubmit>
    <input type="hidden" name="r" value="entries">
    <input type="hidden" name="collection" value="<?= $e($cid) ?>">
    <?php if ($tab !== ''): ?><input type="hidden" name="tab" value="<?= $e($tab) ?>"><?php endif ?>
    <?php if (count($languages) > 1): ?>
    <select name="lang" aria-label="<?= $t('Language') ?>"><?php foreach ($languages as $l): ?><option value="<?= $e($l) ?>"<?= $l === $lang ? ' selected' : '' ?>><?= $e(Lou\Support\Languages::native($l)) ?></option><?php endforeach ?></select>
    <?php endif ?>
    <?php if ($terms): ?>
    <select name="term" aria-label="<?= $t('Show') ?>">
      <option value=""><?= $t('All entries') ?></option>
      <?php foreach ($terms as $tid => $tx): ?><optgroup label="<?= $e($tx['label']) ?>"><?php foreach ($tx['terms'] as $tm): ?><option value="<?= $e("$tid:{$tm->id}") ?>"<?= $term === "$tid:{$tm->id}" ? ' selected' : '' ?>><?= $e($tm->name) ?></option><?php endforeach ?></optgroup><?php endforeach ?>
    </select>
    <?php endif ?>
    <input type="search" name="q" value="<?= $e($q) ?>" placeholder="<?= $t('Find an entry') ?>" aria-label="<?= $t('Find an entry') ?>"<?= $pages === 1 ? ' data-filter-rows="#entry-list"' : '' ?>>
  </form>
</div>

<?php if ($rows === []): ?>
  <div class="empty">
  <?php if ($all === 0 && $term === '' && $q === ''): ?>
    <p><strong><?= $t('No entries yet.') ?></strong></p><p class="muted"><?= $t('Add the first one, or ask your assistant to add some.') ?></p>
    <p><a class="btn" href="<?= $self ?>?r=entry&amp;collection=<?= $e($cid) ?>&amp;new=1&amp;lang=<?= $e($lang) ?>"><?= $t('Add new') ?></a></p>
  <?php else: ?><p><strong><?= $t('No entries match.') ?></strong></p><?php endif ?>
  </div>
<?php else: ?>
<table class="table page-list entry-list" id="entry-list">
  <thead><tr><th class="col-check"><span class="visually-hidden"><?= $t('Select') ?></span></th><th><?= $t('Title') ?></th><?php if ($sortField): ?><th><?= $e($sortLabel) ?></th><?php endif ?><?php if ($terms): ?><th><?= $t('Terms') ?></th><?php endif ?><?php if (count($languages) > 1): ?><th><?= $t('Languages') ?></th><?php endif ?><th><?= $t('Status') ?></th><th><span class="visually-hidden"><?= $t('Actions') ?></span></th></tr></thead>
  <tbody>
  <?php $sortType = $collection->fields->defs[$sortField ?? '']['type'] ?? '';
  foreach ($rows as $r):
      $m = $r['main'];
      $vis = $r['visibility'];
      $own = $r['own'];
      $key = $cid . '/' . $r['id'];
      $form = $self . '?r=entry&amp;collection=' . $e($cid) . '&amp;id=' . $e($r['id']) . '&amp;lang=' . $e($m->lang);
      $view = $r['url'] !== null && !$r['new'] && $vis !== 'hidden' ? $live . $r['url'] : null;
      $sort = is_scalar($r['sort']) ? (string) $r['sort'] : '';
      $when = in_array($sortType, ['date', 'datetime'], true) ? $fieldDate($sort) : $e($sort); ?>
    <tr data-find="<?= $e(implode(' ', array_map(static fn ($x) => $x->title, $r['translations'])) . ' ' . $r['id']) ?>">
      <td class="col-check"><input type="checkbox" name="ids[]" value="<?= $e($key) ?>" form="bulk" aria-label="<?= $t('Select “{title}”', ['title' => $m->title]) ?>"></td>
      <td class="page-name">
        <a class="row-title" href="<?= $form ?>"><?= $e($m->title) ?></a>
        <?php $pid = $key; require __DIR__ . '/_presence-badge.php' ?>
      </td>
      <?php if ($sortField): ?><td class="entry-sort"><?= $when ?></td><?php endif ?>
      <?php if ($terms): ?><td class="entry-terms"><?php foreach ($m->terms as $tid => $ids): foreach ($ids as $tmid): $tm = $terms[$tid]['terms'][$tmid] ?? null; if ($tm): ?><a class="chip" href="<?= $link(['term' => "$tid:$tmid", 'lang' => $lang]) ?>"><?= $e($tm->name) ?></a> <?php endif; endforeach; endforeach ?></td><?php endif ?>
      <?php if (count($languages) > 1): ?><td class="page-langs"><?php foreach ($languages as $l): $to = $self . '?r=entry&amp;collection=' . $e($cid) . '&amp;id=' . $e($r['id']) . '&amp;lang=' . $e($l); ?><?php if (isset($r['translations'][$l])): ?><a class="chip" href="<?= $to ?>" title="<?= $e(Lou\Support\Languages::native($l) . ': ' . $r['translations'][$l]->title) ?>"><?= $e(strtoupper($l)) ?></a> <?php else: ?><a class="chip chip-add" href="<?= $to ?>" title="<?= $t('Add this language') ?>"><?= $t('{lang}: add', ['lang' => strtoupper($l)]) ?></a> <?php endif ?><?php endforeach ?></td><?php endif ?>
      <td class="page-status">
        <?php if ($vis === 'hidden'): ?>
        <i class="state-dot"></i> <span title="<?= $t('Not on the live site. It stays here and can be shown again.') ?>"><?= $own === 'hidden' ? $t('Hidden') : $t('Hidden with its parent') ?></span>
        <?php elseif ($r['new']): ?>
        <i class="state-dot state-dot-warn"></i> <?= $t('Not published yet') ?>
        <?php elseif ($r['state'] !== 'live'): ?>
        <i class="state-dot state-dot-warn"></i> <a href="<?= $self ?>?r=review"><?= $r['state'] === 'draft' ? $t('Changed in your draft') : $t('Waiting for review') ?></a>
        <?php elseif ($vis === 'unlisted'): ?>
        <i class="state-dot state-dot-ok"></i> <span title="<?= $t('On the site for anyone with the link, but not in the menu, lists, search or the sitemap.') ?>"><?= $own === 'unlisted' ? $t('Only with the link') : $t('Only with the link, like its parent') ?></span>
        <?php else: ?>
        <i class="state-dot state-dot-ok"></i> <?= $t('Live') ?>
        <?php endif ?>
        <?php if ($when !== ''): /* phones have no column for it */ ?><span class="entry-when">· <?= $when ?></span><?php endif ?>
      </td>
      <td class="page-acts">
        <div class="page-acts-row">
          <a class="btn btn-small hover-act" href="<?= $form ?>"><?= $t('Edit') ?></a>
          <?php if ($view !== null): ?><a class="btn btn-small hover-act" href="<?= $e($view) ?>" target="_blank" rel="noopener"><?= $t('View') ?></a><?php endif ?>
          <details class="more" data-popup>
            <summary class="btn btn-quiet" aria-label="<?= $t('More actions for {title}', ['title' => $m->title]) ?>"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h.01M12 12h.01M19 12h.01"/></svg></summary>
            <div class="more-menu">
              <a href="<?= $form ?>"><?= $t('Edit') ?></a>
              <?php if ($r['url'] !== null): ?><a href="<?= $self ?>?r=edit&amp;page=<?= $e($key) ?>&amp;lang=<?= $e($m->lang) ?>"><?= $t('Edit on the page') ?></a><?php endif ?>
              <?php if ($view !== null): ?><a href="<?= $e($view) ?>" target="_blank" rel="noopener"><?= $t('View on the site') ?></a><?php endif ?>
              <?php foreach ($own === 'hidden' ? ['live' => $t('Show on the site')] : (($own === 'unlisted' ? ['live' => $t('List it again')] : []) + ($vis !== 'hidden' ? ['hidden' => $t('Hide from the site')] : [])) as $to => $name): ?>
              <form method="post" action="<?= $self ?>?r=visibility"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= $e($key) ?>"><input type="hidden" name="back" value="entries"><input type="hidden" name="collection" value="<?= $e($cid) ?>"><input type="hidden" name="tab" value="<?= $e($tab) ?>"><input type="hidden" name="visibility" value="<?= $to ?>"><button type="submit"><?= $name ?></button></form>
              <?php endforeach ?>
              <form method="post" action="<?= $self ?>?r=entry-duplicate"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="collection" value="<?= $e($cid) ?>"><input type="hidden" name="id" value="<?= $e($r['id']) ?>"><button type="submit"><?= $t('Duplicate') ?></button></form>
              <form method="post" action="<?= $self ?>?r=entry-delete"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="collection" value="<?= $e($cid) ?>"><input type="hidden" name="id" value="<?= $e($r['id']) ?>"><button class="is-danger" type="submit" data-confirm="<?= $t('Delete “{title}” in every language? It disappears from the site when your changes are published. To take it off the site for now and keep it, use Hide instead.', ['title' => $m->title]) ?>"><?= $t('Delete…') ?></button></form>
              <p class="muted small">id: <code><?= $e($r['id']) ?></code></p>
            </div>
          </details>
        </div>
      </td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<p class="empty" data-filter-empty hidden><?= $t('No entries match.') ?></p>
<form id="bulk" method="post" action="<?= $self ?>?r=visibility" class="media-bulk entry-bulk">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="back" value="entries"><input type="hidden" name="collection" value="<?= $e($cid) ?>"><input type="hidden" name="tab" value="<?= $e($tab) ?>">
  <span class="media-bulk-count"><?= $t('With the ticked entries:') ?></span>
  <button class="btn btn-small" type="submit" name="visibility" value="hidden"><?= $t('Hide') ?></button>
  <button class="btn btn-small" type="submit" name="visibility" value="live"><?= $t('Show on the site') ?></button>
</form>
<?php if ($pages > 1): ?>
<nav class="filters" aria-label="<?= $t('Pages') ?>">
  <?php for ($n = 1; $n <= $pages; $n++): ?><a href="<?= $link($current + ['p' => $n]) ?>"<?= $n === $pageNo ? ' aria-current="page"' : '' ?>><?= $n ?></a><?php endfor ?>
</nav>
<?php endif ?>
<?php endif ?>

<?php if (!empty($reorder) && count($reorder['entries']) > 1): ?>
<details class="fold fold-small"><summary><?= $t('Change the order') ?></summary>
  <?php require __DIR__ . '/_reorder.php' ?>
</details>
<?php endif ?>

<details class="fold fold-small"><summary><?= $t('Fields of this collection') ?></summary>
  <p class="muted"><?= $t('What every entry holds. Your assistant can add or change fields; ask it, for example: “Add a field for the salary to the {name} collection.”', ['name' => $label]) ?></p>
  <ul>
    <?php foreach ($collection->fields->defs as $name => $def): ?>
      <li><strong><?= $e(Lou\Content\Fields::label($def, $name, $uiLang)) ?></strong> · <?= $e($typeNames[$def['type']] ?? $def['type']) ?><?= !empty($def['required']) ? ' · ' . $t('required') : '' ?><?= ($def['translate'] ?? true) === false ? ' · ' . $t('the same in every language') : '' ?> <small class="muted"><code><?= $e($name) ?></code></small></li>
    <?php endforeach ?>
  </ul>
  <p class="muted"><?= $t('Collection id: {!id}. Settings and fields: {!file}.', ['id' => '<code>' . $e($cid) . '</code>', 'file' => '<code>site/collections/' . $e($cid) . '.json</code>']) ?></p>
</details>
