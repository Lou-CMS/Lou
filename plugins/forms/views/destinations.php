<?php
/**
 * Forms → Settings: where each form's submissions go (destinations), one row per form in site/config.php.
 * @var callable $e
 * @var Lou\Admin\I18n $t
 */
use Lou\Plugin\Forms\DestinationPages;

$where = static function (array $s) use ($t): string {
    if ($s['mode'] === 'service') {
        return $s['service'] === 'url'
            ? $t('Posts to {address}', ['address' => $s['target']])
            : $t('Posts to {service}', ['service' => DestinationPages::serviceName($s['service'])]);
    }
    $parts = [$t('Kept under Forms')];
    if (isset($s['email'])) {
        $parts[] = $t('emailed to {to}', ['to' => implode(', ', $s['email'])]);
    }
    if (isset($s['newsletter'])) {
        $parts[] = $t('added to the {service} list', ['service' => DestinationPages::serviceName($s['newsletter'])]);
    }
    if (isset($s['webhook'])) {
        $parts[] = $t('sent to a webhook');
    }
    return implode(', ', $parts);
};
?>
<div class="page-head"><h1><?= $t('Form settings') ?></h1></div>
<p class="lead muted"><?= $desktop
    ? $t('Where each form on the site sends what visitors fill in. A site made in Lou Desktop has no server, so its forms post to an outside form service.')
    : $t('Where each form on the site sends what visitors fill in: kept here and emailed to you, added to a newsletter list, or sent to an outside form service.') ?></p>

<h2><?= $t('Destinations') ?></h2>
<?php if (!$rows): ?>
  <div class="empty"><p><?= $t('The site has no forms.') ?></p></div>
<?php else: ?>
<table class="table list">
  <thead><tr><th><?= $t('Form') ?></th><th><?= $t('Destination') ?></th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $id => $r): ?>
    <tr>
      <td><strong><?= $e(Lou\Plugin\Forms\Names::words((string) $id)) ?></strong><br><small class="muted"><?= $e(implode(', ', $r['fields'])) ?></small></td>
      <td><?= $where($r['summary']) ?>
        <?php if ($desktop && $r['summary']['mode'] === 'lou'): ?><br><span class="badge badge-warn"><?= $t('Hidden: needs a form service') ?></span><?php endif ?>
        <br><small class="muted"><?= $r['admin'] ? $t('Set here') : $t('Set by the site’s files') ?></small></td>
      <td class="cell-actions"><a class="btn" href="<?= $self ?>?r=form-destination&amp;form=<?= $e(rawurlencode($id)) ?>"><?= $t('Change') ?></a></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
<?php endif ?>
