<?php

declare(strict_types=1);

use Lou\App;
use Lou\Build\Builder;
use Lou\LouException;
use Lou\Env;
use Lou\Plugin\Forms\Destination;
use Lou\Plugin\Forms\DestinationPages;
use Lou\Plugin\Forms\FormHelpers;
use Lou\Plugin\Forms\Routing;
use Lou\Settings;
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
    $fi = Destination::parse('c', ['service' => 'forminit', 'id' => 'abc123']);
    check($fi->action === 'https://forminit.com/f/abc123' && $fi->origin() === 'https://forminit.com' && $fi->honeypot === null, 'forminit');
    check(Destination::parse('c', ['service' => 'getform', 'id' => 'abc123'])->action === 'https://getform.io/f/abc123', 'getform (now Forminit) keeps its old address');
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

test('form destinations: the form posts to the service, without Lou\'s token or check, and stays on the site with JS', function () {
    $root = destination_install(['contact' => ['service' => 'formspree', 'id' => 'xyzabcd']]);
    (new Builder(new App($root)))->build();
    $contact = (string) file_get_contents("$root/public/kapcsolat/index.html");
    contains($contact, 'method="post" action="https://formspree.io/f/xyzabcd"');
    contains($contact, 'name="_gotcha"');
    preg_match('/<form class="form".*?<\/form>/s', $contact, $m);
    $form = $m[0] ?? '';
    contains($form, 'formspree.io');
    check(!str_contains($form, 'name="_token"') && !str_contains($form, 'name="form"') && !str_contains($form, 'name="pow"'), 'no Lou fields');
    check(!preg_match('/action="https:\/\/formspree\.io\/f\/xyzabcd"[^>]* data-form[ >]/', $contact), 'not sent to Lou\'s endpoint by forms.js');
    // forms.js sends it in the page with the site's own words (the contact page is Hungarian)
    contains($form, 'data-form-service="formspree" data-ok="Köszönjük, üzenetét elküldtük." data-invalid="Kérjük, ellenőrizze a megjelölt mezőket."');
    contains($contact, '/_lou/forms.js');
    // the newsletter form in the footer still posts to Lou
    contains($contact, 'action="/_lou/submit" data-form');
    // the security policy lets the page post there
    $htaccess = (string) file_get_contents("$root/public/.htaccess");
    check((bool) preg_match('/form-action [^;"]*https:\/\/formspree\.io/', $htaccess), 'form-action allows the service');
    check((bool) preg_match('/connect-src [^;"]*https:\/\/formspree\.io/', $htaccess), 'and connect-src, for forms.js');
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
    // MailerLite only answers JSONP: a plain post, and nothing for connect-src
    check(!str_contains($contact, 'data-form-service'), 'MailerLite posts the plain way');
    check(!preg_match('/connect-src [^;"]*mailerlite/', (string) file_get_contents("$root/public/.htaccess")), 'no connect-src for it');
});

// ------------------------------------------------------------------ Forms → Settings (admin choice, Routing)

