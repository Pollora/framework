<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Pollora\Modules\Domain\Exceptions\ModuleException;
use Pollora\Modules\Infrastructure\Services\ModuleDownloader;
use Pollora\Modules\Infrastructure\Services\ModuleScaffolderService;
use Symfony\Component\Console\Output\BufferedOutput;

const API_TOKEN = 'sentinel-value-that-must-never-show';
const API_TAGS = 'api.github.com/repos/Pollora/theme-default/tags*';
const API_REPOSITORY = 'api.github.com/repos/Pollora/theme-default';
const TAG_ARCHIVE = 'github.com/Pollora/theme-default/archive/refs/tags/v1.0.0.zip';
const TAG_CHECKSUM = 'github.com/Pollora/theme-default/releases/download/v1.0.0/module.sha256';
const TAG_STORAGE = 'release-assets.githubusercontent.com/module.sha256';

function tokenDownloader(string $tmp): ModuleDownloader
{
    return new class('Pollora/theme-default', $tmp) extends ModuleDownloader
    {
        public function __construct(string $repository, private readonly string $tmp)
        {
            parent::__construct($repository);
        }

        protected function getTempPath(string $filename): string
        {
            return $this->tmp.'/scratch/'.$filename;
        }

        public function defaultBranch(): string
        {
            return $this->getDefaultBranch();
        }
    };
}

function tokenArchive(string $path): string
{
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('theme-default-1.0.0/style.css', '/* theme */');
    $zip->close();

    return (string) file_get_contents($path);
}

/**
 * The Authorization header of every request sent, by URL.
 *
 * @return array<string, string>
 */
function sentAuthorizations(): array
{
    return Http::recorded()
        ->mapWithKeys(fn (array $pair): array => [$pair[0]->url() => $pair[0]->header('Authorization')[0] ?? ''])
        ->all();
}

/**
 * The refusal of a download whose version has to be read from the list of tags.
 */
function tagRefusal(string $tmp): ModuleException
{
    try {
        tokenDownloader($tmp)->downloadAndExtract($tmp.'/themes');
    } catch (ModuleException $moduleException) {
        return $moduleException;
    }

    throw new RuntimeException('The download was not refused.');
}

beforeEach(function (): void {
    $this->tmp = sys_get_temp_dir().'/pollora-token-'.uniqid();
    File::ensureDirectoryExists($this->tmp);
    config(['modules.versions.github_token' => API_TOKEN]);
    Http::preventStrayRequests();
});

afterEach(function (): void {
    File::deleteDirectory($this->tmp);
});

