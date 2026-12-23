<?php /** @var Lou\View $v */ $v->layout('layout') ?>
<?php $year = ''; $pages = $v->pagination() ?>
<?php if ($v->entries() === []): ?>
<p class="muted"><?= $v->t('posts.none') ?></p>
<?php endif ?>
<?php foreach ($v->entries() as $post): ?>
  <?php $y = substr((string) $post['fields']['date'], 0, 4) ?>
  <?php if ($y !== $year): ?>
    <?php if ($year !== ''): ?></ul></section><?php endif ?>
<section class="year"><h2><?= $v->e($y) ?></h2><ul class="posts">
    <?php $year = $y ?>
  <?php endif ?>
  <li>
    <div class="post-line"><a href="<?= $post['url'] ?>"><?= $post['title'] ?></a> <time datetime="<?= $v->dateOf($post['fields']['date'], 'iso') ?>"><?= $v->dateOf($post['fields']['date'], 'day') ?></time></div>
    <?php if ($post['description'] !== ''): ?><p><?= $post['description'] ?></p><?php endif ?>
  </li>
<?php endforeach ?>
<?php if ($year !== ''): ?></ul></section><?php endif ?>
<?php if ($pages['total'] > 1): ?>
<nav class="pager" aria-label="<?= $v->t('posts.pages') ?>">
  <?php if ($pages['prev'] !== ''): ?><a href="<?= $pages['prev'] ?>" rel="prev"><?= $v->t('posts.newer') ?></a><?php endif ?>
  <?php if ($pages['next'] !== ''): ?><a href="<?= $pages['next'] ?>" rel="next"><?= $v->t('posts.older') ?></a><?php endif ?>
</nav>
<?php endif ?>
