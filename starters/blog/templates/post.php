<?php /** @var Lou\View $v */ $v->layout('layout') ?>
<article>
  <h1><?= $v->title() ?></h1>
  <p class="date"><time datetime="<?= $v->date('date', 'iso') ?>"><?= $v->date('date') ?></time></p>
  <div class="prose"<?= $v->editable('body', 'html') ?>><?= $v->html('body') ?></div>
</article>
<?php $older = $v->next() ?>
<?php if ($older !== null): ?>
<p class="before"><?= $v->t('post.before') ?> <a href="<?= $older['url'] ?>"><?= $older['title'] ?></a></p>
<?php endif ?>
