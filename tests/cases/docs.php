<?php

declare(strict_types=1);

// The docs folder is also the documentation on the website: its index (docs/README.md) is the menu there.

/** @return list<string> the pages in docs/, relative to it, without the index */
function docsPages(): array
{
    $dir = dirname(__DIR__, 2) . '/docs';
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
        if (str_ends_with($rel, '.md') && $rel !== 'README.md') {
            $out[] = $rel;
        }
    }
    sort($out);
    return $out;
}

test('the docs index lists every page once, with a description', function () {
    $index = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/README.md');
    preg_match_all('/^- \[([^\]]+)\]\(([^)]+)\): \S.+$/m', $index, $m);
    $listed = $m[2];
    check(count($listed) === substr_count($index, "\n- "), 'every list line is "- [Title](page.md): description"');
    sort($listed);
    check($listed === docsPages(), 'listed pages: ' . implode(', ', array_merge(array_diff($listed, docsPages()), array_diff(docsPages(), $listed))));
});

test('links and pictures in the docs point to files and headings that exist', function () {
    $dir = dirname(__DIR__, 2) . '/docs';
    $slug = static fn (string $h): string => str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{N} _-]/u', '', mb_strtolower(trim($h))));
    $broken = [];
    foreach ([...docsPages(), 'README.md'] as $page) {
        $text = (string) preg_replace(['/^```.*?^```/ms', '/`[^`\n]*`/'], '', (string) file_get_contents("$dir/$page"));
        preg_match_all('/\]\(([^)\s]+)\)/', $text, $m);
        foreach ($m[1] as $link) {
            if (preg_match('~^(https?:|mailto:)~', $link)) {
                continue;
            }
            [$path, $hash] = explode('#', $link, 2) + [1 => ''];
            $file = $path === '' ? "$dir/$page" : dirname("$dir/$page") . "/$path";
            if (!file_exists($file)) {
                $broken[] = "$page: $link";
            } elseif ($hash !== '') {
                preg_match_all('/^#+ (.+)$/m', (string) file_get_contents($file), $h);
                if (!in_array($hash, array_map($slug, $h[1]), true)) {
                    $broken[] = "$page: $link";
                }
            }
        }
    }
    check($broken === [], implode("\n", $broken));
});

test('the installation guide in the release zip links to pages that open', function () {
    $zip = (new Lou\Setup\Release(dirname(__DIR__, 2), false))->build(temp_dir(), '9.9.9', null, true);
    $z = new ZipArchive();
    check($z->open($zip) === true, 'zip opens');
    $guide = (string) $z->getFromName('lou/INSTALL.md');
    $z->close();
    check($guide !== '', 'INSTALL.md is in the zip');
    check(preg_match('~\]\((?!https?:)~', $guide) === 0, 'no relative links');
    contains($guide, 'https://github.com/Lou-CMS/Lou/blob/main/docs/running/hosting.md');
});
