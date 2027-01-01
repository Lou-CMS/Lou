<?php

declare(strict_types=1);

namespace Lou\Admin\Routes;

use Lou\App;
use Lou\Build\Job;
use Lou\Content\Workspace;
use Lou\Http\Response;
use Lou\LouException;
use Lou\Problems\ProblemLog;
use Lou\Settings;
use Lou\Setup\Migrations;

/**
 * Publish and Rebuild now as jobs (Lou\Build\Job, SPEC 6): each request runs a second or two of the build, the
 * progress page shows a bar, and a small site is done in the first request (the result page as before).
 *
 * Part of AdminApp (`use`d there): routes and their helpers only. Routes are declared in AdminApp::ROUTES.
 */
trait JobRoutes
{
    /** The rebuild a settings change started in this request, see rebuildLive(). */
    private ?Job $rebuild = null;

    /**
     * Rebuild the live site after a settings change, as the $then of Settings::update(): the first part runs now.
     * Is that all, the request goes on as usual; otherwise done() shows the progress page, which leads to where
     * done() was going. A failed or cancelled build takes the setting back.
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function rebuildLive(array $before = [], array $after = []): void
    {
        $job = Job::start(new App($this->app->root), Job::REBUILD, (string) $this->user(), ['settings' => Settings::diff($before, $after)]);
        $job->run(Job::budget(Job::$first), $this->db);
        if ($job->step() === 'failed') {
            throw $job->error() ?? new LouException('The site could not be rebuilt.');
        }
        $this->rebuild = $job;
    }

    /**
     * Staging → site/ → live build. Without staging, just builds site/ (e.g. after redirect changes).
     * With draft=1 the person's own draft goes along in the same step (Review → Publish).
     */
    private function rPostPublish(): Response
    {
        $s = Workspace::staging($this->app);
        if ($s->exists() && $this->req->input('rev') !== (string) $s->meta()['rev']) {
            throw new LouException($this->tr('The changes waiting for review changed while you were looking at them. Review them again.'));
        }
        $rev = $this->req->input('rev');
        if ($this->req->input('draft') === '1') {
            $rev = $this->stageDraft($this->req->input('draft_rev'));
            if ($rev instanceof Response) {
                return $rev;
            }
        }
        $params = ['rev' => $rev, 'force' => $this->req->input('force') === '1'];
        $to = $this->app->isDesktop() ? $this->plugins()->registry()->placesToPublish() : null;
        if ($to !== null) {
            $params['places'] = ($to['choose'])($this->adminContext($to['plugin']));
            if (!$s->exists() && !$this->unpublished()) {
                return $this->sendToPlaces($params['places']);   // nothing new here, only a place that is behind
            }
        }
        $job = Job::start($this->app, Job::PUBLISH, (string) $this->user(), $params);
        $job->run(Job::budget(Job::$first), $this->db);
        return $this->jobPage($job);
    }

    /** Lou Desktop: this computer's copy has the changes, the plugin that knows the places takes over. @param list<string> $places */
    private function sendToPlaces(array $places): Response
    {
        $to = $this->plugins()->registry()->placesToPublish();
        if ($to === null) {   // switched off since
            return $this->done('review', $this->tr('The changes are published.'));
        }
        $next = ($to['send'])($this->adminContext($to['plugin']), $places);
        return $this->doneAt($next['query'], $next['message']);
    }

    /**
     * Before a rebuild: a site in an older format is moved to this version's (an update brought a new format). A site
     * that can't be moved is rebuilt as it is, which Lou still reads, and Site health says why.
     */
    private function migrate(): void
    {
        try {
            $done = Migrations::run(new App($this->app->root), (string) $this->user());
        } catch (LouException $e) {
            ProblemLog::for($this->app)->record('migrate-failed', 'admin', $e->getMessage());
            return;
        }
        if ($done !== null) {
            $this->db->audit('admin', 'migrate', "site format {$done['from']} → {$done['to']}", $this->user());
        }
    }

    /** Rebuild the live site and previews with the code on disk (after an update). */
    private function rPostRebuild(): Response
    {
        $this->migrate();
        $job = Job::start(new App($this->app->root), Job::REBUILD, (string) $this->user());
        $job->run(Job::budget(Job::$first), $this->db);
        return $this->jobPage($job);
    }