test('form destinations: an admin choice wins over site/config.php and keeps other plugins\' actions', function () {
    $def = ['fields' => ['email' => 'required|email'], 'destination' => ['service' => 'formspree', 'id' => 'xyzabcd'], 'actions' => [
        ['store'], ['email', 'to' => ['old@example.com'], 'reply_to' => 'email'], ['webhook', 'webhook' => 'zapier'], ['crm', 'list' => 'x'],
    ]];
    $lou = Routing::apply('contact', $def, ['mode' => 'lou', 'email' => ['to' => ['new@example.com'], 'subject' => 'Hi'],
        'newsletter' => ['provider' => 'mailchimp', 'list' => 'abc123', 'double_opt_in' => true, 'evil' => 1], 'webhook' => true]);
    check(!isset($lou['destination']), 'Lou handles it: no outside service');
    check($lou['actions'] === [
        ['store'],
        [0 => 'email', 'to' => ['new@example.com'], 'reply_to' => 'email', 'subject' => 'Hi'],
        [0 => 'subscribe', 'provider' => 'mailchimp', 'list' => 'abc123', 'double_opt_in' => true],
        ['webhook', 'webhook' => 'form_contact'],
        ['crm', 'list' => 'x'],
    ], 'store, the admin\'s actions, then other plugins\': ' . json_encode($lou['actions']));
    $kept = Routing::apply('contact', $def, ['mode' => 'lou', 'email' => null, 'newsletter' => null, 'webhook' => 'zapier']);
    check($kept['actions'] === [['store'], ['webhook', 'webhook' => 'zapier'], ['crm', 'list' => 'x']], 'a webhook from .env.php keeps its name');
    $svc = Routing::apply('contact', ['fields' => [], 'actions' => [['store']]], ['mode' => 'service', 'destination' => ['service' => 'basin', 'id' => 'abc123']]);
    check($svc['destination'] === ['service' => 'basin', 'id' => 'abc123'], 'service');
    check(Routing::summary($svc) === ['mode' => 'service', 'service' => 'basin', 'target' => 'abc123'], 'summary of a service');
    check(Routing::summary($lou) === ['mode' => 'lou', 'email' => ['new@example.com'], 'newsletter' => 'mailchimp', 'webhook' => true], 'summary of Lou');
});

test('form destinations: the endpoint and the build follow the admin\'s choice', function () {
    [$proc, $db, , $mailer, $app] = forms_setup();
    (new Builder($app))->build();   // turns Forms on, as on any site with forms
    $save = static fn (array $choice) => Settings::update($app, static function (array $s) use ($choice): array {
        $s['plugins']['forms']['settings']['destinations']['contact'] = $choice;
        return $s;
    });
    $save(['mode' => 'lou', 'email' => ['to' => ['sales@example.com']], 'newsletter' => null, 'webhook' => false]);
    $r = $proc->handle(post(contact_data()));
    check($r->status === 200, 'accepted, got ' . $r->status);
    check($mailer->sent[0]->to === ['sales@example.com'], 'emailed to the admin\'s address, not the config\'s');

    $save(['mode' => 'service', 'destination' => ['service' => 'formspree', 'id' => 'xyzabcd']]);
    check($proc->handle(post(contact_data()))->status === 404, 'now it posts to Formspree, so Lou takes nothing');
    (new Builder(new App($app->root)))->build();
    $contact = (string) file_get_contents("$app->root/public/kapcsolat/index.html");
    contains($contact, 'action="https://formspree.io/f/xyzabcd"');
    check((bool) preg_match('/form-action [^;"]*https:\/\/formspree\.io/', (string) file_get_contents("$app->root/public/.htaccess")), 'form-action allows it');
});

