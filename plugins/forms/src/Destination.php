<?php

declare(strict_types=1);

namespace Lou\Plugin\Forms;

use Lou\App;
use Lou\LouException;

/**
 * Where a form sends its data when it doesn't go to Lou's own submit endpoint: an outside form service. For sites with
 * no PHP behind them (Lou Desktop, static hosts), and for anyone who would rather use a service they already pay for.
 *
 *   'contact' => [
 *       'fields'      => [...],                                       // still documents the form; the service checks it
 *       'destination' => ['service' => 'formspree', 'id' => 'xyzabcd'],
 *   ],
 *
 * Services: formspree, basin, forminit (id = the form's id in its URL), web3forms (id = the access key), netlify
 * (Netlify Forms, nothing else needed), mailchimp and mailerlite (url = the action of the service's own embedded
 * form), or any https address: ['url' => 'https://example.com/forms/contact']. getform still works for forms set up
 * before Getform became Forminit (its old addresses keep answering).
 *
 * The form then posts straight to the service: no token, no built-in spam check, no forms.js, nothing stored in Lou.
 * Field names must be the ones the service expects (Mailchimp: EMAIL, FNAME; MailerLite: fields[email]; Forminit:
 * fi-sender-email, fi-text-message); $v->forms->name() writes them. Each
 * service's own honeypot field is added where it has one. Live builds allow the service's address in the security
 * policy's form-action.
 */
final class Destination
{
    public const SERVICES = ['formspree', 'basin', 'forminit', 'web3forms', 'netlify', 'mailchimp', 'mailerlite'];

    /**
     * Services that answer a fetch() from the site (CORS, or the site itself for Netlify): forms.js sends these forms in
     * the page and shows the site's own messages, so visitors stay on the site. Without JavaScript the form still posts
     * the plain way and the service shows its own page. Mailchimp and MailerLite embeds only answer JSONP, which the
     * site's security policy doesn't allow, so they (and unknown addresses) always post the plain way.
     */
    public const IN_PAGE = ['formspree', 'basin', 'forminit', 'getform', 'web3forms', 'netlify'];

    /**
     * @param array<string, string> $hidden hidden fields the service needs
     * @param array<string, string> $attrs  extra attributes of the <form> tag
     */
    private function __construct(
        public readonly string $service,
        public readonly string $action,
        public readonly array $hidden = [],
        public readonly ?string $honeypot = null,
        public readonly array $attrs = [],
    ) {
    }

    /**
     * The form's destination (the admin's choice on Forms → Settings, else site/config.json), or null when it
     * posts to Lou.
     * @param string $successUrl the success page's address (Netlify shows it, Web3Forms redirects to it when absolute)
     */
    public static function of(App $app, string $formId, string $successUrl = ''): ?self
    {
        $raw = Routing::form($app, $formId)['destination'] ?? null;
        return $raw === null ? null : self::parse($formId, $raw, $successUrl);
    }

    /** @param mixed $raw the form's 'destination' */
    public static function parse(string $formId, mixed $raw, string $successUrl = ''): self
    {
        $where = "Form '$formId': destination";
        if (!is_array($raw)) {
            throw new LouException("$where must be an array such as ['service' => 'formspree', 'id' => '…'] or ['url' => 'https://…']");
        }
        $service = (string) ($raw['service'] ?? '');
        $id = (string) ($raw['id'] ?? '');
        $url = (string) ($raw['url'] ?? '');
        if ($service === '') {
            return new self('url', self::httpsUrl($url, $where));
        }
        $needId = static function () use ($id, $where, $service): string {
            if (!preg_match('/^[A-Za-z0-9_-]{4,64}$/', $id)) {
                throw new LouException("$where: $service needs the form's id (letters, digits, - and _), such as 'id' => 'xyzabcd'");
            }
            return $id;
        };
        return match ($service) {
            'formspree' => new self($service, 'https://formspree.io/f/' . $needId(), [], '_gotcha'),
            'basin'     => new self($service, 'https://usebasin.com/f/' . $needId(), [], '_gotcha'),
            // Forminit (Getform until 2026) takes plain posts at /f/<id>; its fields are named fi-… ($v->forms->name())
            'forminit'  => new self($service, 'https://forminit.com/f/' . $needId()),
            // Getform's old addresses keep working: forms set up before the rename may stay as they are
            'getform'   => new self($service, 'https://getform.io/f/' . $needId(), [], '_gotcha'),
            'web3forms' => new self($service, 'https://api.web3forms.com/submit',
                ['access_key' => $needId()] + (preg_match('#^https://#', $successUrl) ? ['redirect' => $successUrl] : []), 'botcheck'),
            // Netlify finds the form in the HTML when the site is deployed, and shows the action page after a post
            'netlify'   => new self($service, $successUrl, ['form-name' => $formId], 'website',
                ['name' => $formId, 'data-netlify' => 'true', 'netlify-honeypot' => 'website']),
            'mailchimp' => self::mailchimp(self::httpsUrl($url, $where), $where),
            'mailerlite' => self::mailerlite(self::httpsUrl($url, $where), $where),
            default     => throw new LouException("$where: unknown service '$service' (use " . implode(', ', self::SERVICES) . ", or 'url' for any other address)"),
        };
    }