    /** admin.js on the progress page: run the next part and say where it got to. */
    private function rPostJobStep(): Response
    {
        $job = $this->job($this->req->input('job'));
        $job->run(Job::budget(Job::STEP), $this->db);
        $job = $this->job($job->id);
        return Response::json(200, ['ok' => true, 'finished' => !$job->unfinished(), 'percent' => $job->percent(),
            'label' => $this->jobLabel($job), 'url' => $this->self() . '?r=job&job=' . $job->id] + $job->pages());
    }

    /**
     * The progress page of a job, or its result once it is done. With the job's secret (the no-JavaScript reload
     * link) it first runs a part.
     */
    private function rGetJob(): Response
    {
        $job = $this->job((string) ($this->req->query['job'] ?? ''));
        if ($job->unfinished() && hash_equals($job->secret(), (string) ($this->req->query['step'] ?? ''))) {
            $job->run(Job::budget(), $this->db);
            $job = $this->job($job->id);
        }
        return $this->jobPage($job);
    }

    private function rPostJobCancel(): Response
    {
        $job = $this->job($this->req->input('job'));
        $applied = $job->applied();
        $job->cancel();
        if ($job->forSettings()) {
            $this->db->audit('admin', 'settings', 'cancelled: the change was taken back', $this->user());
            return $this->doneAt($job->after()['query'] ?? 'r=settings', $this->tr('The build was cancelled. The setting is back to what it was, and the live site was not changed.'));
        }
        return $this->done('review', $applied
            ? $this->tr('The build was cancelled and the live site was not changed. The published changes are saved and go live with the next publish (Rebuild the live site).')
            : $this->tr('The build was cancelled. Nothing was changed.'));
    }

    private function job(string $id): Job
    {
        $job = Job::load($this->app, $id) ?? throw new LouException($this->tr('That publish no longer exists.'));
        if ($job->kind() === Job::REBUILD && $this->role() !== 'admin') {
            throw new LouException('You are not allowed to do that.');
        }
        return $job;
    }

    private function jobPage(Job $job): Response
    {
        if ($job->step() === 'failed') {
            $error = $job->error();
            return $this->page($this->tr('Error'), 'message', ['message' => $error ? $this->trError($error) : '', 'error' => true]);
        }
        if ($job->step() === 'cancelled') {
            return $this->done('review', $this->tr('The build was cancelled. Nothing was changed.'));
        }
        if ($job->step() === 'done') {
            $r = $job->result() ?? throw new LouException($this->tr('That publish no longer exists.'));
            if ($job->after() !== null) {
                return $this->doneAt($job->after()['query'], $job->after()['message']);
            }
            if ($job->kind() === Job::REBUILD) {
                return $this->page($this->tr('Rebuilt'), 'message', ['message' => $this->tr('The site was rebuilt with Lou {version} ({n} pages).', ['version' => App::VERSION, 'n' => $r['result']['pages']])]);
            }
            if ($this->app->isDesktop() && ($places = $job->takePlaces()) !== null) {
                return $this->sendToPlaces($places);
            }
            if (!empty($r['git_error'])) {
                $r['result']['warnings'][] = $this->tr('The Git commit failed: {error}', ['error' => $r['git_error']]);
            }
            return $this->page($this->tr('Published'), 'published', ['result' => $r['result'], 'applied' => $r['applied'],
                'git' => $r['git'] !== null ? $this->tr('Committed to Git as {hash}.', ['hash' => $r['git']]) : null, 'safety' => $r['safety']]);
        }
        $self = $this->self();
        return $this->page($job->kind() === Job::REBUILD ? $this->tr('Rebuilding the site') : $this->tr('Publishing your changes'), 'job', [
            'job' => $job, 'label' => $this->jobLabel($job), 'budget' => (int) Job::budget(Job::STEP), 'heading' => $job->kind() === Job::REBUILD ? $this->tr('Rebuilding the site') : $this->tr('Publishing your changes'),
            'resultUrl' => "$self?r=job&job={$job->id}",
            // without JavaScript, the page reloads itself and each load runs a part (the layout puts it in <noscript>)
            'refreshUrl' => "$self?r=job&job={$job->id}&step={$job->secret()}",
        ]);
    }

    private function jobLabel(Job $job): string
    {
        $pages = $job->pages();
        return match ($job->step()) {
            'prepare' => $job->kind() === Job::PUBLISH ? $this->tr('Saving a backup and your changes') : $this->tr('Getting ready'),
            'render'  => $this->tr('Building pages ({done} of {total})', ['done' => number_format($pages['done']), 'total' => number_format($pages['total'])]),
            'finish'  => $this->tr('Putting the new version live'),
            default   => $this->tr('Done'),
        };
    }
}
