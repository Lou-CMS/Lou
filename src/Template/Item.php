<?php

declare(strict_types=1);

namespace Lou\Template;

use Lou\LouException;
use Lou\Support\Html;
use Lou\View;

/**
 * One item of a list a template asks $v for: an entry ($v->entries(), entry(), related(), prev(), next()), a term
 * ($v->terms(), term()), a child page ($v->children()) or a menu item ($v->menu()).
 *
 * The rule is the one $v has: what a helper returns is ready to print. title(), url(), description() and the field
 * helpers (text(), html(), image(), date(), …) escape or sanitise; field() alone hands out the stored value, for
 * logic, and goes through $v->e() when printed.
 *
 *     <?php foreach ($v->entries('news', limit: 3) as $post): ?>
 *       <a href="<?= $post->url() ?>"><?= $post->title() ?></a>
 *       <time datetime="<?= $post->date('date', 'iso') ?>"><?= $post->date('date', 'day') ?></time>
 *       <?= $post->image('cover', sizes: '33vw') ?><p><?= $post->text('lead') ?></p>
 *     <?php endforeach ?>
 *
 * The older array form still reads the same values: $post['title'], $post['url'] and $post['description'] (escaped),
 * $post['fields'] (as stored), $post['terms'].
 *
 * Everything public here is part of the template API: the template check (Bridge\TemplateGuard) allows exactly
 * these members. Like the other objects made for templates it has only texts and lists inside (Template\Held).
 *
 * @implements \ArrayAccess<string, mixed>
 */
final class Item implements \ArrayAccess
{
    /** The keys the array form hands out escaped, as it always has; "fields" and the rest are as stored. */
    private const ESCAPED = ['title', 'label', 'name', 'url', 'description'];

    /** @param array<string, mixed> $data the item as stored (id, title or name, url, description, fields, …): escaping happens on the way out */
    public function __construct(View $view, private readonly array $data)
    {
        Held::keep($this, $view);
    }

    // ------------------------------------------------------------ what every item has

    /** The entry's, term's or page's id. */
    public function id(): string
    {
        return $this->str('id');
    }

    /** The title: an entry's or page's title, a term's name, a menu item's label. */
    public function title(): string
    {
        return $this->str(isset($this->data['title']) ? 'title' : (isset($this->data['name']) ? 'name' : 'label'));
    }

    /** The short name for menus and links: a page's menu label; the title for entries and terms. */
    public function label(): string
    {
        return isset($this->data['label']) ? $this->str('label') : $this->title();
    }

    /** The address in this page's language; '' when the item has no page of its own. */
    public function url(): string
    {
        return $this->str('url');
    }

    public function description(): string
    {
        return $this->str('description');
    }

    // ------------------------------------------------------------ menus, terms, entries

    /** A menu item: whether it is the page being rendered. */
    public function active(): bool
    {
        return ($this->data['active'] ?? false) === true;
    }

    /** A menu item's sub-items. @return list<Item> */
    public function children(): array
    {
        return is_array($this->data['children'] ?? null) ? array_values($this->data['children']) : [];
    }

    /** An entry's terms in a taxonomy: foreach ($post->terms('tags') as $tag). @return list<Item> */
    public function terms(string $taxonomy): array
    {
        $terms = $this->data['terms'] ?? null;
        return is_array($terms) && is_array($terms[$taxonomy] ?? null) ? array_values($terms[$taxonomy]) : [];
    }

    /** A term from $v->terms(): how many entries have it. */
    public function count(): int
    {
        return (int) ($this->data['count'] ?? 0);
    }

    /** A term's parent term (its id), '' at the top. */
    public function parent(): string
    {
        return $this->str('parent');
    }

    /** An entry's collection. */
    public function collection(): string
    {
        return $this->str('collection');
    }

    /** The taxonomy of the term from $v->term(). */
    public function taxonomy(): string
    {
        return $this->str('taxonomy');
    }

    // ------------------------------------------------------------ the item's fields, with the helpers $v has

    /** A field's value as stored (no escaping). For logic; print it through $v->e(). */
    public function field(string $path, mixed $default = null): mixed
    {
        return $this->helper('field', [$path, $default]);
    }

    public function has(string $path): bool
    {
        return $this->helper('has', [$path]) === true;
    }

    /** Escaped plain text. */
    public function text(string $path, string $default = ''): string
    {
        return (string) $this->helper('text', [$path, $default]);
    }

    /** Sanitised rich text. */
    public function html(string $path): string
    {
        return (string) $this->helper('html', [$path]);
    }

    /** Sanitised markup of an html field. */
    public function markup(string $path): string
    {
        return (string) $this->helper('markup', [$path]);
    }

    /** <img> from an image field, with the smaller copies; see $v->image(). $ratio is only checked: a list isn't edited in place. */
    public function image(string $path, string $class = '', bool $lazy = true, string $ratio = '', string $sizes = ''): string
    {
        return (string) $this->helper('image', [$path, $class, $lazy, $ratio, $sizes]);
    }

    /** <video> from a video field; see $v->video(). */
    public function video(string $path, string $class = ''): string
    {
        return (string) $this->helper('video', [$path, $class]);
    }

    /** A link to the file of a file field; see $v->file(). */
    public function file(string $path, string $class = '', string $text = ''): string
    {
        return (string) $this->helper('file', [$path, $class, $text]);
    }

    public function fileSize(string $path): string
    {
        return (string) $this->helper('fileSize', [$path]);
    }

    public function fileType(string $path): string
    {
        return (string) $this->helper('fileType', [$path]);
    }

    /** The player of an oembed field; see $v->embed(). */
    public function embed(string $path, string $class = ''): string
    {
        return (string) $this->helper('embed', [$path, $class]);
    }

    /** A date field in the page's language: long, short, day or iso; see $v->date(). */
    public function date(string $path, string $format = 'long'): string
    {
        return (string) $this->helper('date', [$path, $format]);
    }

    // ------------------------------------------------------------ the array form: $item['title'], $item['fields']['lead']

    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        if (!is_string($offset) || !isset($this->data[$offset])) {
            return null;
        }
        return in_array($offset, self::ESCAPED, true) ? $this->str($offset) : $this->data[$offset];
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LouException('A list item is read-only');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LouException('A list item is read-only');
    }

    /** A text of the item, escaped. */
    private function str(string $key): string
    {
        $v = $this->data[$key] ?? '';
        return Html::escape(is_scalar($v) ? (string) $v : '');
    }

    /** @param list<mixed> $args */
    private function helper(string $name, array $args): mixed
    {
        $view = Held::by($this);
        if (!$view instanceof View) {
            throw new \LogicException('No view is kept for this item');
        }
        return Internals::onItem($view, is_array($this->data['fields'] ?? null) ? $this->data['fields'] : [], $name, $args);
    }
}