test('form destinations: admins switch a form to a service and back; editors can\'t', function () {
    [$admin, , $app] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $list = $admin->handle(admin_req('GET', 'form-destinations', [], $html));
    check($list->status === 200, 'list opens');
    contains($list->body, 'r=form-destination&amp;form=contact');
    contains($list->body, 'Set by the site’s files');
    $menu = $admin->handle(admin_req('GET', 'submissions', [], $html))->body;
    check((bool) preg_match('~r=submissions"[^>]*><span>Submissions</span>.*?r=form-destinations"[^>]*><span>Settings</span>~s', $menu), 'Forms has Submissions and Settings sub-pages');
    contains($list->body, '<h1>Form settings</h1>');
    $page = $admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'contact']] + $html))->body;
    contains($page, '<h1>Destination: contact</h1>');
    contains($page, 'value="info@example.com"', 'the config\'s email address is filled in');

    // a pasted Formspree address is turned into its id
    $r = $admin->handle(admin_req('POST', 'form-destination', ['form' => 'contact', 'mode' => 'service', 'service' => 'formspree', 'target' => 'https://formspree.io/f/xyzabcd'], $html));
    check($r->status === 303, 'saved, got ' . $r->status . ' ' . substr($r->body, 0, 300));
    check(Routing::of($app, 'contact') === ['mode' => 'service', 'destination' => ['service' => 'formspree', 'id' => 'xyzabcd']], 'stored as a server setting');
    contains((string) file_get_contents("$app->root/public/kapcsolat/index.html"), 'action="https://formspree.io/f/xyzabcd"', 'the live site was rebuilt');
    $page = $admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'contact']] + $html))->body;
    contains($page, '<code>https://formspree.io/f/xyzabcd</code>', 'technical details');
    contains($page, 'Use the site’s files again');

    $admin->handle(admin_req('POST', 'form-destination-reset', ['form' => 'contact']));
    check(Routing::of($app, 'contact') === null, 'back to the config');
    contains((string) file_get_contents("$app->root/public/kapcsolat/index.html"), 'action="/_lou/submit" data-form', 'and to Lou');

    [$editor] = admin_setup('editor');
    check($editor->handle(admin_req('GET', 'form-destinations', [], $html))->status === 403, 'editors can\'t see it');
    check($editor->handle(admin_req('POST', 'form-destination', ['form' => 'contact', 'mode' => 'service', 'service' => 'netlify'], $html))->status === 403, 'or change it');
    check(!str_contains($editor->handle(admin_req('GET', 'submissions', [], $html))->body, 'r=form-destinations'), 'no button for them');
});

test('form destinations: wrong input is shown on the page and nothing is saved', function () {
    [$admin, , $app] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    foreach ([
        'bad id'        => [['mode' => 'service', 'service' => 'formspree', 'target' => 'a/b'], 'Enter the form id that Formspree shows'],
        'http'          => [['mode' => 'service', 'service' => 'url', 'target' => 'http://forms.example.com/'], 'Enter the https:// address the form should post to.'],
        'mailchimp'     => [['mode' => 'service', 'service' => 'mailchimp', 'target' => 'https://evil.example.com/subscribe/post?u=abc123&id=abc123'], 'that Mailchimp gives for the form'],
        'no service'    => [['mode' => 'service', 'service' => ''], 'Choose a form service.'],
        'bad email'     => [['mode' => 'lou', 'email_on' => '1', 'email_to' => 'not-an-address'], 'Enter up to 20 email addresses'],
        'bad topic'     => [['mode' => 'lou', 'email_on' => '1', 'email_to' => 'a@example.com', 'email_by_field' => 'name', 'email_by_map' => 'job = nope'], 'Each line under “By topic”'],
        'no webhook'    => [['mode' => 'lou', 'webhook_on' => '1'], 'Enter the webhook address.'],
        'http webhook'  => [['mode' => 'lou', 'webhook_on' => '1', 'webhook_url' => 'http://hooks.example.com/x'], 'The webhook needs an https:// address.'],
    ] as $what => [$post, $msg]) {
        $r = $admin->handle(admin_req('POST', 'form-destination', ['form' => 'contact'] + $post, $html));
        check($r->status === 422, "$what: shown again, got $r->status");
        contains($r->body, $msg, $what);
    }
    check(Routing::of($app, 'contact') === null, 'nothing saved');
    check(!is_file($app->secretsFile()), 'no secret stored');
    contains($admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'nope']] + $html))->body, 'The site has no form called nope.', 'unknown forms are refused');
});

