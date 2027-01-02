<?php

declare(strict_types=1);

namespace Lou\Plugin\Forms;

use Lou\App;
use Lou\Build\Builder;
use Lou\Env;
use Lou\Http\Response;
use Lou\LouException;
use Lou\Plugin\AdminContext;
use Lou\Settings;

/**
 * Forms → Settings (admins), the Destinations list: where each form's submissions go. Either Lou handles them (always kept under Forms,
 * plus email, a newsletter list and a webhook), or the form posts straight to an outside form service. See Routing
 * for what is stored. Secrets (newsletter API keys, webhook addresses) go to var/secrets.json and are never shown again.
 */
final class DestinationPages
{
    /** Outside services whose form id goes in the address, those that need the embedded form's address, and Netlify. */
    public const ID_SERVICES = ['formspree', 'basin', 'forminit', 'getform', 'web3forms'];
    public const URL_SERVICES = ['mailchimp', 'mailerlite', 'url'];

    public function __construct(private readonly AdminContext $a)
    {
    }

    public function rGetFormDestinations(): Response
    {
        $app = $this->a->app();
        $rows = [];
        foreach (Routing::forms($app) as $id => $def) {
            $rows[$id] = [
                'summary' => Routing::summary($def),
                'fields'  => array_keys((array) ($def['fields'] ?? [])),
                'admin'   => Routing::of($app, $id) !== null,
            ];
        }
        return $this->a->page($this->a->tr('Form settings'), 'destinations', ['rows' => $rows, 'desktop' => $this->desktop()]);
    }

    public function rGetFormDestination(): Response
    {
        $id = $this->formId((string) ($this->a->req->query['form'] ?? ''));
        return $this->edit($id, $this->current($id));
    }

    public function rPostFormDestination(): Response
    {
        $app = $this->a->app();
        $id = $this->formId($this->a->req->input('form'));
        [$choice, $secrets, $errors] = $this->fromInput($id);
        if ($errors) {
            return $this->edit($id, $choice, $errors, 422);
        }
        foreach ($secrets as $key => $value) {
            Env::storeAdminSecret($app, $key, $value);
        }
        Settings::update($app, static function (array $s) use ($id, $choice): array {
            $s['plugins']['forms']['settings']['destinations'][$id] = $choice;
            return $s;
        }, $this->rebuild());
        $this->a->db->audit('admin', 'form-destination', $id . ': ' . self::describe(Routing::summary(Routing::apply($id, (array) $app->config['forms'][$id], $choice))), $this->a->user());
        return $this->a->doneAt('r=form-destination&form=' . rawurlencode($id), $this->a->tr('Destination saved. The live site was rebuilt.'));
    }

    /** Back to what site/config.json says (the webhook address stays in var/secrets.json until it's replaced). */
    public function rPostFormDestinationReset(): Response
    {
        $app = $this->a->app();
        $id = $this->formId($this->a->req->input('form'));
        Settings::update($app, static function (array $s) use ($id): array {
            unset($s['plugins']['forms']['settings']['destinations'][$id]);
            return $s;
        }, $this->rebuild());
        $this->a->db->audit('admin', 'form-destination', "$id: site files", $this->a->user());
        return $this->a->doneAt('r=form-destination&form=' . rawurlencode($id), $this->a->tr('The site’s files decide this form’s destination again. The live site was rebuilt.'));
    }

    /** Rebuilds the live site: with the admin's progress page where Lou has one for settings (after 0.13.2). */
    private function rebuild(): \Closure
    {
        $root = $this->a->app()->root;
        return method_exists($this->a, 'rebuildLive') ? $this->a->rebuildLive(...) : static fn () => (new Builder(new App($root)))->build();
    }

    /** One line for the audit log. @param array<string, mixed> $s Routing::summary() */
    public static function describe(array $s): string
    {
        if ($s['mode'] === 'service') {
            return $s['service'] . ' ' . $s['target'];
        }
        return 'lou' . (isset($s['email']) ? ', email ' . implode(' ', $s['email']) : '') . (isset($s['newsletter']) ? ", newsletter {$s['newsletter']}" : '')
            . (isset($s['webhook']) ? ', webhook' : '');
    }

