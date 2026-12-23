<?php

declare(strict_types=1);

use Lou\App;
use Lou\Build\Builder;

/** The example site with a 2000×1000 JPEG as the home page's hero picture. */
function sizes_site(string $sizes = ''): string
{
    $root = installExample();   // English at /
    $img = imagecreatetruecolor(2000, 1000);
    imagefilledrectangle($img, 0, 0, 999, 999, (int) imagecolorallocate($img, 200, 40, 40));
    imagejpeg($img, "$root/site/assets/img/photo.jpg", 90);
    editJson("$root/site/content/pages/home/en.json", function ($d) {
        $d['fields']['hero']['image'] = ['src' => '/assets/img/photo.jpg', 'alt' => 'A photo', 'width' => 2000, 'height' => 1000];
        return $d;
    });
    if ($sizes !== '') {
        $tpl = "$root/site/templates/home.php";
        file_put_contents($tpl, str_replace("lazy: false)", "lazy: false, sizes: '$sizes')", (string) file_get_contents($tpl)));
    }
    return $root;
}

test('image sizes: the build writes smaller copies and the picture gets srcset and sizes', function () {
    $root = sizes_site();
    $r = (new Builder(new App($root)))->build();
    check(!str_contains(implode("\n", $r['warnings']), 'photo'), 'no warnings: ' . implode(' | ', $r['warnings']));
    $html = (string) file_get_contents("$root/public/index.html");
    check((bool) preg_match('#<img [^>]*srcset="([^"]+)"[^>]*sizes="100vw"#', $html, $m), 'srcset and sizes: ' . $html);
    $set = html_entity_decode($m[1]);
    foreach ([480, 960, 1440] as $w) {
        contains($set, "/assets/sizes/$w/img/photo.webp?v=");
        contains($set, " {$w}w");
        $file = "$root/public/assets/sizes/$w/img/photo.webp";
        check(is_file($file), "copy $w written");
        check(getimagesize($file)[0] === $w, "copy $w is $w px wide");
    }
    contains($set, '/assets/img/photo.jpg?v=');
    contains($set, ' 2000w', 'the picture itself is the largest');
    check(count(glob("$root/var/cache/sizes/*") ?: []) === 3, 'three copies cached');

    // the next build uses the cache: the copies are not made again
    $before = array_map('filemtime', glob("$root/var/cache/sizes/*") ?: []);
    sleep(1);
    (new Builder(new App($root)))->build();
    check(array_map('filemtime', glob("$root/var/cache/sizes/*") ?: []) === $before, 'cached copies reused');
});

test('image sizes: own sizes, lazy default, small pictures, SVGs and the editor', function () {
    $root = sizes_site('(min-width: 760px) 50vw, 100vw');
    (new Builder(new App($root)))->build();
    contains((string) file_get_contents("$root/public/index.html"), 'sizes="(min-width: 760px) 50vw, 100vw"');

    // a lazy picture without sizes lets the browser measure it
    $tpl = "$root/site/templates/home.php";
    file_put_contents($tpl, str_replace(", lazy: false, sizes: '(min-width: 760px) 50vw, 100vw')", ')', (string) file_get_contents($tpl)));
    (new Builder(new App($root)))->build();
    contains((string) file_get_contents("$root/public/index.html"), 'sizes="auto, 100vw"');

    // the editor shows the picture alone, so a replaced one isn't hidden behind the old copies
    $edit = (new \Lou\View(\Lou\Content\Site::load(new App($root)), \Lou\Content\Site::load(new App($root))->page('home', 'en'), \Lou\View::MODE_EDIT))->render();
    check(!str_contains($edit, 'srcset'), 'no srcset in the editor');

    // a 400 px picture has no smaller copies; an SVG gets none
    $img = imagecreatetruecolor(400, 200);
    imagepng($img, "$root/site/assets/img/photo.jpg.png");
    editJson("$root/site/content/pages/home/en.json", function ($d) {
        $d['fields']['hero']['image']['src'] = '/assets/img/photo.jpg.png';
        return $d;
    });
    (new Builder(new App($root)))->build();
    check(!str_contains((string) file_get_contents("$root/public/index.html"), 'srcset'), 'no srcset for a small picture');
    editJson("$root/site/content/pages/home/en.json", function ($d) {
        $d['fields']['hero']['image']['src'] = '/assets/img/hero.svg';
        return $d;
    });
    (new Builder(new App($root)))->build();
    check(!str_contains((string) file_get_contents("$root/public/index.html"), 'srcset'), 'no srcset for an SVG');
    check(!is_dir("$root/public/assets/sizes"), 'no copies written when no page uses them');
});

test('image sizes: previews carry the prefix, and a big picture with copies is not an SEO issue', function () {
    $root = sizes_site();
    $img = imagecreatetruecolor(2000, 1000);
    for ($y = 0; $y < 1000; $y += 2) {
        for ($x = 0; $x < 2000; $x += 2) {
            imagefilledrectangle($img, $x, $y, $x + 1, $y + 1, mt_rand(0, 0xFFFFFF));
        }
    }
    imagejpeg($img, "$root/site/assets/img/photo.jpg", 100);
    check(filesize("$root/site/assets/img/photo.jpg") > 400 * 1024, 'a big picture');
    $r = (new Builder(new App($root)))->build(\Lou\View::MODE_PREVIEW, "$root/var/pv", '/_lou/p/abc');
    contains((string) file_get_contents("$root/var/pv/index.html"), '/_lou/p/abc/assets/sizes/480/img/photo.webp?v=');
    check(is_file("$root/var/pv/assets/sizes/480/img/photo.webp"), 'copy in the preview');
    check(!str_contains(implode("\n", $r['seo']), 'photo.jpg'), 'no size issue: ' . implode(' | ', $r['seo']));
});

test('image sizes: $v->img() prints a picture from any value, such as an entry\'s, with the srcset', function () {
    $root = sizes_site();
    $tpl = "$root/site/templates/home.php";
    file_put_contents($tpl, (string) file_get_contents($tpl)
        . "<?= \$v->img(['src' => '/assets/img/photo.jpg', 'alt' => 'Listed'], class: 'tile', sizes: '50vw') ?>"
        . "<?= \$v->img(null) ?><?= \$v->img(['alt' => 'no src']) ?>");
    (new Builder(new App($root)))->build();
    $html = (string) file_get_contents("$root/public/index.html");
    check((bool) preg_match('#<img [^>]*alt="Listed"[^>]*>#', $html, $m), 'the picture: ' . $html);
    contains($m[0], '/assets/sizes/960/img/photo.webp');
    contains($m[0], 'sizes="50vw"');
    contains($m[0], 'class="tile"');
    contains($m[0], 'loading="lazy"');
    check(!str_contains($html, 'no src'), 'nothing for a value without a picture');
});
