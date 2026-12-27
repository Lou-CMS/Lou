## Lightbox

Pictures open full screen, side by side like a phone's gallery (swipe, drag, arrow keys). In templates:

```php
<?php foreach ($v->field('photos', []) as $i => $_): ?>
  <figure<?= $v->item("photos.$i") ?>><?= $v->lightbox->image("photos.$i", sizes: '(min-width: 48rem) 33vw, 100vw') ?></figure>
<?php endforeach ?>
<?= $v->lightbox->img($e['fields']['cover'], sizes: '50vw') ?>
<div<?= $v->lightbox->gallery() ?>><?= $v->markup('story') ?></div>
```

- `image()` and `img()` take the same arguments as `$v->image()` and `$v->img()` and print the picture inside
  `<a class="lightbox-link">`. Don't put them inside another link. The link is inline: give it `display: block` if the design needs it.
- `gallery()` goes on an element: every picture inside opens, except those in a link or button.
- All pictures of a page are one series. `group: 'kitchen'` (or `gallery('kitchen')`) makes a separate one.
- The layout must print `<?= $v->scripts() ?>` before `</body>`. The styles load by themselves; add no script or stylesheet.
- Colours: `:root { --lightbox-bg: #fff; --lightbox-text: #111 }`. Other looks (background, counter, captions, loop, slide) are in
  `plugin-options.json`, see `plugin_options` in `describe_site`. If it lists none, only an admin can change them (the Lightbox page).
- Words: strings `lightbox.close`, `.prev`, `.next`, `.label`, `.open`; English, Hungarian and German are built in.
- In the editor these print plain pictures, so clicking one there edits it.
