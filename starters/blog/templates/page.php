<?php /** @var Lou\View $v */ $v->layout('layout') ?>
<article>
  <h1<?= $v->editable('hero.title') ?>><?= $v->text('hero.title') ?></h1>
  <?php if ($v->has('body')): ?>
  <div class="prose"<?= $v->editable('body', 'html') ?>><?= $v->html('body') ?></div>
  <?php endif ?>
</article>