test('form destinations: webhook addresses and API keys are write-only secrets', function () {
    [$admin, , $app] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    Fs::write("$app->root/.env.php", "<?php return ['webhooks' => ['zapier' => 'https://hooks.example.com/env']];\n");
    $hook = 'https://hooks.example.com/catch/123/s3cr3t';
    $r = $admin->handle(admin_req('POST', 'form-destination', ['form' => 'contact', 'mode' => 'lou', 'email_on' => '1',
        'email_to' => 'a@example.com, b@example.com', 'email_subject' => 'New {name}', 'webhook_on' => '1', 'webhook_url' => $hook], $html));
    check($r->status === 303, 'saved, got ' . $r->status . ' ' . substr(strip_tags($r->body), 0, 400));
    $choice = Routing::of($app, 'contact');
    check($choice['email'] === ['to' => ['a@example.com', 'b@example.com'], 'subject' => 'New {name}'] && $choice['webhook'] === 'form_contact', json_encode($choice));
    check(!str_contains((string) file_get_contents("$app->varDir/settings.json"), 's3cr3t'), 'the address is not in settings.json');
    check((fileperms($app->secretsFile()) & 0777) === 0600, 'secrets.json is owner-only');
    $env = Env::load($app);
    check($env->get('webhooks.form_contact') === $hook && $env->get('webhooks.zapier') === 'https://hooks.example.com/env', 'merged with .env.php by name');
    $page = $admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'contact']] + $html))->body;
    check(!str_contains($page, 's3cr3t'), 'never shown again');
    contains($page, 'Leave empty to keep the saved address');
    // saving again without typing it keeps it
    $admin->handle(admin_req('POST', 'form-destination', ['form' => 'contact', 'mode' => 'lou', 'webhook_on' => '1', 'webhook_name' => 'form_contact'], $html));
    check(Env::load($app)->get('webhooks.form_contact') === $hook, 'kept');
    check(!str_contains((string) json_encode((new \Lou\Db\Database($app->databaseFile()))->run('SELECT * FROM audit_log')->fetchAll()), 's3cr3t'), 'not in the audit log');
});

test('form destinations: Mailchimp names come from $v->forms->name(), and the page asks for them', function () {
    check(FormHelpers::serviceName('mailchimp', 'email') === 'EMAIL' && FormHelpers::serviceName('mailchimp', 'last_name') === 'LNAME', 'Mailchimp');
    check(FormHelpers::serviceName('mailerlite', 'email') === 'fields[email]', 'MailerLite');
    check(FormHelpers::serviceName('forminit', 'email') === 'fi-sender-email' && FormHelpers::serviceName('forminit', 'first_name') === 'fi-sender-firstName'
        && FormHelpers::serviceName('forminit', 'phone') === 'fi-text-phone' && FormHelpers::serviceName('forminit', 'message') === 'fi-text-message',
        'Forminit (the phone as text: fi-sender-phone only takes international numbers)');
    check(FormHelpers::serviceName(null, 'email') === 'email' && FormHelpers::serviceName('formspree', 'email') === 'email', 'Lou and others keep the name');

    [$admin, , $app] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $mc = 'https://example.us1.list-manage.com/subscribe/post?u=abc123def&id=0a1b2c3d';
    check(DestinationPages::templatesUseName($app, 'newsletter') === false, 'the example footer has a fixed name');
    $r = $admin->handle(admin_req('POST', 'form-destination', ['form' => 'newsletter', 'mode' => 'service', 'service' => 'mailchimp', 'target' => $mc], $html));
    check($r->status === 303, 'saved');
    $page = $admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'newsletter']] + $html))->body;
    contains($page, 'expects its own field names', 'a warning');
    contains($page, 'forms-&gt;name(&#039;newsletter&#039;, &#039;email&#039;)', 'and a prompt for the assistant');

    // the template does what the prompt says
    $footer = "$app->siteDir/templates/partials/footer.php";
    file_put_contents($footer, str_replace('name="email"', 'name="<?= $v->forms->name(\'newsletter\', \'email\') ?>"', (string) file_get_contents($footer)));
    check(DestinationPages::templatesUseName($app, 'newsletter') === true, 'now it uses name()');
    (new Builder(new App($app->root)))->build();
    $home = (string) file_get_contents("$app->root/public/index.html");
    contains($home, 'name="EMAIL"', 'Mailchimp gets EMAIL');
    check(!str_contains($admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'newsletter']] + $html))->body, 'expects its own field names'), 'no warning any more');
});

