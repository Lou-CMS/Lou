<?php

declare(strict_types=1);

namespace Lou\Plugin\Central;

use Lou\Build\ErrorPages;
use Lou\Http\Request;
use Lou\Http\Response;
use Lou\LouException;
use Lou\Plugin\Context;
use Lou\Plugin\Endpoint;
use Lou\Problems\Redact;

/**
 * <endpoint folder>/central.php: where Lou Central asks. A request is JSON: {"message": "<JSON text>", "signature":
 * "<base64>"}, an Ed25519 signature over Link::PREFIX and the message exactly as sent. A message holds:
 *
 *   {"action": "connect", "code": …, "key": "<base64 public key>", "name": …, "address": …}   signed with that key
 *   {"action": "status" | "disconnect", "link": "<id from connect>", "at": <Unix time>, "once": "<hex>"}
 *   the same with a step of Work::STEPS as the action, "run": "<hex>", and for the step lou "version": "<the one found>"
 *
 * Until an admin makes a code, and after a disconnect, there is only the site's 404 page here.
 */
final class CentralEndpoint implements Endpoint
{
    private const MAX_BYTES = 8192;

    /** For tests. */
    public static ?int $now = null;

    public function handle(Context $ctx, Request $req): Response
    {
        $link = new Link($ctx->app, self::$now);
        $connection = $link->connection();
        if ($req->method !== 'POST' || ($connection === null && $link->codeUntil() === null)) {
            return ErrorPages::response($ctx->app, 404);
        }
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            return self::refuse(501, 'sodium');
        }
        $in = strlen($req->body) <= self::MAX_BYTES ? json_decode($req->body, true) : null;
        $message = is_array($in) && is_string($in['message'] ?? null) ? $in['message'] : '';
        $m = json_decode($message, true);
        if (!is_array($m)) {
            return self::refuse(400, 'bad-request');
        }
        $signature = self::bytes($in['signature'] ?? null, SODIUM_CRYPTO_SIGN_BYTES);
        $connecting = ($m['action'] ?? null) === 'connect';
        $key = self::bytes($connecting ? $m['key'] ?? null : $connection['key'] ?? null, SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
        if ($key === null || (!$connecting && ($m['link'] ?? null) !== $connection['id'])) {
            return self::refuse(403, 'not-connected');
        }
        if ($signature === null || !sodium_crypto_sign_verify_detached($signature, Link::PREFIX . $message, $key)) {
            return self::refuse(403, 'signature');
        }
        return $connecting ? $this->connect($ctx, $link, $m, $key) : $this->answer($ctx, $link, $m, $connection);
    }

    /** @param array<array-key, mixed> $m */
    private function connect(Context $ctx, Link $link, array $m, string $key): Response
    {
        $made = $link->connect(self::text($m['code'] ?? null, 100), $key, self::text($m['name'] ?? null, 80), self::text($m['address'] ?? null, 200));
        if ($made === null) {
            return self::refuse(403, 'code');
        }
        $ctx->db()->audit('central', 'central-connect', $made['address'], $made['by']);
        return Response::json(200, ['ok' => true, 'link' => $made['id'], 'allow' => $made['allow'],
            'site' => ['name' => (string) $ctx->app->config['name'], 'url' => $link->siteUrl()]]);
    }

    /**
     * @param array<array-key, mixed> $m
     * @param array<string, mixed> $connection
     */
    private function answer(Context $ctx, Link $link, array $m, array $connection): Response
    {
        if (!is_int($m['at'] ?? null) || abs($m['at'] - $link->time()) > Link::CLOCK) {
            return self::refuse(403, 'clock', ['now' => $link->time()]);
        }
        if (!is_string($m['once'] ?? null) || !preg_match('/^[a-f0-9]{32}$/', $m['once'])) {
            return self::refuse(400, 'bad-request');
        }
        if (!$link->used((string) $connection['id'], $m['once'])) {
            return self::refuse(403, 'used');
        }
        $action = $m['action'] ?? null;
        if ($action === 'disconnect') {
            $link->disconnect();
            $ctx->db()->audit('central', 'central-disconnect', (string) $connection['address']);
            return Response::json(200, ['ok' => true]);
        }
        $needs = match (true) {
            in_array($action, ['status', 'backup'], true) => $action,
            in_array($action, Work::STEPS, true) => 'update',
            default => null,
        };
        if ($needs === null || !in_array($needs, (array) $connection['allow'], true)) {
            return self::refuse(403, 'not-allowed');
        }
        return $action === 'status' ? Response::json(200, ['ok' => true, 'status' => (new Status($ctx, $link))->collect()]) : $this->work($ctx, (string) $action, $m);
    }

    /** @param array<array-key, mixed> $m */
    private function work(Context $ctx, string $step, array $m): Response
    {
        if (!is_string($m['run'] ?? null) || !preg_match('/^[a-f0-9]{32}$/', $m['run'])) {
            return self::refuse(400, 'bad-request');
        }
        try {
            return Response::json(200, ['ok' => true] + (new Work($ctx))->step($step, $m['run'], self::text($m['version'] ?? null, 40)));
        } catch (LouException $e) {
            return self::refuse(409, 'failed', ['text' => self::reason($e, $ctx->app->root)]);
        } catch (\Throwable $e) {
            $ctx->problems()->exception('plugin:central', $e);
            return self::refuse(500, 'failed', ['text' => 'Something went wrong. The site’s Site health page has the details.']);
        }
    }

    /**
     * Why a step failed, without paths and personal data. It only goes into a JSON answer (with nosniff), never a page.
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    private static function reason(LouException $e, string $root): string
    {
        return Redact::line(Redact::text($e->getMessage(), $root), 300);
    }

    /** @param array<string, mixed> $more */
    private static function refuse(int $status, string $error, array $more = []): Response
    {
        return Response::json($status, ['ok' => false, 'error' => $error] + $more);
    }

    private static function bytes(mixed $base64, int $length): ?string
    {
        $raw = is_string($base64) ? base64_decode($base64, true) : false;
        return $raw !== false && strlen($raw) === $length ? $raw : null;
    }

    /** One line of plain text, cut to $max characters. */
    private static function text(mixed $v, int $max): string
    {
        $v = is_string($v) && preg_match('//u', $v) ? $v : '';
        return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $v)), 0, $max);
    }
}
