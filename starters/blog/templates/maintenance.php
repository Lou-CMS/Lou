<?php /** @var Lou\View $v */ $v->layout('layout') ?>
<?php // The page visitors see while maintenance mode is on (status 503). Fields: title, text. ?>
<h1><?= $v->text('title') ?></h1>
<div class="prose"><p><?= $v->text('text') ?></p></div>
