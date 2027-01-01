<?php

declare(strict_types=1);

namespace Lou\Plugin\Forms;

use Lou\Captcha\ProofOfWork;
use Lou\Captcha\Protection;
use Lou\LouException;
use Lou\Plugin\Context;
use Lou\Support\Html;
use Lou\View;

/**
 * $v->forms in templates:
 *
 *   <form<?= $v->forms->attrs('contact') ?>><?= $v->forms->fields('contact') ?> … <?= $v->forms->captcha('contact') ?></form>
 */
final class FormHelpers
{
    public function __construct(private readonly View $v, private readonly Context $ctx)
    {
    }

    /** Attributes for the <form> tag: method, action and data hooks for forms.js. */
    public function attrs(string $formId): string
    {
        $dest = $this->destination($formId);
        if ($dest !== null) {
            // an outside service (Destination): a plain post to it, without forms.js
            $attrs = ' method="post" action="' . Html::escape($dest->action) . '"';
            foreach ($dest->attrs as $name => $value) {
                $attrs .= ' ' . $name . '="' . Html::escape($value) . '"';
            }
            if ($dest->inPage()) {
                // forms.js sends it in the page and shows the site's own words, so the visitor stays on the site
                $t = new Strings($this->ctx->app, $this->page()->lang);
                $def = (array) $this->form($formId);
                $this->v->needScript($this->ctx->app->endpoint('forms.js'));
                $attrs .= ' data-form-service="' . Html::escape($dest->service) . '"'
                    . ' data-ok="' . Html::escape($t->get((string) ($def['success_message'] ?? 'form.success'))) . '"'
                    . ' data-invalid="' . Html::escape($t->get('form.error')) . '"'
                    . ' data-fail="' . Html::escape($t->get('form.error.server')) . '"';
            }
            return $attrs;
        }
        $attrs = ' method="post" action="' . Html::escape($this->ctx->app->endpoint('submit')) . '" data-form';
        if (method_exists($this->ctx->app, 'isDesktop') && $this->ctx->app->isDesktop()) {   // Lou 0.12+
            // Lou Desktop publishes static files: with no PHP behind the site, the form could only fail, so it stays hidden
            $this->site()->warn("Form '$formId' is hidden: a site made in Lou Desktop has no server to send it to. Give it a destination (an outside form service) on Forms → Settings.");
            $attrs .= ' hidden';
        }
        // a form with a file field (Form uploads plugin) has to send multipart
        foreach ((array) ($this->ctx->app->config['forms'][$formId]['fields'] ?? []) as $rules) {
            if (explode('|', (string) $rules)[0] === 'file') {
                $attrs .= ' enctype="multipart/form-data"';
                break;
            }
        }
        if ($this->protection()->formCaptcha($formId) === 'recaptcha') {
            $attrs .= ' data-recaptcha="' . Html::escape($this->protection()->siteKey('recaptcha')) . '"';
        }
        return $attrs;
    }

    /**
     * Hidden fields every form needs (form id, language, token slot, honeypot). Use inside <form{attrs}>.
     * The honeypot is hidden with the hidden attribute, so it needs no CSS.
     */
    public function fields(string $formId): string
    {
        if (!isset($this->ctx->app->config['forms'][$formId])) {
            throw new LouException("Template uses unknown form '$formId' (define it under \"forms\" in the site's settings file)");
        }
        $dest = $this->destination($formId);
        if ($dest !== null) {
            $out = '';
            foreach ($dest->hidden as $name => $value) {
                $out .= '<input type="hidden" name="' . Html::escape($name) . '" value="' . Html::escape($value) . '">';
            }
            // the service's own honeypot, if it has one: bots fill it in, the service drops those posts
            return $out . ($dest->honeypot !== null ? '<div hidden><label>Website <input type="text" name="' . Html::escape($dest->honeypot)
                . '" tabindex="-1" autocomplete="off" value=""></label></div>' : '');
        }
        $pow = '';
        if ($this->protection()->formCaptcha($formId) === 'builtin') {
            // the built-in spam check needs no widget: forms.js fills this in while the visitor types
            $this->v->needScript($this->ctx->app->endpoint('captcha.js'));
            $pow = '<input type="hidden" name="' . ProofOfWork::FIELD . '" value="">';
        }
        $this->v->needScript($this->ctx->app->endpoint('forms.js'));
        return '<input type="hidden" name="form" value="' . Html::escape($formId) . '">'
            . '<input type="hidden" name="lang" value="' . Html::escape($this->page()->lang) . '">'
            . '<input type="hidden" name="_token" value="">' . $pow
            . '<div hidden><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
    }

