<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use Pollora\VersionCheck\Infrastructure\Sources\GitHubSource;
use Pollora\VersionCheck\Infrastructure\Sources\HttpGet;

const GET_URL = 'https://api.github.com/repos/acme/crm/tags';
const GET_TOKEN = ['Authorization' => 'Bearer fake-token'];

/**
 * Answer WordPress HTTP requests from a map of URL => [status, Location, body], recording each request.
 *
 * @param  array<string, array{0: int, 1?: mixed, 2?: string}>  $answers
 * @param  array<int, array{url: string, arguments: array<string, mixed>}>  $requests
 */
function redirectingHttp(array $answers, array &$requests): void
{
    Functions\when('wp_remote_get')->alias(function (string $url, array $arguments = []) use ($answers, &$requests): array {
        $requests[] = ['url' => $url, 'arguments' => $arguments];
        [$code, $location, $body] = ($answers[$url] ?? [404]) + [1 => '', 2 => '{}'];

        return ['code' => $code, 'location' => $location, 'body' => $body];
    });
    Functions\when('is_wp_error')->alias(fn (mixed $response): bool => $response === 'error');
    Functions\when('wp_remote_retrieve_response_code')->alias(fn (array $response): int => $response['code']);
    Functions\when('wp_remote_retrieve_header')->alias(fn (array $response, string $header): mixed => $response[$header]);
    Functions\when('wp_remote_retrieve_body')->alias(fn (array $response): string => $response['body']);
}