    /** Whether forms.js sends this form in the page (IN_PAGE). */
    public function inPage(): bool
    {
        return in_array($this->service, self::IN_PAGE, true);
    }

    /** scheme://host[:port] for the security policy's form-action, or null when the form posts to the site itself. */
    public function origin(): ?string
    {
        $p = parse_url($this->action);
        if (!is_array($p) || !isset($p['scheme'], $p['host'])) {
            return null;
        }
        return strtolower($p['scheme'] . '://' . $p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /**
     * The outside addresses the site's forms post to (for form-action; with $inPage only those forms.js sends to, for
     * connect-src); invalid ones are left out.
     * @return list<string>
     */
    public static function origins(App $app, bool $inPage = false): array
    {
        $out = [];
        foreach (Routing::forms($app) as $formId => $form) {
            if (!is_array($form) || !isset($form['destination'])) {
                continue;
            }
            try {
                $dest = self::parse((string) $formId, $form['destination']);
                $origin = !$inPage || $dest->inPage() ? $dest->origin() : null;
            } catch (LouException) {
                continue;   // the build reports it where the template uses the form
            }
            if ($origin !== null && !in_array($origin, $out, true)) {
                $out[] = $origin;
            }
        }
        return $out;
    }

    private static function httpsUrl(string $url, string $where): string
    {
        $p = parse_url($url);
        if (!is_array($p) || strtolower($p['scheme'] ?? '') !== 'https' || ($p['host'] ?? '') === '' || isset($p['user']) || isset($p['pass'])
            || preg_match('/[\s"<>]/', $url)) {
            throw new LouException("$where needs an https:// address, such as 'url' => 'https://example.com/forms/contact'");
        }
        return $url;
    }

    /** Mailchimp's embedded form: https://<account>.<dc>.list-manage.com/subscribe/post?u=…&id=…, honeypot b_<u>_<id>. */
    private static function mailchimp(string $url, string $where): self
    {
        $p = (array) parse_url($url);
        parse_str((string) ($p['query'] ?? ''), $q);
        $u = (string) ($q['u'] ?? '');
        $id = (string) ($q['id'] ?? '');
        if (!preg_match('/(^|\.)list-manage\.com$/', strtolower((string) ($p['host'] ?? ''))) || !str_starts_with((string) ($p['path'] ?? ''), '/subscribe/post')
            || !preg_match('/^[a-f0-9]{6,40}$/i', $u) || !preg_match('/^[a-f0-9]{6,40}$/i', $id)) {
            throw new LouException("$where: mailchimp needs the action address of Mailchimp's embedded form, such as https://example.us1.list-manage.com/subscribe/post?u=…&id=…");
        }
        return new self('mailchimp', $url, [], "b_{$u}_{$id}");
    }

    /** MailerLite's embedded form: https://assets.mailerlite.com/jsonp/<account>/forms/<form>/subscribe. */
    private static function mailerlite(string $url, string $where): self
    {
        $p = (array) parse_url($url);
        if (strtolower((string) ($p['host'] ?? '')) !== 'assets.mailerlite.com' || !preg_match('#^/jsonp/\d+/forms/\d+/subscribe$#', (string) ($p['path'] ?? ''))) {
            throw new LouException("$where: mailerlite needs the action address of MailerLite's embedded form, such as https://assets.mailerlite.com/jsonp/123456/forms/123456789/subscribe");
        }
        return new self('mailerlite', $url, ['ml-submit' => '1', 'anticsrf' => 'true']);
    }
}
