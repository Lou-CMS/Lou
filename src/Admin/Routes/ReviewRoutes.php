<?php

declare(strict_types=1);

namespace Lou\Admin\Routes;

use Lou\Admin\Previews;
use Lou\Admin\Users;
use Lou\Build\BuildLock;
use Lou\Build\CustomCode;
use Lou\Build\Output;
use Lou\Content\ChangeGroups;
use Lou\Content\ChangeList;
use Lou\Content\History;
use Lou\Content\Site;
use Lou\Content\Workspace;
use Lou\Http\Response;
use Lou\LouException;
use Lou\Support\Fs;
use Lou\Support\JsonMerge;

/**
 * Drafts, Review, publishing, share links, History and undoing a publish (SPEC 8.1).
 *
 * Part of AdminApp (`use`d there): routes and their helpers only, sharing AdminApp's state and helpers
 * ($this->req, $this->app, $this->page(), $this->tr() …). Routes are declared in AdminApp::ROUTES.
 */
trait ReviewRoutes
{
    /** Draft → staging. */
    private function rPostSubmit(): Response
    {
        $d = $this->draft();
        $d->rebase();
        if (!$d->hasChanges()) {
            throw new LouException($this->tr('Your draft has no changes to submit.'));
        }
        // the conflict screen's answers: one side for everything, or a side per value / file
        $all = $this->req->input('all');
        $choice = $this->req->post['choice'] ?? null;
        if (in_array($all, [JsonMerge::MINE, JsonMerge::THEIRS], true) || is_array($choice)) {
            $d->resolve(is_array($choice) ? $choice : $this->allChoices($d, $all));
            $this->rebuildDraftPreviews();
            if (!$d->exists()) {
                return $this->done('review', $this->tr('Nothing of yours was left to submit: their version is kept.'));
            }
        }
        if ($d->conflicts() && $this->req->input('force') !== '1') {
            return $this->conflictPage($d);
        }
        $files = $this->submitDraft($d, $this->req->input('summary'), $this->req->input('force') === '1', $ready);
        return $this->done('review', $this->tr('Submitted {n} change for review.|Submitted {n} changes for review.', ['n' => ChangeGroups::count($files)])
            . ($ready ? ' ' . $this->tr('The preview is ready.') : ''));
    }

    /** Someone else submitted changes to the same things: which version to keep? */
    private function conflictPage(Workspace $d): Response
    {
        $details = $d->conflictDetails();
        foreach ($details as &$c) {
            $file = $d->siteDir() . '/' . $c['path'];
            $c['label'] = ChangeList::label($c['path'], is_file($file) ? (string) file_get_contents($file) : null, $this->i18n()->plain(...), $this->collectionNames());
        }
        unset($c);
        return $this->page($this->tr('Conflict'), 'conflict', ['conflicts' => $details, 'summary' => $this->req->input('summary')], 409);
    }

    /**
     * The first half of publishing a draft in one step (rPostPublish): it goes onto staging, with a note of who and why,
     * as submitting does, only without a preview nobody will look at. Everything that could stop the publish is checked
     * before, so a refusal leaves the draft as it was. What waits for review already goes live with it: Review showed both,
     * and $draftRev and the staging revision make sure that it is still what they saw.
     * @return Response|string the conflict page, or the staging revision to publish
     */
    private function stageDraft(string $draftRev): Response|string
    {
        $d = $this->draft();
        if (!$d->hasChanges()) {
            throw new LouException($this->tr('Your draft has no changes to publish.'));
        }
        if ($draftRev !== (string) $d->meta()['rev']) {
            throw new LouException($this->tr('Your draft changed while you were looking at it. Look it over again.'));
        }
        if (($job = \Lou\Build\Job::active($this->app)) !== null) {
            throw \Lou\Build\Job::busy($job);
        }
        $s = Workspace::staging($this->app);
        if ($s->exists() && ($s->validate() || $s->conflicts())) {
            throw new LouException($this->tr('What is waiting for review can\'t be published yet. Settle that first.'));
        }
        $d->rebase();
        if ($d->conflicts()) {
            return $this->conflictPage($d);
        }
        $files = $d->apply();
        $s->addSubmission($this->owner(), $this->req->input('summary'), $files);
        $this->db->audit('editor', 'submit', implode(', ', $files), $this->user());
        return (string) $s->meta()['rev'];
    }