    /**
     * Captcha widget for the form, if an outside one (Turnstile, reCAPTCHA) is set for it. Prints nothing otherwise: the
     * built-in check has no widget (fields() adds its field). Templates call it in every form, so the admin can
     * switch a form's check on Settings → Spam protection without a template change.
     */
    public function captcha(string $formId): string
    {
        $type = $this->protection()->formCaptcha($formId);
        if ($type === null || $type === 'builtin' || $this->destination($formId) !== null) {
            return '';
        }
        $key = $this->protection()->siteKey($type);
        if ($key === '') {
            throw new LouException("Form '$formId' uses captcha '$type' but its site key is not set (Settings → Spam protection, or captcha.$type.site_key in the site's settings file)");
        }
        $this->v->needScript($this->ctx->app->endpoint('forms.js'));
        return match ($type) {
            'turnstile' => '<div class="cf-turnstile" data-sitekey="' . Html::escape($key) . '" data-language="' . Html::escape($this->page()->lang) . '"></div>'
                . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>',
            'recaptcha' => '<input type="hidden" name="g-recaptcha-response" value="">'
                . '<script src="https://www.google.com/recaptcha/api.js?render=' . rawurlencode($key) . '" async defer></script>',
            default     => throw new LouException("Unknown captcha '$type'"),
        };
    }

    /**
     * The name a field gets in the form's HTML: the field's own name, or the one the form's outside service expects
     * (Mailchimp: EMAIL, FNAME, LNAME, PHONE; MailerLite: fields[email], fields[name] …; Forminit: fi-sender-email,
     * fi-text-message …). Write fields as
     * name="<?= $v->forms->name('newsletter', 'email') ?>" and the form keeps working whatever destination an admin
     * picks on Forms → Settings. Escaped for an attribute.
     */
    public function name(string $formId, string $field): string
    {
        if (!isset($this->ctx->app->config['forms'][$formId])) {
            throw new LouException("Template uses unknown form '$formId' (define it under \"forms\" in the site's settings file)");
        }
        return Html::escape(self::serviceName($this->destination($formId)?->service, $field));
    }

    /** A field's name for an outside service (null: Lou's own endpoint, the name as it is). */
    public static function serviceName(?string $service, string $field): string
    {
        return match ($service) {
            'mailchimp'  => match (strtolower($field)) {
                'email' => 'EMAIL',
                'name', 'first_name', 'firstname', 'fname' => 'FNAME',
                'last_name', 'lastname', 'lname' => 'LNAME',
                default => strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', $field) ?? ''),
            },
            'mailerlite' => 'fields[' . preg_replace('/[^A-Za-z0-9_]/', '_', strtolower($field)) . ']',
            // Forminit: who sent it (fi-sender-…), everything else as text blocks (fi-text-<name>). The phone is a text
            // block too: fi-sender-phone only takes international numbers (+36…), which would turn local ones away
            'forminit'   => match (strtolower($field)) {
                'email' => 'fi-sender-email',
                'first_name', 'firstname', 'fname' => 'fi-sender-firstName',
                'last_name', 'lastname', 'lname' => 'fi-sender-lastName',
                default => 'fi-text-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $field),
            },
            default      => $field,
        };
    }

    /** The form as it works now; one page after the other asks, so the settings are read once per build. */
    private function form(string $formId): ?array
    {
        $site = $this->site();
        $forms = fn (): array => Routing::forms($this->ctx->app);
        return (method_exists($site, 'once') ? $site->once('forms', $forms) : $forms())[$formId] ?? null;   // Lou before 0.14 has no once()
    }

    /** The form's outside service (Destination), or null when it posts to Lou. */
    private function destination(string $formId): ?Destination
    {
        $form = $this->form($formId);
        if (!is_array($form) || !isset($form['destination'])) {
            return null;
        }
        $page = (string) ($form['success']['page'] ?? '');
        $success = '';
        if ($page !== '') {
            $success = $this->ctx->app->baseUrlConfigured()
                ? rtrim((string) $this->ctx->app->config['base_url'], '/') . $this->site()->path($page, $this->page()->lang)
                : $this->site()->path($page, $this->page()->lang);
        }
        return Destination::of($this->ctx->app, $formId, $success);
    }

    private function protection(): Protection
    {
        return new Protection($this->ctx->app);
    }

    /** The site and page being rendered. Lou 0.17 keeps them behind the plugin's context; before, $v had them. */
    private function site(): \Lou\Content\Site
    {
        if (method_exists($this->ctx, 'site')) {
            return $this->ctx->site($this->v);
        }
        /** @var \Lou\Content\Site $old Lou before 0.17: $v->site was Lou's own object */
        $old = $this->v->site;
        return $old;
    }

    private function page(): \Lou\Content\Page
    {
        if (method_exists($this->ctx, 'page')) {
            return $this->ctx->page($this->v);
        }
        /** @var \Lou\Content\Page $old Lou before 0.17: $v->page was Lou's own object */
        $old = $this->v->page;
        return $old;
    }
}
