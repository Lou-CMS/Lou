<?php

declare(strict_types=1);

use Lou\App;
use Lou\Build\Builder;
use Lou\LouException;
use Lou\Plugin\Forms\Destination;
use Lou\Support\Fs;

/** An install whose forms get these destinations (form id => destination). */
function destination_install(array $destinations, bool $desktop = false): string
{
    $root = install();
    $cfgFile = "$root/site/config.php";
    $cfg = require $cfgFile;
    foreach ($destinations as $id => $dest) {
        $cfg['forms'][$id]['destination'] = $dest;
    }
    file_put_contents($cfgFile, '<?php return ' . var_export($cfg, true) . ';');
    if ($desktop) {
        Fs::write("$root/.env.php", "<?php return ['profile' => 'desktop'];\n");
    }
    return $root;
}

test('form destinations: each service gets its address, hidden fields and honeypot', function () {
    $d = Destination::parse('contact', ['service' => 'formspree', 'id' => 'xyzabcd']);
    check($d->action === 'https://formspree.io/f/xyzabcd' && $d->honeypot === '_gotcha', 'formspree');
    check($d->origin() === 'https://formspree.io', 'origin');
    check(Destination::parse('c', ['service' => 'basin', 'id' => 'abc123'])->action === 'https://usebasin.com/f/abc123', 'basin');
    check(Destination::parse('c', ['service' => 'getform', 'id' => 'abc123'])->action === 'https://getform.io/f/abc123', 'getform');
    $w = Destination::parse('c', ['service' => 'web3forms', 'id' => 'a1b2c3d4-0000'], 'https://example.com/thanks/');
    check($w->hidden === ['access_key' => 'a1b2c3d4-0000', 'redirect' => 'https://example.com/thanks/'] && $w->honeypot === 'botcheck', 'web3forms');
    check(!isset(Destination::parse('c', ['service' => 'web3forms', 'id' => 'a1b2c3d4'], '/thanks/')->hidden['redirect']), 'only absolute redirects');
    $n = Destination::parse('contact', ['service' => 'netlify'], '/thanks/');
    check($n->action === '/thanks/' && $n->hidden === ['form-name' => 'contact'] && $n->attrs['data-netlify'] === 'true' && $n->origin() === null, 'netlify');
    $m = Destination::parse('c', ['service' => 'mailchimp', 'url' => 'https://example.us1.list-manage.com/subscribe/post?u=abc123def&id=0a1b2c3d']);
    check($m->honeypot === 'b_abc123def_0a1b2c3d' && $m->origin() === 'https://example.us1.list-manage.com', 'mailchimp');
    $l = Destination::parse('c', ['service' => 'mailerlite', 'url' => 'https://assets.mailerlite.com/jsonp/123456/forms/987654321/subscribe']);
    check($l->hidden === ['ml-submit' => '1', 'anticsrf' => 'true'], 'mailerlite');
    check(Destination::parse('c', ['url' => 'https://forms.example.com/contact'])->origin() === 'https://forms.example.com', 'any https address');

    foreach ([
        'not an array'       => 'https://formspree.io/f/x',
        'id missing'         => ['service' => 'formspree'],
        'id with a slash'    => ['service' => 'formspree', 'id' => 'ab/cd'],
        'plain http'         => ['url' => 'http://forms.example.com/'],
        'credentials'        => ['url' => 'https://user:pw@forms.example.com/'],
        'quote'              => ['url' => 'https://forms.example.com/"x'],
        'unknown service'    => ['service' => 'jotform', 'id' => 'abcd'],
        'mailchimp elsewhere' => ['service' => 'mailchimp', 'url' => 'https://evil.example.com/subscribe/post?u=abc123&id=abc123'],
        'mailerlite elsewhere' => ['service' => 'mailerlite', 'url' => 'https://example.com/jsonp/1/forms/2/subscribe'],
    ] as $what => $raw) {
        try {
            Destination::parse('contact', $raw);
            check(false, "$what should be refused");
        } catch (LouException $e) {
            contains($e->getMessage(), "Form 'contact'");
        }
    }
});

test('form destinations: the form posts to the service, without Lou\'s token, check or script', function () {
    $root = destination_install(['contact' => ['service' => 'formspree', 'id' => 'xyzabcd']]);
    (new Builder(new App($root)))->build();
    $contact = (string) file_get_contents("$root/public/kapcsolat/index.html");
    contains($contact, 'method="post" action="https://formspree.io/f/xyzabcd"');
    contains($contact, 'name="_gotcha"');
    preg_match('/<form class="form".*?<\/form>/s', $contact, $m);
    $form = $m[0] ?? '';
    contains($form, 'formspree.io');
    check(!str_contains($form, 'name="_token"') && !str_contains($form, 'name="form"') && !str_contains($form, 'name="pow"'), 'no Lou fields');
    check(!str_contains($contact, 'action="https://formspree.io/f/xyzabcd" data-form'), 'no forms.js hook');
    // the newsletter form in the footer still posts to Lou
    contains($contact, 'action="/_lou/submit" data-form');
    // the security policy lets the page post there
    $htaccess = (string) file_get_contents("$root/public/.htaccess");
    check((bool) preg_match('/form-action [^;"]*https:\/\/formspree\.io/', $htaccess), 'form-action allows the service');
});

test('form destinations: Netlify Forms are marked for Netlify and show the success page', function () {
    $root = destination_install(['contact' => ['service' => 'netlify']]);
    (new Builder(new App($root)))->build();
    $contact = (string) file_get_contents("$root/public/kapcsolat/index.html");
    contains($contact, 'name="contact" data-netlify="true" netlify-honeypot="website"');
    contains($contact, '<input type="hidden" name="form-name" value="contact">');
    check((bool) preg_match('/<form[^>]*action="[^"]+\/"[^>]*data-netlify/', $contact), 'action is the success page');
});

test('form destinations: Lou\'s endpoint takes nothing for such a form', function () {
    [$proc, $db] = forms_setup(['contact' => ['destination' => ['service' => 'formspree', 'id' => 'xyzabcd']]]);
    $r = $proc->handle(post(contact_data()));
    check($r->status === 404, 'unknown to Lou, got ' . $r->status);
    check(count_rows($db, 'submissions') === 0, 'nothing stored');
    $t = $proc->handle(new \Lou\Http\Request('GET', ['token' => 'contact'], [], ['host' => 'example.com'], '203.0.113.7'));
    check($t->status === 404, 'no token either');
});

test('form destinations: on Lou Desktop a form without one is hidden, with a warning', function () {
    $root = destination_install(['newsletter' => ['service' => 'mailerlite', 'url' => 'https://assets.mailerlite.com/jsonp/1/forms/2/subscribe']], desktop: true);
    $res = (new Builder(new App($root)))->build();
    $contact = (string) file_get_contents("$root/public/kapcsolat/index.html");
    check((bool) preg_match('/<form class="form"[^>]* hidden>/', $contact), 'the contact form is hidden');
    check(str_contains($contact, 'action="https://assets.mailerlite.com/jsonp/1/forms/2/subscribe"'), 'the newsletter form posts to MailerLite');
    check((bool) array_filter($res['warnings'], static fn (string $w): bool => str_contains($w, "Form 'contact' is hidden")), 'a build warning');
});