    /** One page of the person's draft as visitors would see it, in a new tab. */
    private function rPostDraftPreview(): Response
    {
        $p = (new Previews($this->app))->stable('review', 'draft:' . $this->owner(), $this->user(), 3600);
        $path = $this->req->input('path');
        return Response::redirect(Previews::urlPrefix($this->app, $p['token']) . (preg_match('#^/[a-z0-9/\-]*$#', $path) ? $path : '/'));
    }

    /** @return array<string, string|array<string, string>> every conflict of the draft settled with $side (JsonMerge::resolve() choices) */
    private function allChoices(Workspace $d, string $side): array
    {
        $out = [];
        foreach ($d->conflictDetails() as $c) {
            $out[$c['path']] = $c['fields'] === null ? $side : array_fill_keys(array_column($c['fields'], 'path'), $side);
        }
        return $out;
    }

    /** Throw away (some of) my draft: the given files, or all of it. */
    private function rPostRevert(): Response
    {
        $files = array_filter((array) ($this->req->post['files'] ?? []), 'is_string');
        $undone = ChangeGroups::count(array_values(array_intersect($this->draft()->changedFiles(), $files)));
        $files ? $this->draft()->revert($files) : $this->draft()->discard();
        $this->rebuildDraftPreviews();
        $this->db->audit('editor', 'revert', $files ? implode(', ', $files) : 'all', $this->user());
        return $this->done('review', $files ? $this->tr('Undid {n} change in your draft.|Undid {n} changes in your draft.', ['n' => $undone]) : $this->tr('Your draft was discarded.'));
    }

    private function rGetReview(): Response
    {
        $s = Workspace::staging($this->app);
        $mine = $this->draft();
        $mine->rebase();
        $drafts = [];
        foreach (Workspace::allDrafts($this->app) as $d) {
            if ($d->owner !== $this->owner() && $d->hasChanges()) {
                $drafts[] = ['owner' => $d->owner, 'files' => ChangeGroups::count($d->changedFiles()), 'updated' => $d->meta()['updated']];
            }
        }
        $vars = ['open' => $s->exists(), 'drafts' => $drafts, 'live' => is_file($this->app->varDir . '/live.json') ? Fs::readJson($this->app->varDir . '/live.json') : null,
            'mine' => null];
        $tr = $this->i18n()->plain(...);
        $names = $this->collectionNames();
        if ($mine->hasChanges()) {
            $items = ChangeList::of($mine, $diffs = $mine->diffs(), $tr, $names);
            $vars['mine'] = ['items' => $items, 'blocks' => ChangeList::blocks($mine, $items, $tr, $names), 'diffs' => $diffs, 'conflicts' => $mine->conflicts(),
                'rev' => (string) $mine->meta()['rev'], 'paths' => $this->pagePaths($mine, $items)];
        }
        if ($s->exists()) {
            $diffs = $s->diffs();
            $vars += ['meta' => $s->meta(), 'diffs' => $diffs, 'items' => $items = ChangeList::of($s, $diffs, $tr, $names),
                'blocks' => ChangeList::blocks($s, $items, $tr, $names), 'problems' => $s->validate(),
                'conflicts' => $s->conflicts(), 'preview' => $s->lastPreview()];
            $vars['views'] = $this->previewLinks($s, $vars['items'], $vars['preview']);
        }
        // templates on staging (or live) that still use helpers which moved into a plugin
        $vars['deprecated'] = \Lou\Plugin\Deprecations::find($this->app, Workspace::staging($this->app)->exists() ? Workspace::staging($this->app)->app()->siteDir : null);
        return $this->page($this->tr('Review'), 'review', $vars);
    }