    // ------------------------------------------------------------------ the page

    /**
     * @param array<string, mixed> $choice what the page shows (the saved choice, the config's, or what was just posted)
     * @param list<string> $errors
     */
    private function edit(string $id, array $choice, array $errors = [], int $status = 200): Response
    {
        $app = $this->a->app();
        $env = Env::load($app);
        $def = (array) Routing::form($app, $id);
        $fields = array_keys((array) ($app->config['forms'][$id]['fields'] ?? []));
        $service = $choice['mode'] === 'service' ? (string) ($choice['destination']['service'] ?? 'url') : '';
        $tech = null;
        if (isset($def['destination'])) {
            try {
                $d = Destination::parse($id, $def['destination']);
                $tech = ['action' => $d->action, 'hidden' => array_keys($d->hidden), 'honeypot' => $d->honeypot, 'origin' => $d->origin()];
            } catch (LouException) {
                $tech = null;
            }
        }
        return $this->a->page($this->a->tr('Destination: {form}', ['form' => $id]), 'destination', [
            'id'           => $id,
            'choice'       => $choice,
            'errors'       => $errors,
            'fields'       => $fields,
            'fromAdmin'    => Routing::of($app, $id) !== null,
            'desktop'      => $this->desktop(),
            'newsletterOn' => $this->a->plugin->other('newsletter') !== null,
            'keys'         => ['mailchimp' => (string) $env->get('mailchimp_key', '') !== '', 'mailerlite' => (string) $env->get('mailerlite_key', '') !== ''],
            'webhookName'  => $hook = is_string($choice['webhook'] ?? null) && $choice['webhook'] !== '' ? $choice['webhook'] : Routing::webhookName($id),
            'webhookSet'   => (string) $env->get("webhooks.$hook", '') !== '',
            'webhookOwn'   => $hook === Routing::webhookName($id),
            'tech'         => $tech,
            'namesNeeded'  => in_array($service, ['mailchimp', 'mailerlite', 'forminit'], true) && self::templatesUseName($app, $id) === false,
            'secretsHere'  => self::secretsHere(),
        ], $status);
    }

    /**
     * The form's destination in the page's terms, from what works now (the admin's choice or site/config.json).
     * @return array<string, mixed>
     */
    private function current(string $id): array
    {
        $app = $this->a->app();
        $saved = Routing::of($app, $id);
        if ($saved !== null && in_array($saved['mode'] ?? '', ['lou', 'service'], true)) {
            return $saved;
        }
        $def = (array) Routing::form($app, $id);
        if (is_array($def['destination'] ?? null)) {
            return ['mode' => 'service', 'destination' => $def['destination']];
        }
        $choice = ['mode' => 'lou', 'email' => null, 'newsletter' => null, 'webhook' => false];
        foreach ((array) ($def['actions'] ?? []) as $a) {
            if (!is_array($a)) {
                continue;
            }
            match (Routing::type($a)) {
                'email'     => $choice['email'] ??= array_intersect_key($a, array_flip(['to', 'subject', 'to_by'])),
                'subscribe' => $choice['newsletter'] ??= array_intersect_key($a, array_flip(['provider', 'list', 'group', 'double_opt_in'])),
                // the first webhook: its address stays where it is saved (.env.php or this page)
                'webhook'   => $choice['webhook'] = $choice['webhook'] ?: ((string) ($a['webhook'] ?? '') ?: false),
                default     => null,
            };
        }
        return $choice;
    }

