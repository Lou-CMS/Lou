<?php

declare(strict_types=1);

namespace Lou\Template;

use Lou\Content\Page;

/**
 * What a template may read about a page: $v->page (the page being rendered) and $v->site->page('contact').
 * Data only. Texts are as stored, so print them through $v->e().
 *
 * Everything public here is part of the template API: the template check (Bridge\TemplateGuard) allows exactly
 * these members.
 */
final class PageInfo
{
    public readonly string $id;
    public readonly string $lang;
    public readonly string $slug;
    public readonly string $title;
    public readonly string $menuLabel;
    public readonly string $description;
    public readonly string $template;
    public readonly ?string $parent;
    /** @var array<string, mixed> the page's fields, raw */
    public readonly array $fields;
    /** @var array<string, mixed> the page's whole JSON, raw */
    public readonly array $data;
    /** 'page', 'entry' (id "<collection>/<id>") or 'term' (id "<taxonomy>:<term>") */
    public readonly string $kind;
    /** 2 and up on the further pages of a paged list */
    public readonly int $pageNo;
    /** 'live', 'unlisted' or 'hidden' */
    public readonly string $visibility;

    private readonly string $baseId;
    private readonly bool $listed;
    private readonly bool $hidden;
    private readonly bool $special;

    /** Copies what templates may read: this object keeps no reference to Lou's own Page (see Template\Held). */
    public function __construct(Page $page)
    {
        $this->baseId = $page->baseId();
        $this->listed = $page->isListed();
        $this->hidden = $page->isHidden();
        $this->special = $page->isSpecial();
        $this->id = $page->id;
        $this->lang = $page->lang;
        $this->slug = $page->slug;
        $this->title = $page->title;
        $this->menuLabel = $page->menuLabel;
        $this->description = $page->description;
        $this->template = $page->template;
        $this->parent = $page->parent;
        $this->fields = $page->fields;
        $this->data = $page->data;
        $this->kind = $page->kind;
        $this->pageNo = $page->pageNo;
        $this->visibility = $page->visibility;
    }

    /** The id without the page number of a paged list: "news~2" → "news". */
    public function baseId(): string
    {
        return $this->baseId;
    }

    /** Built, listed and in the menu (not unlisted or hidden). */
    public function isListed(): bool
    {
        return $this->listed;
    }

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    /** The "page not found", error and maintenance pages. */
    public function isSpecial(): bool
    {
        return $this->special;
    }
}