    /**
     * Each changed page's address inside the staging preview, so Review can open it directly.
     * Only while the preview is current (it shows exactly what is staged); deleted pages have none.
     * @return array<string, string> file path => preview URL of that page
     */
    private function previewLinks(Workspace $s, array $items, ?array $preview): array
    {
        if (!$preview || (int) $preview['rev'] !== (int) $s->meta()['rev']) {
            return [];
        }
        return array_map(static fn (string $path): string => rtrim((string) $preview['url'], '/') . $path, $this->pagePaths($s, $items));
    }

    /** @return array<string, string> the address of each changed page that still exists, by its file */
    private function pagePaths(Workspace $w, array $items): array
    {
        try {
            $site = Site::load($w->app());
        } catch (LouException) {
            return [];
        }
        $out = [];
        foreach ($items as $it) {
            if ($it['page'] && $it['kind'] !== 'deleted' && $site->page($it['page']['id'], $it['page']['lang'])) {
                $out[$it['path']] = $site->path($it['page']['id'], $it['page']['lang']);
            }
        }
        return $out;
    }

    private function rPostReviewPreview(): Response
    {
        $s = Workspace::staging($this->app);
        $problems = $s->validate();
        if ($problems) {
            throw new LouException($this->tr('The changes waiting for review have problems:'), $problems);
        }
        $p = (new Previews($this->app))->stable('staging', 'staging', $this->user());
        $s->recordPreview($this->app->siteUrl($this->req) . Previews::urlPrefix($this->app, $p['token']) . '/', $p['result']);
        return $this->done('review', $this->tr('The preview is up to date.'));
    }

    private function rPostShare(): Response
    {
        $live = $this->req->input('live') === '1';
        $days = $live ? 1 : max(1, min(30, (int) ($this->req->input('days') ?: 7)));
        $token = (new Previews($this->app))->create($live ? 'live' : 'share', 'draft:' . $this->owner(), $days * 86400, $this->user());
        $this->db->audit('editor', $live ? 'live-preview' : 'share-preview', $token, $this->user());
        $base = $this->app->siteUrl($this->req);
        $path = $this->req->input('path');
        $path = preg_match('#^/[a-z0-9/\-]*$#', $path) ? $path : '/';
        return Response::json(200, ['ok' => true, 'url' => $base . Previews::urlPrefix($this->app, $token) . $path, 'days' => $days, 'live' => $live]);
    }

    private function rPostRevoke(): Response
    {
        (new Previews($this->app))->revoke($this->req->input('token'));
        return $this->done('share-links', $this->tr('The preview link was revoked. It stops working right away.'));
    }

    private function rGetBuilds(): Response
    {
        $builds = array_reverse(array_map('basename', glob($this->app->varDir . '/builds/before-*', GLOB_ONLYDIR) ?: []));
        $live = is_file($this->app->varDir . '/live.json') ? Fs::readJson($this->app->varDir . '/live.json') : null;
        return $this->page($this->tr('Undo a publish'), 'builds', ['builds' => $builds, 'live' => $live]);
    }

    /** Pages → Shared links: the preview and live viewer links people made from the editor. */
    private function rGetShareLinks(): Response
    {
        $previews = array_filter((new Previews($this->app))->all(), fn ($p) => in_array($p['kind'], ['share', 'live'], true));
        return $this->page($this->tr('Shared preview links'), 'share-links', ['previews' => $previews]);
    }

    private function rPostRollback(): Response
    {
        $name = $this->req->input('build');
        if (!preg_match('/^before-[0-9]{8}-[0-9]{6}-[a-f0-9]{6}$/', $name) || !is_dir($this->app->varDir . "/builds/$name")) {
            throw new LouException($this->tr('Unknown build'));
        }
        if (($job = \Lou\Build\Job::active($this->app)) !== null) {
            throw \Lou\Build\Job::busy($job);   // its swap would put the newer content back over this
        }
        BuildLock::run($this->app, fn () => $this->rollbackTo($name));   // not while a build moves the same folders
        @unlink($this->app->varDir . '/live.json');
        $this->db->audit('admin', 'rollback', $name, $this->user());
        return $this->page($this->tr('Rolled back'), 'message', ['message' => $this->tr('The live site was restored to the build {build}. Your current content is unchanged; publishing again will build from it.', ['build' => $name])]);
    }

