<?php

declare(strict_types=1);

namespace Lou\Plugin\Forms;

use Lou\Plugin\AdminContext;
use Lou\Plugin\Context;
use Lou\Plugin\Registry;

/**
 * Forms: everything visitors send to the site. The public endpoint (<endpoint folder>/submit), the template helpers
 * ($v->forms->attrs/fields/captcha/name), forms.js, the Forms admin page and `php lou retry|submissions`. Other plugins add
 * actions and field types (extension points forms.action and forms.field), and parts of the submission page
 * (forms.submission-view, forms.submission-deleted).
 * Forms are defined under 'forms' in site/config.json; admins choose where each one's submissions go on Forms →
 * Destinations (Routing). Lou keeps the mailer, the spam checks and the database.
 */
final class Plugin implements \Lou\Plugin\Plugin
{
    public function register(Registry $r): void
    {
        $r->endpoint('submit', SubmitEndpoint::class);
        // other plugins add actions (Newsletter: subscribe) and field types (Form uploads: file):
        // $r->extend('forms.action', ['name' => …, 'class' => <Action>]), $r->extend('forms.field', ['name' => …, 'class' => <FieldType>])
        $r->extensionPoint('forms.action');
        $r->extensionPoint('forms.field');
        // and to the submission page: fn(AdminContext, array $row): string HTML shown under the values (Form uploads: the files),
        // and fn(AdminContext, int $id) called after a submission was deleted (to delete what belongs to it)
        $r->extensionPoint('forms.submission-view');
        $r->extensionPoint('forms.submission-deleted');
        $r->asset('forms.js');
        $r->viewHelpers(FormHelpers::class);
        // the submissions table came with Lou before Forms was a plugin, so Lou's schema keeps it
        $r->dataTables(['submissions']);

        foreach ([['GET', 'submissions'], ['GET', 'submission'], ['GET', 'export'], ['POST', 'submission-read'], ['POST', 'submissions-read-all']] as [$m, $route]) {
            $r->adminRoute($m, $route, AdminPages::class, 'editor');
        }
        $r->adminRoute('POST', 'delete-submission', AdminPages::class, 'admin');
        // Forms → Settings: where each form's submissions go (admins; wins over site/config.json, see Routing)
        foreach ([['GET', 'form-destinations'], ['GET', 'form-destination'], ['POST', 'form-destination'], ['POST', 'form-destination-reset']] as [$m, $route]) {
            $r->adminRoute($m, $route, DestinationPages::class, 'admin');
        }
        // Forms: Submissions (editors) and Settings (admins: where each form's submissions go)
        $r->menuItem('submissions', 'Forms', 'inbox', 'editor', ['submission', 'form-destinations', 'form-destination'],
            static fn (AdminContext $a): int => (int) $a->db->run('SELECT COUNT(*) FROM submissions WHERE read_at IS NULL')->fetchColumn(), '{n} unread', [
                ['route' => 'submissions', 'label' => 'Submissions', 'match' => ['submission']],
                ['route' => 'form-destinations', 'label' => 'Settings', 'role' => 'admin', 'match' => ['form-destination']],
            ]);
        $r->dashboard(static function (AdminContext $a): array {
            if (!\Lou\Admin\Users::atLeast($a->role(), 'editor')) {
                return [];
            }
            $since = gmdate('Y-m-d', $a->time() - 7 * 86400);
            $vars = [
                'submissions' => (int) $a->db->run('SELECT COUNT(*) FROM submissions')->fetchColumn(),
                'recentCount' => (int) $a->db->run('SELECT COUNT(*) FROM submissions WHERE created_at >= ?', [$since])->fetchColumn(),
                'latest'      => $a->db->run('SELECT id, form, lang, status, results, created_at, data, read_at FROM submissions ORDER BY id DESC LIMIT 5')->fetchAll(),
            ];
            $failed = (int) $a->db->run("SELECT COUNT(*) FROM submissions WHERE status != 'ok' AND created_at >= ?", [$since])->fetchColumn();
            return ['glance' => [$a->render('_glance-submissions', $vars)], 'widgets' => [$a->render('_latest', $vars)],
                'attention' => $failed ? [$a->render('_attention', ['failed' => $failed])] : []];
        });

        // forms that post to an outside service (Destination) need its address in form-action, and in connect-src
        // when forms.js sends them in the page
        // (Lou 0.11.4 and earlier have no csp(): forms there post to Lou or to a service their own policy allows)
        if (method_exists($r, 'csp')) {
            $r->csp(static function (Context $c): array {
                $origins = Destination::origins($c->app);
                $fetch = Destination::origins($c->app, true);   // forms.js sends these in the page (Destination::IN_PAGE)
                return array_filter(['form-action' => $origins, 'connect-src' => $fetch]);
            });
        }
        $r->guide(__DIR__ . '/guide.md');
        // assistants see where each form goes (no secrets), but only an admin changes it (Forms → Settings)
        $r->describe(static fn (Context $c): array => [
            'forms' => array_keys((array) ($c->app->config['forms'] ?? [])),
            'form_destinations' => array_map(static fn (array $def): array => Routing::summary($def), Routing::forms($c->app)),
        ]);
        $r->usage(static fn (Context $c): array => Usage::templates($c->app->siteDir . '/templates'));

        $r->cli('retry', 'Re-run failed actions (email, newsletter, webhook) of stored submissions', static function (Context $c, array $args): int {
            $res = FormProcessor::forContext($c)->retry();
            echo "Retried {$res['retried']} partial submissions, {$res['fixed']} now complete\n";
            return 0;
        });
        $r->cli('submissions', 'submissions [--form=ID]  Export submissions as CSV to stdout', static function (Context $c, array $args): int {
            $form = null;
            foreach ($args as $a) {
                if (str_starts_with($a, '--form=')) {
                    $form = substr($a, 7);
                }
            }
            echo Csv::submissions($c->db(), $form);
            return 0;
        });
    }
}
