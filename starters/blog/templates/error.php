<?php /** @var Lou\View $v */ $v->layout('layout') ?>
<?php // The 403, 500 and 503 pages (the 404 page is the not-found page). Fields: status, title, text, home. ?>
<h1><?= $v->text('title') ?></h1>
<div class="prose">
  <p><?= $v->text('text') ?></p>
  <p><a href="<?= $v->url('home') ?>"><?= $v->text('home') ?></a></p>
</div>