    private function rollbackTo(string $name): void
    {
        $out = $this->app->outputDir();
        $output = new Output($this->app);
        $id = 'rollback-' . bin2hex(random_bytes(3));
        $tmp = $output->tempDir($out, $id, $output->mode());
        Fs::copyDir($this->app->varDir . "/builds/$name", $tmp, true);
        $previews = $this->app->endpoint('p');
        if (is_dir($out . $previews)) {
            Fs::ensureDir(dirname($tmp . $previews));
            rename($out . $previews, $tmp . $previews);
        }
        $old = $output->swap($tmp, $out, $id, $output->mode());
        if ($old !== null) {
            Fs::removeDir($old);
        }
    }

    private function rPostReject(): Response
    {
        $s = Workspace::staging($this->app);
        $files = $s->changedFiles();
        $s->discard();
        $previews = new Previews($this->app);
        $previews->revokeSource('staging');
        $previews->rebuild();
        $this->db->audit('editor', 'reject-staging', implode(', ', $files), $this->user());
        return $this->done('review', $this->tr('All changes waiting for review were discarded. The live site was not touched.'));
    }

    /** Take single changes back off staging (they return to the live version); the rest stays for review. */
    private function rPostStagingRevert(): Response
    {
        $s = Workspace::staging($this->app);
        $files = array_values(array_intersect($s->changedFiles(), array_filter((array) ($this->req->post['files'] ?? []), 'is_string')));
        if (!$files) {
            throw new LouException($this->tr('That change is no longer waiting for review.'));
        }
        $s->revert($files);
        $previews = new Previews($this->app);
        if (!$s->hasChanges()) {
            $s->discard();
            $previews->revokeSource('staging');
            $previews->rebuild();
        } else {
            $p = $previews->staging($this->app->siteUrl($this->req), $this->user());
            $previews->rebuild(null, $p ? [$p['token']] : []);
        }
        $this->db->audit('editor', 'unstage', implode(', ', $files), $this->user());
        return $this->done('review', $this->tr('Took back {n} change that was waiting for review. The live site was not touched.|Took back {n} changes that were waiting for review. The live site was not touched.', ['n' => ChangeGroups::count($files)]));
    }

    private function rGetHistory(): Response
    {
        $h = new History($this->app);
        $path = (string) ($this->req->query['file'] ?? '');
        return $this->page($this->tr('History'), 'history', ['entries' => $h->all($path !== '' ? $path : null), 'file' => $path, 'enabled' => $h->enabled()]);
    }

    private function rGetHistoryEntry(): Response
    {
        $h = new History($this->app);
        $id = (string) ($this->req->query['id'] ?? '');
        return $this->page($this->tr('History'), 'history-entry', ['entry' => $h->get($id), 'diffs' => $h->diffs($id)]);
    }

    /** Put old (or new) versions from a history entry into my draft; they go live through the usual submit + publish. */
    private function rPostHistoryRestore(): Response
    {
        $files = array_values(array_filter((array) ($this->req->post['files'] ?? []), 'is_string'));
        $side = $this->req->input('side') === 'after' ? 'after' : 'before';
        // custom code runs for every visitor, so only admins may bring an old version of it back
        $skip = Users::atLeast($this->role(), 'admin') ? [] : [CustomCode::FILE];
        $done = (new History($this->app))->restoreInto($this->draft(), $this->req->input('id'), $side, $files ?: null, $skip);
        $this->rebuildDraftPreviews();
        $this->db->audit('editor', 'history-restore', $this->req->input('id') . " $side: " . implode(', ', $done), $this->user());
        return $this->done('review', $this->tr('Put {n} file into your draft. Submit it to make it live.|Put {n} files into your draft. Submit it to make it live.', ['n' => count($done)]));
    }
}
