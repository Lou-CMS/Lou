<?php

declare(strict_types=1);

namespace Lou\Plugin\Forms;

use Lou\App;
use Lou\Settings;

/**
 * Where each form's submissions go, as chosen by an admin on Forms → Destinations. Stored in var/settings.json under
 * plugins.forms.settings.destinations.<form id>, a server setting that site files and assistants can't change. Once a
 * form has one, it wins over that form's 'actions' and 'destination' in site/config.php (which stay its defaults):
 *
 *   ['mode' => 'lou', 'email' => ['to' => ['info@example.com'], 'subject' => '…', 'to_by' => […]] | null,
 *    'newsletter' => ['provider' => 'mailchimp', 'list' => '…', 'double_opt_in' => true] | null,
 *    'webhook' => false | '<name under webhooks>']
 *   ['mode' => 'service', 'destination' => ['service' => 'formspree', 'id' => '…'] | ['url' => 'https://…']]
 *
 * Nothing secret is kept here: newsletter API keys and webhook addresses are in var/secrets.json (Env), a webhook under
 * webhooks.<name> (webhookName() for one typed on the page). A service's form id or embed address is public anyway:
 * it is in the page's HTML.
 */
final class Routing
{
    /** Actions the Destination page decides; any other action in site/config.php (from other plugins) is kept. */
    public const OWN_ACTIONS = ['store', 'email', 'subscribe', 'webhook'];

    /** @return array<string, array<string, mixed>> the admin's choices, by form id */
    public static function saved(App $app): array
    {
        $all = Settings::read($app)['plugins']['forms']['settings']['destinations'] ?? [];
        return is_array($all) ? array_filter($all, 'is_array') : [];
    }

    /** @return array<string, mixed>|null the admin's choice for one form, null when site/config.php decides */
    public static function of(App $app, string $formId): ?array
    {
        return self::saved($app)[$formId] ?? null;
    }

    /**
     * The site's forms as they work now: site/config.php's definitions with the admin's choices applied.
     * @return array<string, array<string, mixed>>
     */
    public static function forms(App $app): array
    {
        $forms = [];
        $saved = self::saved($app);
        foreach ((array) ($app->config['forms'] ?? []) as $id => $def) {
            if (is_array($def)) {
                $forms[(string) $id] = isset($saved[(string) $id]) ? self::apply((string) $id, $def, $saved[(string) $id]) : $def;
            }
        }
        return $forms;
    }

    /** @return array<string, mixed>|null one form as it works now, null when the site has no such form */
    public static function form(App $app, string $formId): ?array
    {
        return self::forms($app)[$formId] ?? null;
    }

    /**
     * A form definition with an admin choice applied.
     * @param array<string, mixed> $def @param array<string, mixed> $choice
     * @return array<string, mixed>
     */
    public static function apply(string $formId, array $def, array $choice): array
    {
        if (($choice['mode'] ?? '') === 'service' && is_array($choice['destination'] ?? null)) {
            $def['destination'] = $choice['destination'];
            return $def;
        }
        if (($choice['mode'] ?? '') !== 'lou') {
            return $def;
        }
        unset($def['destination']);
        $config = array_values((array) ($def['actions'] ?? []));
        $actions = [['store']];
        if (is_array($choice['email'] ?? null)) {
            // keep what the page doesn't show (reply_to) from the config's email action
            $base = [];
            foreach ($config as $a) {
                if (is_array($a) && self::type($a) === 'email') {
                    $base = $a;
                    break;
                }
            }
            unset($base['to_by']);
            $email = array_replace($base, [0 => 'email'], array_intersect_key($choice['email'], array_flip(['to', 'subject', 'to_by'])));
            unset($email['type']);
            $actions[] = $email;
        }
        if (is_array($choice['newsletter'] ?? null)) {
            $actions[] = [0 => 'subscribe'] + array_intersect_key($choice['newsletter'], array_flip(['provider', 'list', 'group', 'double_opt_in']));
        }
        if (is_string($choice['webhook'] ?? null) && $choice['webhook'] !== '') {
            $actions[] = ['webhook', 'webhook' => $choice['webhook']];   // a name under webhooks in .env.php / var/secrets.json
        } elseif (($choice['webhook'] ?? false) === true) {
            $actions[] = ['webhook', 'webhook' => self::webhookName($formId)];
        }
        foreach ($config as $a) {
            if (is_array($a) && !in_array(self::type($a), self::OWN_ACTIONS, true)) {
                $actions[] = $a;
            }
        }
        $def['actions'] = $actions;
        return $def;
    }

    /** The name of a form's webhook address in var/secrets.json (webhooks.<name>). */
    public static function webhookName(string $formId): string
    {
        return 'form_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $formId);
    }

    /** @param array<int|string, mixed> $action */
    public static function type(array $action): string
    {
        return (string) ($action[0] ?? $action['type'] ?? '');
    }

    /**
     * What a form does now, for the admin and assistants. No secrets: addresses of people and services only.
     * @param array<string, mixed> $def a form as it works now (forms())
     * @return array{mode: string, service?: string, target?: string, email?: list<string>, newsletter?: string, webhook?: bool}
     */
    public static function summary(array $def): array
    {
        if (is_array($def['destination'] ?? null)) {
            $d = $def['destination'];
            $service = (string) ($d['service'] ?? '');
            return ['mode' => 'service', 'service' => $service !== '' ? $service : 'url', 'target' => (string) ($d['id'] ?? $d['url'] ?? '')];
        }
        $out = ['mode' => 'lou'];
        foreach ((array) ($def['actions'] ?? []) as $a) {
            if (!is_array($a)) {
                continue;
            }
            match (self::type($a)) {
                'email'     => $out['email'] = array_values(array_unique(array_map('strval', [
                    ...(array) ($a['to'] ?? []),
                    ...array_merge(...array_map(static fn ($v): array => (array) $v, array_values((array) ($a['to_by']['map'] ?? [])))),
                ]))),
                'subscribe' => $out['newsletter'] = (string) ($a['provider'] ?? ''),
                'webhook'   => $out['webhook'] = true,
                default     => null,
            };
        }
        return $out;
    }
}
