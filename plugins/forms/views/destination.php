<?php
/**
 * Forms → Settings → one form: Lou handles it (kept, emailed, newsletter, webhook) or an outside form service.
 * Secrets are write-only: the page says whether one is saved, never what it is.
 * @var callable $e
 * @var Lou\Admin\I18n $t
 */
use Lou\Admin\CopyField;
use Lou\Plugin\Forms\DestinationPages;

$mode = $desktop ? 'service' : $choice['mode'];
$dest = (array) ($choice['destination'] ?? []);
$service = $mode === 'service' ? (string) ($dest['service'] ?? ($dest !== [] ? 'url' : '')) : '';
$target = (string) ($dest['id'] ?? $dest['url'] ?? '');
$email = is_array($choice['email'] ?? null) ? $choice['email'] : null;
$byField = (string) ($email['to_by']['field'] ?? '');
$byMap = '';
foreach ((array) ($email['to_by']['map'] ?? []) as $value => $to) {
    $byMap .= $value . ' = ' . implode(', ', (array) $to) . "\n";
}
$nl = is_array($choice['newsletter'] ?? null) ? $choice['newsletter'] : null;
$provider = (string) ($nl['provider'] ?? 'mailchimp');
$hook = $choice['webhook'] ?? false;
$checked = static fn (bool $on): string => $on ? ' checked' : '';
$sel = static fn (string $a, string $b): string => $a === $b ? ' selected' : '';
$services = [
    'formspree'  => [$t('Copy the form’s id from its address in Formspree: https://formspree.io/f/<strong>id</strong>. You can also paste the whole address.'), true],
    'basin'      => [$t('In Basin, the form’s Setup tab shows its endpoint: https://usebasin.com/f/<strong>id</strong>. You can also paste the whole address.'), true],
    'forminit'   => [$t('In Forminit (formerly Getform), the form shows its endpoint: https://forminit.com/f/<strong>id</strong>. You can also paste the whole address. Forminit stores only fields named the Forminit way, so the template has to use <code>$v->forms->name()</code>.'), true],
    'web3forms'  => [$t('Web3Forms emails you an access key when you enter your address on web3forms.com. The key is meant to be in the page, so it isn’t a secret.'), true],
    'netlify'    => [$t('Only for sites hosted on Netlify. Nothing to enter: Netlify finds the form when the site is deployed, and shows submissions in its dashboard.'), false],
    'mailchimp'  => [$t('In Mailchimp: Audience → Signup forms → Embedded forms. In the code it shows, copy the address after action= (it contains list-manage.com/subscribe/post).'), true],
    'mailerlite' => [$t('In MailerLite: Forms → your embedded form → HTML code. Copy the address after action= (https://assets.mailerlite.com/jsonp/…/subscribe).'), true],
    'url'        => [$t('Any service that takes a normal form post at an https:// address.'), true],
];
if ($service === 'getform') {
    // a form set up before Getform became Forminit: its old address still works, and it can stay
    $services = ['getform' => [$t('Getform is now Forminit. Its old addresses keep working, so this form can stay as it is, or switch to Forminit with the same id.'), true]] + $services;
}
$prompt = $t->plain('In the site’s templates, the form {form} should work with any destination. Write the name attribute of each of its fields with $v->forms->name(), for example name=<?= $v->forms->name(\'{form}\', \'email\') ?> instead of name=email. Change nothing else.', ['form' => $id]);
?>
<div class="page-head"><h1><?= $t('Destination: {form}', ['form' => Lou\Plugin\Forms\Names::words($id)]) ?></h1>
  <div class="page-actions"><a class="btn" href="<?= $self ?>?r=form-destinations"><?= $t('Form settings') ?></a></div>
</div>
<p class="lead muted"><?= $t('Choose where this form sends what visitors fill in. Fields: {fields}.', ['fields' => implode(', ', $fields)]) ?></p>

<?php if ($errors): ?>
<div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= $e($err) ?></li><?php endforeach ?></ul></div>
<?php endif ?>
<?php if (!$fromAdmin): ?><p class="notice"><?= $t('Currently set by the site’s files. Saving here makes it a setting of this server, which site files and assistants can’t change.') ?></p><?php endif ?>