test('form destinations: assistants see where forms go, without secrets', function () {
    $root = destination_install([]);
    $app = new App($root);
    (new Builder($app))->build();
    Settings::update($app, static function (array $s): array {
        $s['plugins']['forms']['settings']['destinations']['contact'] = ['mode' => 'lou', 'email' => ['to' => ['x@example.com']], 'webhook' => 'form_contact'];
        return $s;
    });
    $plugins = \Lou\Plugin\Plugins::of($app);
    $d = (array) ($plugins->registry()->describers()['forms'])($plugins->context('forms'));
    check($d['form_destinations']['contact'] === ['mode' => 'lou', 'email' => ['x@example.com'], 'webhook' => true], json_encode($d['form_destinations']));
    check($d['form_destinations']['newsletter'] === ['mode' => 'lou'], 'from the config');
});

test('form destinations: in Lou Desktop only outside services can be chosen', function () {
    $root = destination_install([], desktop: true);
    $app = new App($root);
    (new Builder($app))->build();
    $admin = new \Lou\Admin\AdminApp($app, new \Lou\Db\Database($app->databaseFile()), new \Lou\Admin\ArraySession([]));
    $html = ['headers' => ['accept' => 'text/html', 'host' => '127.0.0.1:8123']];
    $list = $admin->handle(admin_req('GET', 'form-destinations', [], $html))->body;
    contains($list, 'Hidden: needs a form service');
    $page = $admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'contact']] + $html))->body;
    check((bool) preg_match('/name="mode" value="lou"[^>]* disabled/', $page), 'Lou handles them is off');
    check(!str_contains($page, 'name="email_to"'), 'no email settings');
    $csrf = preg_match('/name="_csrf" value="([^"]+)"/', $page, $m) ? $m[1] : '';
    $r = $admin->handle(admin_req('POST', 'form-destination', ['_csrf' => $csrf, 'form' => 'contact', 'mode' => 'lou', 'email_on' => '1', 'email_to' => 'a@example.com'], $html));
    check($r->status === 422 && str_contains($r->body, 'Choose a form service.'), 'a post for Lou is taken as a service without one');
    $r = $admin->handle(admin_req('POST', 'form-destination', ['_csrf' => $csrf, 'form' => 'contact', 'mode' => 'service', 'service' => 'web3forms', 'target' => 'a1b2c3d4-0000'], $html));
    check($r->status === 303, 'a service is fine, got ' . $r->status);
    contains((string) file_get_contents("$root/public/kapcsolat/index.html"), 'name="access_key" value="a1b2c3d4-0000"');
});

test('form destinations: Forminit (formerly Getform) from a pasted address, and old Getform forms keep working', function () {
    [$admin, , $app] = admin_setup();
    $html = ['headers' => ['accept' => 'text/html']];
    $r = $admin->handle(admin_req('POST', 'form-destination', ['form' => 'contact', 'mode' => 'service', 'service' => 'forminit', 'target' => 'https://forminit.com/f/abc123xyz'], $html));
    check($r->status === 303, 'saved, got ' . $r->status);
    check(Routing::of($app, 'contact')['destination'] === ['service' => 'forminit', 'id' => 'abc123xyz'], 'the id from the address');
    contains((string) file_get_contents("$app->root/public/kapcsolat/index.html"), 'action="https://forminit.com/f/abc123xyz"');
    $page = $admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'contact']] + $html))->body;
    contains($page, 'Forminit expects its own field names (such as fi-sender-email)', 'the contact template has fixed names, with Forminit\'s own example');
    check(!str_contains($page, 'value="getform"'), 'Getform is not offered for new choices');

    Settings::update($app, static function (array $s): array {
        $s['plugins']['forms']['settings']['destinations']['contact'] = ['mode' => 'service', 'destination' => ['service' => 'getform', 'id' => 'abc123']];
        return $s;
    });
    $page = $admin->handle(admin_req('GET', 'form-destination', [], ['query' => ['form' => 'contact']] + $html))->body;
    contains($page, '<option value="getform" selected>Getform (now Forminit)</option>', 'an old Getform form shows as it is');
    contains($page, 'Getform is now Forminit.');
});
