<?php

declare(strict_types=1);

namespace Lou\Plugin\Central;

use Lou\Admin\Users;
use Lou\Http\Response;
use Lou\LouException;
use Lou\Plugin\AdminContext;

/** Settings → Lou Central (admins): make a code, see what is connected, end the connection. */
final class AdminPages
{
    private readonly Link $link;

    public function __construct(private readonly AdminContext $a)
    {
        $this->link = new Link($a->app(), $a->time());
    }

    public function rGetCentral(): Response
    {
        return $this->show();
    }

    /** The code is only shown in this answer. Making one takes the password again: it gives something outside access. */
    public function rPostCentralCode(): Response
    {
        $why = $this->impossible();
        if ($why !== null) {
            throw new LouException($why);
        }
        $me = (string) $this->a->user();
        $users = $this->users();
        if ($users->verify($me, $this->a->req->input('password')) === null
            || ($users->hasTotp($me) && $users->verifySecondFactor($me, $this->a->req->input('code'), $this->a->time()) === null)) {
            $this->a->db->audit('admin', 'central-code-refused', 'wrong password or code', $me);
            throw new LouException($this->a->tr('The password or the two-step code is wrong.'));
        }
        $code = $this->link->newCode($me, $this->a->app()->siteUrl($this->a->req));
        $this->a->db->audit('admin', 'central-code', null, $me);
        return $this->show($this->address() . '#' . $code);
    }

    public function rPostCentralDisconnect(): Response
    {
        $was = $this->link->disconnect();
        if ($was !== null) {
            $this->a->db->audit('admin', 'central-disconnect', (string) $was['address'], $this->a->user());
        }
        return $this->a->done('central', $this->a->tr('Disconnected. Lou Central can’t ask this site anything any more.'));
    }

    private function show(?string $connectLink = null): Response
    {
        return $this->a->page('Lou Central', 'central', [
            'connection'  => $this->link->connection(),
            'connectLink' => $connectLink,
            'codeUntil'   => $this->link->codeUntil(),
            'impossible'  => $this->impossible(),
            'hasTotp'     => $this->users()->hasTotp((string) $this->a->user()),
            'address'     => $this->address(),
        ]);
    }

    private function address(): string
    {
        return $this->a->app()->siteUrl($this->a->req) . $this->a->app()->endpoint('central.php');
    }

    /** Why this site can't be connected, or null when it can. */
    private function impossible(): ?string
    {
        return match (true) {
            $this->a->app()->isDesktop() => $this->a->tr('This site is on your own computer, where Lou Central can’t reach it.'),
            !str_starts_with($this->address(), 'https://') => $this->a->tr('Lou Central only connects to sites with an https:// address.'),
            !function_exists('sodium_crypto_sign_verify_detached') => $this->a->tr('Lou Central needs the PHP extension sodium, which this server doesn’t have.'),
            default => null,
        };
    }

    private function users(): Users
    {
        return new Users($this->a->app()->varDir . '/users.json');
    }
}