describe('ModuleDownloader with a GitHub token', function (): void {
    it('sends it to api.github.com and nowhere else', function (): void {
        $archive = tokenArchive($this->tmp.'/source.zip');
        Http::fake([
            API_TAGS => Http::response([['name' => 'v1.0.0']]),
            'https://'.TAG_ARCHIVE => Http::response($archive),
            'https://'.TAG_CHECKSUM => Http::response('', 302, ['Location' => 'https://'.TAG_STORAGE]),
            'https://'.TAG_STORAGE => Http::response(hash('sha256', $archive)),
        ]);

        tokenDownloader($this->tmp)->downloadAndExtract($this->tmp.'/themes');

        expect(sentAuthorizations())->toBe([
            'https://api.github.com/repos/Pollora/theme-default/tags?per_page=100' => 'Bearer '.API_TOKEN,
            'https://'.TAG_ARCHIVE => '',
            'https://'.TAG_CHECKSUM => '',
            'https://'.TAG_STORAGE => '',
        ]);
    });

    it('authenticates every other request to the API', function (): void {
        Http::fake([
            API_TAGS => Http::response([['name' => 'v1.0.0']]),
            API_REPOSITORY => Http::response(['default_branch' => 'trunk']),
        ]);
        $downloader = tokenDownloader($this->tmp);

        expect($downloader->getAvailableVersions())->toBe(['v1.0.0'])
            ->and($downloader->getRepositoryInfo())->toBe(['default_branch' => 'trunk'])
            ->and($downloader->defaultBranch())->toBe('trunk')
            ->and(array_unique(array_values(sentAuthorizations())))->toBe(['Bearer '.API_TOKEN]);
        Http::assertSentCount(3);
    });

    it('drops the white space a secrets file leaves around it', function (): void {
        config(['modules.versions.github_token' => ' '.API_TOKEN."\n"]);
        Http::fake([API_TAGS => Http::response([])]);

        tokenDownloader($this->tmp)->getAvailableVersions();

        Http::assertSent(fn (Request $request): bool => $request->header('Authorization') === ['Bearer '.API_TOKEN]);
    });

    it('sends nothing when there is no token', function (mixed $token): void {
        config(['modules.versions.github_token' => $token]);
        Http::fake([API_TAGS => Http::response([['name' => 'v1.0.0']])]);

        tokenDownloader($this->tmp)->getAvailableVersions();

        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('Authorization'));
    })->with([
        'unset' => [null],
        'empty' => [''],
        'blank' => [" \n"],
        'not a string' => [false],
    ]);

    it('refuses a value no header can carry, without showing it or sending anything', function (string $token): void {
        config(['modules.versions.github_token' => $token]);
        Http::fake();

        $refusal = tagRefusal($this->tmp);

        expect($refusal->getMessage())->toContain('MODULES_GITHUB_TOKEN', 'Nothing was sent')
            ->not->toContain('sentinel');
        Http::assertNothingSent();
    })->with([
        'line break inside' => ["sentinel\r\nX-Injected: 1"],
        'space inside' => ['sentinel value'],
        'outside ASCII' => ["sentinel-\u{00E9}"],
    ]);

    it('follows a redirect that stays on the API, still authenticated', function (int $status): void {
        Http::fake([
            API_TAGS => Http::response('', $status, ['Location' => 'https://api.github.com/repositories/42/tags?per_page=100']),
            'api.github.com/repositories/42/tags*' => Http::response([['name' => 'v2.0.0']]),
        ]);

        expect(tokenDownloader($this->tmp)->getAvailableVersions())->toBe(['v2.0.0'])
            ->and(array_unique(array_values(sentAuthorizations())))->toBe(['Bearer '.API_TOKEN]);
        Http::assertSentCount(2);
    })->with([301, 302, 303, 307, 308]);

    it('does not follow a redirect that leaves the API, and installs nothing', function (string $location): void {
        Http::fake([API_TAGS => Http::response('', 301, ['Location' => $location])]);

        expect(tagRefusal($this->tmp)->getMessage())->toContain('(HTTP 301)');
        Http::assertSentCount(1);
    })->with([
        'another host' => ['https://example.com/tags'],
        'a look-alike host' => ['https://api.github.com.example.com/tags'],
        'user info before another host' => ['https://api.github.com@example.com/tags'],
        'the API in a query string' => ['https://example.com/?u=https://api.github.com/'],
        'plain HTTP' => ['http://api.github.com/repositories/42/tags'],
        'github.com' => ['https://github.com/Pollora/theme-default/tags'],
        'no location' => [''],
    ]);

    it('only follows a Location on a redirect status', function (): void {
        Http::fake([API_TAGS => Http::response('', 403, ['Location' => 'https://api.github.com/repositories/42/tags'])]);

        expect(tagRefusal($this->tmp)->getMessage())->toContain('(HTTP 403)');
        Http::assertSentCount(1);
    });

    it('gives up after five redirects', function (): void {
        Http::fake(['api.github.com/*' => Http::response('', 302, ['Location' => 'https://api.github.com/loop'])]);

        expect(tagRefusal($this->tmp)->getMessage())->toContain('(HTTP 302)');
        Http::assertSentCount(6);
    });

    it('says which setting to check when GitHub refuses the request', function (int $status): void {
        Http::fake([API_TAGS => Http::response(['message' => 'Bad credentials'], $status)]);

        expect(tagRefusal($this->tmp)->getMessage())
            ->toContain('(HTTP '.$status.')', 'Nothing was downloaded', '--repo-version', 'sent with the token', 'MODULES_GITHUB_TOKEN', 'modules.versions.github_token')
            ->not->toContain('anonymous', API_TOKEN);
    })->with([401, 403, 429]);

    it('keeps it out of the console and the log', function (Closure $answer): void {
        Log::spy();
        Http::fake([API_TAGS => $answer()]);
        $output = new BufferedOutput;

        (new ModuleScaffolderService)->downloadAndScaffold('Pollora/theme-default', $this->tmp.'/themes', $this->tmp.'/themes/demo', [], null, $output);

        expect($output->fetch())->toContain('Failed to download: Unable to read the list of tags')->not->toContain(API_TOKEN);

        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
    })->with([
        'refused' => [fn () => Http::response('', 403)],
        'unreachable' => [fn () => Http::failedConnection('Could not resolve host')],
    ]);

    it('lets a connection failure through without the request that carried it', function (): void {
        Http::fake([API_REPOSITORY => Http::failedConnection('Could not resolve host')]);

        try {
            tokenDownloader($this->tmp)->getRepositoryInfo();
        } catch (ConnectionException $connectionException) {
            expect($connectionException->getMessage())->toBe('Unable to reach https://api.github.com/repos/Pollora/theme-default.')
                ->and($connectionException->getPrevious())->toBeNull();

            return;
        }

        $this->fail('The connection failure was swallowed.');
    });
});

describe('ModuleDownloader failing in an unforeseen way with a token', function (): void {
    it('lets nothing of the original failure through', function (): void {
        // Stands for any failure the client does not turn into a connection error
        Http::fake(fn (Request $request): never => throw new LogicException('Sent '.$request->header('Authorization')[0]));

        try {
            tokenDownloader($this->tmp)->getRepositoryInfo();
        } catch (ConnectionException $connectionException) {
            expect($connectionException->getMessage())->not->toContain(API_TOKEN)
                ->and($connectionException->getPrevious())->toBeNull();

            return;
        }

        $this->fail('The failure was swallowed.');
    });
});

describe('ModuleDownloader refused without a token', function (): void {
    beforeEach(function (): void {
        config(['modules.versions.github_token' => null]);
    });

    it('says how to configure one when the rate limit may be the cause', function (int $status): void {
        Http::fake([API_TAGS => Http::response('', $status)]);

        expect(tagRefusal($this->tmp)->getMessage())
            ->toContain('(HTTP '.$status.')', 'Nothing was downloaded', '--repo-version', '60 anonymous requests an hour', 'MODULES_GITHUB_TOKEN', 'modules.versions.github_token');
    })->with([403, 429]);

    it('does not mention it when the status has nothing to do with it', function (int $status): void {
        Http::fake([API_TAGS => Http::response('', $status)]);

        expect(tagRefusal($this->tmp)->getMessage())
            ->toContain('(HTTP '.$status.')')
            ->not->toContain('MODULES_GITHUB_TOKEN');
    })->with([401, 500, 503]);
});