describe('HttpGet with credentials', function (): void {
    it('does not leave the redirects to WordPress', function (array $headers): void {
        $requests = [];
        redirectingHttp([GET_URL => [200, '', '{"ok":true}']], $requests);

        expect((new HttpGet)->json(GET_URL, $headers))->toBe(['ok' => true])
            ->and($requests[0]['arguments']['redirection'])->toBe(0)
            ->and($requests[0]['arguments']['headers'])->toBe(['Accept' => 'application/json', ...$headers]);
    })->with([
        'a bearer token' => [GET_TOKEN],
        'any casing' => [['authorization' => 'Bearer fake-token']],
        'a cookie' => [['Cookie' => 'session=fake']],
        'a header of its own' => [['X-Api-Key' => 'fake']],
        'after an Accept header' => [['Accept' => 'application/vnd.github+json', 'Authorization' => 'Bearer fake-token']],
    ]);

    it('follows a redirect that stays on the same origin, with the same arguments', function (int $status): void {
        $requests = [];
        $target = 'https://api.github.com/repositories/42/tags';
        redirectingHttp([GET_URL => [$status, $target], $target => [200, '', '[{"name":"v1.0.0"}]']], $requests);

        expect((new HttpGet)->json(GET_URL, GET_TOKEN))->toBe([['name' => 'v1.0.0']])
            ->and(array_column($requests, 'url'))->toBe([GET_URL, $target])
            ->and($requests[1]['arguments'])->toBe($requests[0]['arguments']);
    })->with([301, 302, 303, 307, 308]);

    it('sends nothing anywhere else', function (mixed $location): void {
        $requests = [];
        redirectingHttp([GET_URL => [302, $location]], $requests);

        expect((new HttpGet)->json(GET_URL, GET_TOKEN))->toBeNull()
            ->and(array_column($requests, 'url'))->toBe([GET_URL])
            ->and($requests[0]['arguments']['redirection'])->toBe(0);
    })->with([
        'another host' => ['https://elsewhere.example/tags'],
        'a host that starts alike' => ['https://api.github.com.elsewhere.example/tags'],
        'the origin as user information' => ['https://api.github.com@elsewhere.example/tags'],
        'plain HTTP' => ['http://api.github.com/tags'],
        'another port' => ['https://api.github.com:8443/tags'],
        'a protocol-relative URL' => ['//elsewhere.example/tags'],
        'a relative path' => ['/repositories/42/tags'],
        'the host written another way' => ['https://API.github.com/tags'],
        'no Location' => [''],
        'several Location headers' => [['https://api.github.com/a', 'https://elsewhere.example/b']],
    ]);

    it('stops at a redirect that leaves the origin after one that did not', function (): void {
        $requests = [];
        $target = 'https://api.github.com/repositories/42/tags';
        redirectingHttp([GET_URL => [301, $target], $target => [302, 'https://elsewhere.example/tags']], $requests);

        expect((new HttpGet)->json(GET_URL, GET_TOKEN))->toBeNull()
            ->and(array_column($requests, 'url'))->toBe([GET_URL, $target]);
    });

    it('keeps the port of the first URL', function (): void {
        $requests = [];
        redirectingHttp([
            'http://127.0.0.1:8931' => [302, 'http://127.0.0.1:8931/next'],
            'http://127.0.0.1:8931/next' => [302, 'http://127.0.0.1:8932/next'],
        ], $requests);

        expect((new HttpGet)->json('http://127.0.0.1:8931', GET_TOKEN))->toBeNull()
            ->and(array_column($requests, 'url'))->toBe(['http://127.0.0.1:8931', 'http://127.0.0.1:8931/next']);
    });

    it('follows five redirects and no more', function (): void {
        $requests = [];
        redirectingHttp([GET_URL => [302, GET_URL]], $requests);

        expect((new HttpGet)->json(GET_URL, GET_TOKEN))->toBeNull()
            ->and($requests)->toHaveCount(6);
    });

    it('follows nothing from a URL whose origin it cannot read', function (): void {
        $requests = [];
        redirectingHttp(['api.github.com/tags' => [302, 'https://api.github.com/tags']], $requests);

        expect((new HttpGet)->json('api.github.com/tags', GET_TOKEN))->toBeNull()
            ->and($requests)->toHaveCount(1)
            ->and($requests[0]['arguments']['redirection'])->toBe(0);
    });

    it('answers null when a redirect it follows ends in an error', function (): void {
        $calls = 0;
        $redirects = [];
        redirectingHttp([], $redirects);
        Functions\when('wp_remote_get')->alias(function () use (&$calls): mixed {
            return ++$calls === 1 ? ['code' => 301, 'location' => 'https://api.github.com/next', 'body' => ''] : 'error';
        });

        expect((new HttpGet)->json(GET_URL, GET_TOKEN))->toBeNull()
            ->and($calls)->toBe(2);
    });

    it('follows the redirect GitHub answers for a renamed repository', function (): void {
        $requests = [];
        $listed = 'https://api.github.com/repos/acme/crm/tags?per_page=100';
        // The shape GitHub answers: a 301 to the numeric id of the repository, as an absolute URL
        $moved = 'https://api.github.com/repositories/123456789/tags?per_page=100';
        redirectingHttp([$listed => [301, $moved], $moved => [200, '', '[{"name":"v3.1.0"}]']], $requests);

        expect((new HttpGet)->json($listed, GET_TOKEN))->toBe([['name' => 'v3.1.0']])
            ->and(array_column($requests, 'url'))->toBe([$listed, $moved])
            ->and($requests[1]['arguments']['headers']['Authorization'])->toBe('Bearer fake-token');
    });

    it('reads the tags of a renamed private repository, and keeps the token on the API', function (): void {
        $requests = [];
        redirectingHttp([
            'https://api.github.com/repos/acme/crm/releases/latest' => [302, 'https://elsewhere.example/latest'],
            'https://api.github.com/repos/acme/crm/tags?per_page=100' => [301, 'https://api.github.com/repositories/42/tags?per_page=100'],
            'https://api.github.com/repositories/42/tags?per_page=100' => [200, '', '[{"name":"v2.0.0"}]'],
        ], $requests);

        expect((new GitHubSource(new HttpGet, 'acme/crm', 'fake-token'))->latest('acme/crm'))->toBe('2.0.0')
            ->and(array_filter(array_column($requests, 'url'), fn (string $url): bool => ! str_starts_with($url, 'https://api.github.com/')))->toBe([]);
    });
});

describe('HttpGet without credentials', function (): void {
    it('leaves the redirects to WordPress, as before', function (array $headers, array $sent): void {
        $requests = [];
        redirectingHttp([GET_URL => [302, 'https://elsewhere.example/tags']], $requests);

        expect((new HttpGet)->json(GET_URL, $headers))->toBeNull()
            ->and($requests)->toBe([['url' => GET_URL, 'arguments' => ['timeout' => 5, 'headers' => $sent]]]);
    })->with([
        'no header' => [[], ['Accept' => 'application/json']],
        'an Accept header' => [['Accept' => 'application/vnd.github+json'], ['Accept' => 'application/vnd.github+json']],
        'an Accept header in lower case' => [['accept' => 'text/json'], ['Accept' => 'application/json', 'accept' => 'text/json']],
    ]);
});