<form method="post" action="<?= $self ?>?r=form-destination" class="stack" autocomplete="off">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="form" value="<?= $e($id) ?>">
  <fieldset class="plain"><legend><?= $t('Where should submissions go?') ?></legend>
  <ul class="choices">
    <li><label class="choice"><input type="radio" name="mode" value="lou"<?= $checked($mode === 'lou') ?><?= $desktop ? ' disabled' : '' ?>>
      <span><strong><?= $t('Lou handles them') ?></strong><br><small class="muted"><?= $desktop
          ? $t('Not in Lou Desktop: the published site has no server to receive the form.')
          : $t('Every submission is kept under Forms, so nothing is lost if an email can’t be sent. You can also have it emailed, added to a newsletter list or sent to a webhook.') ?></small></span></label>
    <?php if (!$desktop): ?>
      <div class="stack choice-more">
        <div class="reveal">
        <label class="check"><input type="checkbox" name="email_on" value="1"<?= $checked($email !== null) ?>> <?= $t('Email each submission') ?></label>
        <div class="reveal-body stack">
        <label><?= $t('To') ?> <input type="text" name="email_to" value="<?= $e(implode(', ', (array) ($email['to'] ?? []))) ?>" placeholder="info@example.com" inputmode="email"></label>
        <label><?= $t('Subject') ?> <input type="text" name="email_subject" value="<?= $e((string) ($email['subject'] ?? '')) ?>" maxlength="200" placeholder="[{site}] New {form} submission"></label>
        <details class="fold fold-small"<?= $byField !== '' ? ' open' : '' ?>><summary><?= $t('By topic: other addresses for some answers') ?></summary>
          <label><?= $t('Field') ?>
            <select name="email_by_field"><option value="">—</option>
            <?php foreach ($fields as $f): ?><option value="<?= $e($f) ?>"<?= $sel($byField, (string) $f) ?>><?= $e($f) ?></option><?php endforeach ?>
            </select></label>
          <label><?= $t('One line per answer: the value, =, then addresses') ?>
            <textarea name="email_by_map" rows="3" placeholder="job = hr@example.com"><?= $e($byMap) ?></textarea></label>
          <p class="muted"><?= $t('Answers not listed go to the addresses above. Use the subject placeholders {name}, {site}, {form} or any field name.') ?></p>
        </details>
        <p class="muted"><small><?= $t('Emails are sent with the settings on Settings → Email. The reply goes to the address the visitor typed.') ?></small></p>
        </div>
        </div>

        <?php if ($newsletterOn): ?>
        <div class="reveal">
        <label class="check"><input type="checkbox" name="newsletter_on" value="1"<?= $checked($nl !== null) ?>> <?= $t('Add the email address to a newsletter list') ?></label>
        <div class="reveal-body stack">
        <div class="cols">
          <label><?= $t('Service') ?>
            <select name="newsletter_provider">
              <option value="mailchimp"<?= $sel($provider, 'mailchimp') ?>>Mailchimp</option>
              <option value="mailerlite"<?= $sel($provider, 'mailerlite') ?>>MailerLite</option>
            </select></label>
          <label><?= $t('Audience id (Mailchimp) or group id (MailerLite, optional)') ?> <input type="text" name="newsletter_list" value="<?= $e((string) ($nl['list'] ?? $nl['group'] ?? '')) ?>"></label>
        </div>
        <label class="check"><input type="checkbox" name="newsletter_double" value="1"<?= $checked((bool) ($nl['double_opt_in'] ?? true)) ?>> <?= $t('Mailchimp: send a confirmation email first (double opt-in)') ?></label>
        <?php if ($secretsHere): ?>
        <label><?= $t('API key') ?> <small class="muted"><?= $t('Mailchimp: {state}', ['state' => $keys['mailchimp'] ? $t('saved') : $t('not set')]) ?> · <?= $t('MailerLite: {state}', ['state' => $keys['mailerlite'] ? $t('saved') : $t('not set')]) ?></small>
          <input type="password" name="newsletter_key" value="" autocomplete="new-password" placeholder="<?= $t('Leave empty to keep the saved key') ?>"></label>
        <p class="muted"><small><?= $t('The key is secret: it is stored outside the web root in <code>var/secrets.json</code> and never shown again. All forms share it.') ?></small></p>
        <?php else: ?>
        <p class="muted"><small><?= $t('Put the API key in <code>.env.php</code> (<code>mailchimp_key</code> or <code>mailerlite_key</code>). Update Lou to save it here.') ?></small></p>
        <?php endif ?>
        </div>
        </div>
        <?php endif ?>

        <details class="fold fold-small"<?= $hook ? ' open' : '' ?>><summary><?= $t('Webhook: send each submission to another app (Zapier, Make, n8n…)') ?></summary>
          <div class="reveal">
          <label class="check"><input type="checkbox" name="webhook_on" value="1"<?= $checked((bool) $hook) ?>> <?= $t('Send to a webhook') ?></label>
          <div class="reveal-body stack">
          <input type="hidden" name="webhook_name" value="<?= $e($webhookName) ?>">
          <?php if ($secretsHere): ?>
          <label><?= $t('Address') ?> <small class="muted"><?= $webhookSet ? ($webhookOwn ? $t('saved') : $t('saved as {name} in .env.php', ['name' => $webhookName])) : $t('not set') ?></small>
            <input type="password" name="webhook_url" value="" autocomplete="new-password" placeholder="<?= $t('Leave empty to keep the saved address') ?>"></label>
          <p class="muted"><small><?= $t('Webhook addresses often hold a secret token, so this one is stored like a password and never shown again. Lou posts each submission to it as JSON.') ?></small></p>
          <?php else: ?>
          <p class="muted"><small><?= $t('Put the address in <code>.env.php</code> under <code>webhooks</code>, named {name}. Update Lou to save it here.', ['name' => $webhookName]) ?></small></p>
          <?php endif ?>
          </div>
          </div>
        </details>
      </div>
    <?php endif ?>
    </li>

    <li><label class="choice"><input type="radio" name="mode" value="service"<?= $checked($mode === 'service') ?>>
      <span><strong><?= $t('An outside form service') ?></strong><br><small class="muted"><?= $t('The form posts straight to the service. Lou doesn’t see or keep these submissions, and the service’s own spam check applies instead of Lou’s.') ?></small></span></label>
      <div class="stack choice-more">
        <label><?= $t('Service') ?>
          <select name="service"><option value="">—</option>
          <?php foreach ($services as $s => $_): ?><option value="<?= $e($s) ?>"<?= $sel($service, $s) ?>><?= $s === 'url' ? $t('Another service (an address)') : $e(DestinationPages::serviceName($s)) ?></option><?php endforeach ?>
          </select></label>
        <label><?= $t('Form id or address') ?> <input type="text" name="target" value="<?= $e($target) ?>" spellcheck="false"></label>
        <details class="fold fold-small"><summary><?= $t('Where to find it') ?></summary>
          <ul><?php foreach ($services as $s => [$help]): ?><li><strong><?= $s === 'url' ? $t('Another service (an address)') : $e(DestinationPages::serviceName($s)) ?>:</strong> <?= $help ?></li><?php endforeach ?></ul>
          <p class="muted"><?= $t('A form id, access key or embed address isn’t a secret: it is in the page that visitors download.') ?></p>
        </details>
        <?php if ($namesNeeded): ?>
        <div class="notice notice-warn" role="alert">
          <p><?= $t('{service} expects its own field names (such as {example}), but the template still uses fixed ones, so the service would miss the email address. Ask your assistant to change the template:', ['service' => DestinationPages::serviceName($service), 'example' => \Lou\Plugin\Forms\FormHelpers::serviceName($service, 'email')]) ?></p>
          <?= CopyField::prose('destination-prompt', $prompt, $t('Prompt for your assistant'), $t('Copy')) ?>
        </div>
        <?php endif ?>
        <?php if ($tech !== null): ?>
        <details class="fold fold-small"><summary><?= $t('Technical details') ?></summary>
          <ul>
            <li><?= $t('The form posts to') ?> <code><?= $e($tech['action']) ?></code></li>
            <?php if ($tech['hidden']): ?><li><?= $t('Hidden fields') ?>: <code><?= $e(implode(', ', $tech['hidden'])) ?></code></li><?php endif ?>
            <?php if ($tech['honeypot'] !== null): ?><li><?= $t('Spam trap field') ?>: <code><?= $e($tech['honeypot']) ?></code></li><?php endif ?>
            <?php if ($tech['origin'] !== null): ?><li><?= $t('Added to the security policy’s form-action') ?>: <code><?= $e($tech['origin']) ?></code></li><?php endif ?>
          </ul>
          <p class="muted"><?= $t('Templates that write field names with <code>$v->forms->name()</code> get the service’s names (Mailchimp: EMAIL, FNAME; MailerLite: fields[email]; Forminit: fi-sender-email, fi-text-message).') ?></p>
        </details>
        <?php endif ?>
      </div>
    </li>
  </ul>
  </fieldset>
  <p class="muted"><?= $t('Saving rebuilds the live site straight away. Submissions already kept under Forms stay there.') ?></p>
  <p><button class="btn btn-primary" type="submit"><?= $t('Save destination') ?></button></p>
</form>

<?php if ($fromAdmin): ?>
<form method="post" action="<?= $self ?>?r=form-destination-reset" class="inline" data-confirm="<?= $t('Let the site’s files decide where this form goes again?') ?>">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="form" value="<?= $e($id) ?>">
  <button class="btn btn-link" type="submit"><?= $t('Use the site’s files again') ?></button>
</form>
<?php endif ?>
