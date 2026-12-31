<?php

declare(strict_types=1);

namespace Lou\Template;

use Lou\Content\Site;

/**
 * What a template may ask the site as $v->site: another page's data and the site's shared texts. The site itself
 * (the build, config, server paths) stays behind it.
 *
 * Everything public here is part of the template API: the template check (Bridge\TemplateGuard) allows exactly
 * these members.
 */
final class SiteInfo
{
    /** The site is kept beside this object, not in it (see Template\Held). */
    public function __construct(Site $site, private readonly string $lang)
    {
        Held::keep($this, $site);
    }

    /** A page by id, in the language of the page being rendered unless another is named. Null when there is none. */
    public function page(string $id, ?string $lang = null): ?PageInfo
    {
        $page = $this->site()->page($id, $lang ?? $this->lang);
        return $page === null ? null : new PageInfo($page);
    }

    /**
     * The site's shared texts and images (content/site/<lang>.json), raw: print them through $v->e(), or use
     * $v->global('company'), which escapes.
     * @return array<string, mixed>
     */
    public function globals(?string $lang = null): array
    {
        return $this->site()->globals($lang ?? $this->lang);
    }

    private function site(): Site
    {
        $site = Held::by($this);
        return $site instanceof Site ? $site : throw new \LogicException('No site is kept for this object');
    }
}
