<?php /** @var Lou\View $v */ ?>
<?php // the blog's name is the home page's heading; every other page has its own ?>
<?php $tag = $v->page->baseId() === 'home' ? 'h1' : 'p' ?>
<header class="side">
  <<?= $tag ?> class="name"><a href="<?= $v->url('home') ?>"><span<?= $v->editableGlobal('company') ?>><?= $v->global('company') ?></span></a></<?= $tag ?>>
  <?php if ($v->hasGlobal('tagline')): ?><p class="tagline"<?= $v->editableGlobal('tagline') ?>><?= $v->global('tagline') ?></p><?php endif ?>
  <nav aria-label="<?= $v->t('nav.label') ?>">
    <ul class="menu">
      <?php foreach ($v->menu() as $item): ?>
        <li><a href="<?= $item['url'] ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?>><?= $item['label'] ?></a></li>
      <?php endforeach ?>
      <?php if ($v->feed('posts') !== ''): ?><li><a href="<?= $v->feed('posts') ?>"><?= $v->t('feed') ?></a></li><?php endif ?>
    </ul>
  </nav>
</header>