    /**
     * What was posted: the choice to save, the secrets to store, and what is wrong with it.
     * @return array{array<string, mixed>, array<string, mixed>, list<string>}
     */
    private function fromInput(string $id): array
    {
        $in = fn (string $k): string => trim($this->a->req->input($k));
        $errors = [];
        $secrets = [];
        $mode = $in('mode') === 'service' || $this->desktop() ? 'service' : 'lou';

        if ($mode === 'service') {
            $service = $in('service');
            $target = $in('target');
            $dest = match (true) {
                in_array($service, self::ID_SERVICES, true) => ['service' => $service, 'id' => self::idFrom($target)],
                $service === 'netlify'                       => ['service' => 'netlify'],
                $service === 'url'                           => ['url' => $target],
                in_array($service, self::URL_SERVICES, true) => ['service' => $service, 'url' => $target],
                default                                      => null,
            };
            if ($dest === null) {
                $errors[] = $this->a->tr('Choose a form service.');
                $dest = ['url' => $target];
            } else {
                try {
                    Destination::parse($id, $dest, 'https://example.com/');
                } catch (LouException) {
                    $errors[] = in_array($service, self::ID_SERVICES, true)
                        ? $this->a->tr('Enter the form id that {service} shows (letters, digits, - and _), or paste the whole address.', ['service' => self::serviceName($service)])
                        : ($service === 'url'
                            ? $this->a->tr('Enter the https:// address the form should post to.')
                            : $this->a->tr('Enter the https:// address that {service} gives for the form. The help under the field says where to find it.', ['service' => self::serviceName($service)]));
                }
            }
            return [['mode' => 'service', 'destination' => $dest], [], $errors];
        }

        $choice = ['mode' => 'lou', 'email' => null, 'newsletter' => null, 'webhook' => false];
        if ($this->a->req->input('email_on') === '1') {
            $to = self::addresses($in('email_to'));
            $email = ['to' => $to, 'subject' => mb_substr(str_replace(["\r", "\n"], ' ', $in('email_subject')), 0, 200)];
            if ($email['subject'] === '') {
                unset($email['subject']);
            }
            if (!$to || array_filter($to, static fn (string $a): bool => !filter_var($a, FILTER_VALIDATE_EMAIL)) || count($to) > 20) {
                $errors[] = $this->a->tr('Enter up to 20 email addresses, separated by commas.');
            }
            $byField = $in('email_by_field');
            if ($byField !== '') {
                $map = [];
                foreach (preg_split('/\R/', $in('email_by_map')) ?: [] as $line) {
                    if (trim($line) === '') {
                        continue;
                    }
                    [$value, $list] = array_map('trim', explode('=', $line, 2) + [1 => '']);
                    $addrs = self::addresses($list);
                    if ($value === '' || !$addrs || array_filter($addrs, static fn (string $a): bool => !filter_var($a, FILTER_VALIDATE_EMAIL))) {
                        $errors[] = $this->a->tr('Each line under “By topic” needs a value, then =, then email addresses: {line}', ['line' => mb_substr($line, 0, 80)]);
                        continue;
                    }
                    $map[$value] = $addrs;
                }
                if (!in_array($byField, array_map('strval', array_keys((array) ($this->a->app()->config['forms'][$id]['fields'] ?? []))), true)) {
                    $errors[] = $this->a->tr('Choose one of the form’s fields for “By topic”.');
                } elseif ($map) {
                    $email['to_by'] = ['field' => $byField, 'map' => $map];
                }
            }
            $choice['email'] = $email;
        }
        if ($this->a->req->input('newsletter_on') === '1' && $this->a->plugin->other('newsletter') !== null) {
            $provider = $in('newsletter_provider') === 'mailerlite' ? 'mailerlite' : 'mailchimp';
            $list = $in('newsletter_list');
            $nl = ['provider' => $provider];
            if ($provider === 'mailchimp') {
                $nl += ['list' => $list, 'double_opt_in' => $this->a->req->input('newsletter_double') === '1'];
                if (!preg_match('/^[A-Za-z0-9]{4,40}$/', $list)) {
                    $errors[] = $this->a->tr('Enter the Mailchimp audience id (Audience → Settings → Audience name and defaults).');
                }
            } elseif ($list !== '') {
                $nl['group'] = $list;
                if (!preg_match('/^[0-9]{1,30}$/', $list)) {
                    $errors[] = $this->a->tr('A MailerLite group id is a number. Leave it empty to add people without a group.');
                }
            }
            $key = self::secretsHere() ? $in('newsletter_key') : '';
            $env = Env::load($this->a->app());
            if ($key !== '') {
                if ($provider === 'mailchimp' && !preg_match('/^[a-f0-9]{16,64}-[a-z]{2}[0-9]{1,3}$/', $key)) {
                    $errors[] = $this->a->tr('A Mailchimp API key ends with its data center, such as -us21.');
                } elseif ($provider === 'mailerlite' && !preg_match('/^[A-Za-z0-9._-]{20,2000}$/', $key)) {
                    $errors[] = $this->a->tr('That doesn’t look like a MailerLite API key.');
                }
                $secrets["{$provider}_key"] = $key;
            } elseif ((string) $env->get("{$provider}_key", '') === '') {
                $errors[] = $this->a->tr('Add the {service} API key. Lou needs it to add people to the list.', ['service' => self::serviceName($provider)]);
            }
            $choice['newsletter'] = $nl;
        }
        if ($this->a->req->input('webhook_on') === '1') {
            $url = self::secretsHere() ? $in('webhook_url') : '';
            $env = Env::load($this->a->app());
            // the address it had (a name under webhooks in .env.php or var/secrets.json), or this form's own
            $name = $in('webhook_name');
            if ($url !== '' || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $name) || (string) $env->get("webhooks.$name", '') === '') {
                $name = Routing::webhookName($id);
            }
            if ($url !== '') {
                $p = parse_url($url);
                if (!is_array($p) || strtolower($p['scheme'] ?? '') !== 'https' || ($p['host'] ?? '') === '' || preg_match('/[\s"<>]/', $url)) {
                    $errors[] = $this->a->tr('The webhook needs an https:// address.');
                }
                $secrets['webhooks'] = [$name => $url] + (array) (Env::adminSecrets($this->a->app())['webhooks'] ?? []);
            } elseif ((string) $env->get("webhooks.$name", '') === '') {
                $errors[] = $this->a->tr('Enter the webhook address.');
            }
            $choice['webhook'] = $name;
        }
        return [$choice, $errors ? [] : $secrets, $errors];
    }

    /**
     * Whether the templates that show this form write its field names with $v->forms->name(), which outside services
     * such as Mailchimp need. Null when no template shows the form.
     */
    public static function templatesUseName(App $app, string $formId): ?bool
    {
        $dir = $app->siteDir . '/templates';
        $q = preg_quote($formId, '/');
        $found = null;
        foreach (Usage::templates($dir) as $rel) {
            $code = (string) file_get_contents("$dir/$rel");
            if (preg_match("/forms->attrs\\(\\s*['\"]{$q}['\"]/", $code)) {
                if (!preg_match("/forms->name\\(\\s*['\"]{$q}['\"]/", $code)) {
                    return false;
                }
                $found = true;
            }
        }
        return $found;
    }

    /** A service's name as people know it. */
    public static function serviceName(string $service): string
    {
        return [
            'formspree' => 'Formspree', 'basin' => 'Basin', 'forminit' => 'Forminit', 'getform' => 'Getform (now Forminit)', 'web3forms' => 'Web3Forms',
            'netlify' => 'Netlify Forms', 'mailchimp' => 'Mailchimp', 'mailerlite' => 'MailerLite',
        ][$service] ?? $service;
    }

    /** A form id, also from a pasted address such as https://formspree.io/f/xyzabcd. */
    private static function idFrom(string $target): string
    {
        return preg_match('#^https://[^/]+/f/([A-Za-z0-9_-]+)/?$#', $target, $m) ? $m[1] : $target;
    }

    /** @return list<string> */
    private static function addresses(string $list): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', $list) ?: []), static fn (string $a): bool => $a !== '')));
    }

    private function formId(string $id): string
    {
        if ($id === '' || !isset($this->a->app()->config['forms'][$id]) || !is_array($this->a->app()->config['forms'][$id])) {
            throw new LouException($this->a->tr('The site has no form called {form}.', ['form' => $id]));
        }
        return $id;
    }

    /** Whether this Lou keeps newsletter keys and webhook addresses from the admin (0.12.3+; older ones: .env.php only). */
    public static function secretsHere(): bool
    {
        return in_array('webhooks', Env::ADMIN_KEYS, true);
    }

    private function desktop(): bool
    {
        $app = $this->a->app();
        return method_exists($app, 'isDesktop') && $app->isDesktop();
    }
}
