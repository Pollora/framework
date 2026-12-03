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

const CHECKSUM_URL = 'github.com/Pollora/theme-default/releases/download/v1.2.0/module.sha256';
const ARCHIVE_URL = 'github.com/Pollora/theme-default/archive/refs/tags/v1.2.0.zip';
const STORAGE_URL = 'release-assets.githubusercontent.com/module.sha256';

function checksumDownloader(string $tmp): ModuleDownloader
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
    };
}

function checksumArchive(string $path): string
{
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('theme-default-1.2.0/style.css', '/* theme */');
    $zip->close();

    return (string) file_get_contents($path);
}

/**
 * Fake the archive of v1.2.0 and whatever GitHub answers for its checksum.
 *
 * @param  array<string, mixed>  $fakes
 */
function fakeRelease(string $archive, array $fakes): void
{
    Http::preventStrayRequests();
    Http::fake([ARCHIVE_URL => Http::response($archive), ...$fakes]);
}

/**
 * The download of v1.2.0 is refused with this message, and leaves neither a file nor a folder.
 */
function expectRefusal(string $tmp, string $message): void
{
    expect(fn (): string => checksumDownloader($tmp)->setVersion('v1.2.0')->downloadAndExtract($tmp.'/themes'))
        ->toThrow(ModuleException::class, $message);

    expect(glob($tmp.'/scratch/*'))->toBe([])
        ->and(file_exists($tmp.'/themes'))->toBeFalse();
}

beforeEach(function (): void {
    $this->tmp = sys_get_temp_dir().'/pollora-checksum-'.uniqid();
    File::ensureDirectoryExists($this->tmp);
    $this->archive = checksumArchive($this->tmp.'/source.zip');
    $this->digest = hash('sha256', $this->archive);
});

afterEach(function (): void {
    File::deleteDirectory($this->tmp);
});

describe('ModuleDownloader with a published checksum', function (): void {
    it('extracts an archive that matches, in every usual form of the file', function (Closure $content): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response($content($this->digest))]);
        $downloader = checksumDownloader($this->tmp)->setVersion('v1.2.0');

        $path = $downloader->downloadAndExtract($this->tmp.'/themes');

        expect(file_exists($path.'/style.css'))->toBeTrue()
            ->and($downloader->integrityWarning())->toBeNull();
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://'.CHECKSUM_URL);
    })->with([
        'sha256sum output' => [fn (string $digest): string => $digest."  v1.2.0.zip\n"],
        'binary mode' => [fn (string $digest): string => $digest." *theme-default-1.2.0.zip\n"],
        'read from a pipe' => [fn (string $digest): string => $digest."  -\n"],
        'digest alone' => [fn (string $digest): string => $digest],
        'upper case' => [fn (string $digest): string => strtoupper($digest)."\n"],
        'Windows line endings and blank lines' => [fn (string $digest): string => "\r\n".$digest."  a b.zip\r\n\r\n"],
        'a file name outside ASCII' => [fn (string $digest): string => $digest."  th\u{00C5}me.zip\n"],
        'exactly the largest size' => [fn (string $digest): string => str_pad($digest.'  v1.2.0.zip', 4096, "\n")],
    ]);

    it('extracts nothing when the archive does not match', function (): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response(str_repeat('0', 64)."  v1.2.0.zip\n")]);

        expectRefusal($this->tmp, 'Checksum mismatch for https://'.ARCHIVE_URL.': the release publishes SHA-256 '.str_repeat('0', 64).', the downloaded archive has '.$this->digest.'.');
    });

    it('refuses a file that is not one line of sha256sum output', function (Closure $content): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response($content($this->digest))]);

        expectRefusal($this->tmp, 'is not one line of sha256sum output');
    })->with([
        'empty' => [fn (string $digest): string => ''],
        'blank' => [fn (string $digest): string => " \n\n"],
        'a web page' => [fn (string $digest): string => '<!DOCTYPE html><html></html>'],
        'too short' => [fn (string $digest): string => substr($digest, 1)."  v1.2.0.zip\n"],
        'too long' => [fn (string $digest): string => $digest."0  v1.2.0.zip\n"],
        'not hexadecimal' => [fn (string $digest): string => str_repeat('g', 64)],
        'text before the digest' => [fn (string $digest): string => 'sha256:'.$digest],
        'BSD tag format' => [fn (string $digest): string => 'SHA256 (v1.2.0.zip) = '.$digest],
        'two entries, the first one right' => [fn (string $digest): string => $digest."  v1.2.0.zip\n".str_repeat('0', 64)."  other.zip\n"],
        'over the largest size' => [fn (string $digest): string => str_pad($digest.'  v1.2.0.zip', 4097, "\n")],
    ]);

    it('refuses when GitHub cannot say whether a checksum is published', function (int $status): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response('', $status)]);

        expectRefusal($this->tmp, '(HTTP '.$status.'), so it cannot be ruled out that one is published');
    })->with([204, 401, 403, 410, 429, 500, 502, 503]);

    it('refuses when the request for the checksum fails, without repeating what the client said', function (): void {
        fakeRelease($this->archive, [CHECKSUM_URL => fn (): never => throw new ConnectionException('timeout on https://storage/?sig=signed')]);

        expect(fn (): string => checksumDownloader($this->tmp)->setVersion('v1.2.0')->downloadAndExtract($this->tmp.'/themes'))
            ->toThrow(function (ModuleException $exception): void {
                expect($exception->getMessage())->toContain('(the request failed)')->not->toContain('signed')
                    ->and($exception->getPrevious())->toBeNull();
            });

        expect(glob($this->tmp.'/scratch/*'))->toBe([])
            ->and(file_exists($this->tmp.'/themes'))->toBeFalse();
    });

    it('cuts a transfer that is far larger than a checksum', function (int $total, int $downloaded): void {
        fakeRelease($this->archive, [CHECKSUM_URL => function (Request $request, array $options) use ($total, $downloaded) {
            $options['progress']($total, $downloaded);

            return Http::response($this->digest);
        }]);

        expectRefusal($this->tmp, 'is not one line of sha256sum output');
    })->with([
        'announced' => [1024 * 1024 + 1, 0],
        'received' => [0, 1024 * 1024 + 1],
    ]);

    it('lets a transfer of one MiB through, so that a long error page stays an absence', function (): void {
        fakeRelease($this->archive, [CHECKSUM_URL => function (Request $request, array $options) {
            $options['progress'](1024 * 1024, 1024 * 1024);

            return Http::response('Not Found', 404);
        }]);
        $downloader = checksumDownloader($this->tmp)->setVersion('v1.2.0');

        $downloader->downloadAndExtract($this->tmp.'/themes');

        expect($downloader->integrityWarning())->toContain('No module.sha256 asset');
    });
});

describe('ModuleDownloader and the redirects of a release asset', function (): void {
    it('follows the redirect to the asset storage and sends no credential', function (int $status): void {
        fakeRelease($this->archive, [
            CHECKSUM_URL => Http::response('', $status, ['Location' => 'https://'.STORAGE_URL.'?sig=x']),
            STORAGE_URL.'*' => Http::response($this->digest.'  v1.2.0.zip'),
        ]);

        $path = checksumDownloader($this->tmp)->setVersion('v1.2.0')->downloadAndExtract($this->tmp.'/themes');

        expect(file_exists($path.'/style.css'))->toBeTrue();
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), STORAGE_URL));
        Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization') || $request->hasHeader('Cookie'));
    })->with([301, 302, 303, 307, 308]);

    it('does not take a 404 of the asset storage for an absence', function (): void {
        fakeRelease($this->archive, [
            CHECKSUM_URL => Http::response('', 302, ['Location' => 'https://'.STORAGE_URL]),
            STORAGE_URL => Http::response('Not Found', 404),
        ]);

        expectRefusal($this->tmp, '(HTTP 404)');
    });

    it('does not take a 404 for an absence once the redirects have left github.com', function (): void {
        fakeRelease($this->archive, [
            CHECKSUM_URL => Http::response('', 302, ['Location' => 'https://'.STORAGE_URL]),
            STORAGE_URL => Http::response('', 302, ['Location' => 'https://github.com/gone']),
            'github.com/gone' => Http::response('Not Found', 404),
        ]);

        expectRefusal($this->tmp, '(HTTP 404)');
    });

    it('takes the 404 of a renamed repository for an absence', function (string $location): void {
        fakeRelease($this->archive, [
            CHECKSUM_URL => Http::response('', 301, ['Location' => $location]),
            'github.com/Pollora/renamed/releases/download/v1.2.0/module.sha256' => Http::response('Not Found', 404),
        ]);
        $downloader = checksumDownloader($this->tmp)->setVersion('v1.2.0');

        $downloader->downloadAndExtract($this->tmp.'/themes');

        expect($downloader->integrityWarning())->toContain('No module.sha256 asset');
    })->with([
        'absolute' => ['https://github.com/Pollora/renamed/releases/download/v1.2.0/module.sha256'],
        'host in capitals' => ['https://GitHub.com/Pollora/renamed/releases/download/v1.2.0/module.sha256'],
        'path alone' => ['/Pollora/renamed/releases/download/v1.2.0/module.sha256'],
    ]);

    it('refuses a redirect that is not to an HTTPS URL', function (string $location): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response('', 302, ['Location' => $location])]);

        expectRefusal($this->tmp, 'redirect to something other than an HTTPS URL');
        Http::assertSentCount(2);
    })->with([
        'plain HTTP' => ['http://example.com/module.sha256'],
        'no location' => [''],
        'no scheme' => ['//example.com/module.sha256'],
        'relative' => ['module.sha256'],
    ]);

    it('gives up after five redirects', function (): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response('', 302, ['Location' => 'https://'.CHECKSUM_URL])]);

        expectRefusal($this->tmp, 'too many redirects');
        // The archive, then the first request and its five redirects
        Http::assertSentCount(7);
    });

    it('accepts the fifth redirect', function (): void {
        $hop = fn () => Http::response('', 302, ['Location' => 'https://'.CHECKSUM_URL]);
        fakeRelease($this->archive, [CHECKSUM_URL => Http::sequence()
            ->pushResponse($hop())->pushResponse($hop())->pushResponse($hop())->pushResponse($hop())->pushResponse($hop())
            ->push($this->digest)]);

        $path = checksumDownloader($this->tmp)->setVersion('v1.2.0')->downloadAndExtract($this->tmp.'/themes');

        expect(file_exists($path.'/style.css'))->toBeTrue();
    });
});

describe('ModuleDownloader without a checksum to compare with', function (): void {
    it('installs with a warning, written to the log, when the release publishes none', function (): void {
        Log::spy();
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response('Not Found', 404)]);
        $downloader = checksumDownloader($this->tmp)->setVersion('v1.2.0');

        $path = $downloader->downloadAndExtract($this->tmp.'/themes');

        $warning = 'No module.sha256 asset is published with the release of Pollora/theme-default v1.2.0: the integrity of the archive was not verified.';
        expect(file_exists($path.'/style.css'))->toBeTrue()
            ->and($downloader->integrityWarning())->toBe($warning);
        Log::shouldHaveReceived('warning')->once()->with($warning);
    });

    it('verifies the tag it picked itself', function (): void {
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/Pollora/theme-default/tags*' => Http::response([['name' => 'v1.2.0']]),
            ARCHIVE_URL => Http::response($this->archive),
            CHECKSUM_URL => Http::response(str_repeat('0', 64)),
        ]);

        expect(fn (): string => checksumDownloader($this->tmp)->downloadAndExtract($this->tmp.'/themes'))
            ->toThrow(ModuleException::class, 'Checksum mismatch');
    });

    it('asks for no checksum for a branch, and says why it was downloaded', function (int $status, mixed $body): void {
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/Pollora/theme-default/tags*' => Http::response($body, $status),
            'api.github.com/repos/Pollora/theme-default' => Http::response(['default_branch' => 'main']),
            'github.com/Pollora/theme-default/archive/refs/heads/main.zip' => Http::response($this->archive),
        ]);
        $downloader = checksumDownloader($this->tmp);

        $downloader->downloadAndExtract($this->tmp.'/themes');

        expect($downloader->integrityWarning())->toBe('The archive of Pollora/theme-default is not the one of a tag (no usable tag), so no release publishes a checksum for it: its integrity was not verified.');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/releases/'));
    })->with([
        'no tag' => [200, []],
        'no tag with a usable name' => [200, [['name' => '1.0/../x'], ['name' => 'release/1.0']]],
        'not found' => [404, ['message' => 'Not Found']],
    ]);

    it('forgets the previous download', function (): void {
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/Pollora/theme-default/tags*' => Http::sequence()->push([])->push([['name' => 'v1.2.0']])->push([]),
            'api.github.com/repos/Pollora/theme-default' => Http::response(['default_branch' => 'main']),
            // A response per call: a body is read once
            'github.com/Pollora/theme-default/archive/refs/heads/main.zip' => fn () => Http::response($this->archive),
            ARCHIVE_URL => Http::response($this->archive),
            CHECKSUM_URL => Http::response($this->digest),
        ]);
        $downloader = checksumDownloader($this->tmp);

        $downloader->downloadAndExtract($this->tmp.'/first');

        expect($downloader->integrityWarning())->toContain('(no usable tag)');

        $downloader->downloadAndExtract($this->tmp.'/second');
        expect($downloader->integrityWarning())->toBeNull();

        $downloader->downloadAndExtract($this->tmp.'/third');
        expect($downloader->integrityWarning())->toContain('(no usable tag)');
    });
});

describe('ModuleDownloader when the tag list cannot be read', function (): void {
    /**
     * Fake a tag list that cannot be used, next to a default branch that could be downloaded.
     */
    function fakeTagList(string $archive, mixed $tags): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/Pollora/theme-default/tags*' => $tags,
            'api.github.com/repos/Pollora/theme-default' => Http::response(['default_branch' => 'main']),
            'github.com/Pollora/theme-default/archive/refs/heads/main.zip' => Http::response($archive),
        ]);
    }

    function expectNoBranch(string $tmp, string $reason): void
    {
        expect(fn (): string => checksumDownloader($tmp)->downloadAndExtract($tmp.'/themes'))
            ->toThrow(ModuleException::class, 'Unable to read the list of tags of Pollora/theme-default ('.$reason.')');

        expect(glob($tmp.'/scratch/*'))->toBe([])
            ->and(file_exists($tmp.'/themes'))->toBeFalse();
        // The tag list, and nothing after it
        Http::assertSentCount(1);
    }

    it('downloads nothing when GitHub refuses or fails', function (int $status): void {
        fakeTagList($this->archive, Http::response([], $status));

        expectNoBranch($this->tmp, 'HTTP '.$status);
    })->with([204, 401, 403, 410, 422, 429, 500, 502, 503]);

    it('downloads nothing when the answer is not a list of tags', function (string $body): void {
        fakeTagList($this->archive, Http::response($body));

        expectNoBranch($this->tmp, 'the answer is not a list of tags');
    })->with([
        'empty' => [''],
        'a web page' => ['<!DOCTYPE html><html></html>'],
        'cut short' => ['[{"name":"v1.2.0"'],
        'null' => ['null'],
        'a string' => ['"v1.2.0"'],
        'an empty object' => ['{}'],
        'an error object' => ['{"message":"API rate limit exceeded"}'],
        'names without objects' => ['["v1.2.0"]'],
        'an entry without a name' => ['[{"ref":"v1.2.0"}]'],
        'a name that is a number' => ['[{"name":42}]'],
        'a name that is null' => ['[{"name":null}]'],
        'one bad entry among good ones' => ['[{"name":"v1.2.0"},null]'],
    ]);

    it('downloads nothing when the request fails', function (): void {
        // A failed request is not recorded as sent, so the count is not asserted here
        fakeTagList($this->archive, fn (): never => throw new ConnectionException('timeout'));

        expect(fn (): string => checksumDownloader($this->tmp)->downloadAndExtract($this->tmp.'/themes'))
            ->toThrow(ModuleException::class, 'Unable to read the list of tags of Pollora/theme-default (the request failed)');

        expect(glob($this->tmp.'/scratch/*'))->toBe([])
            ->and(file_exists($this->tmp.'/themes'))->toBeFalse();
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/archive/'));
    });

    it('still installs an explicit version, without asking for the list', function (): void {
        fakeRelease($this->archive, [
            'api.github.com/*' => Http::response([], 403),
            CHECKSUM_URL => Http::response($this->digest),
        ]);
        $downloader = checksumDownloader($this->tmp)->setVersion('v1.2.0');

        $path = $downloader->downloadAndExtract($this->tmp.'/themes');

        expect(file_exists($path.'/style.css'))->toBeTrue()
            ->and($downloader->integrityWarning())->toBeNull();
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.github.com'));
    });

    it('writes nothing through the scaffolder, and says what to do', function (): void {
        fakeTagList($this->archive, Http::response([], 429));
        $output = new BufferedOutput;

        $ok = (new ModuleScaffolderService)->downloadAndScaffold('Pollora/theme-default', $this->tmp.'/themes', $this->tmp.'/themes/demo', [], null, $output);

        expect($ok)->toBeFalse()
            ->and($output->fetch())->toContain('Failed to download: Unable to read the list of tags', 'Retry later')
            ->and(file_exists($this->tmp.'/themes'))->toBeFalse();
    });
});

describe('ModuleScaffolderService and the checksum', function (): void {
    function scaffoldRelease(string $tmp, BufferedOutput $output): bool
    {
        return (new ModuleScaffolderService)->downloadAndScaffold('Pollora/theme-default', $tmp.'/themes', $tmp.'/themes/demo', [], 'v1.2.0', $output);
    }

    it('says that the checksum was verified', function (): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response($this->digest)]);
        $output = new BufferedOutput;

        expect(scaffoldRelease($this->tmp, $output))->toBeTrue()
            ->and($output->fetch())->toContain('SHA-256 checksum verified.')->not->toContain('Warning');
    });

    it('shows the warning when there is no checksum', function (): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response('Not Found', 404)]);
        $output = new BufferedOutput;

        expect(scaffoldRelease($this->tmp, $output))->toBeTrue()
            ->and($output->fetch())->toContain('Warning: No module.sha256 asset')->not->toContain('checksum verified');
    });

    it('writes nothing of an archive that does not match', function (): void {
        fakeRelease($this->archive, [CHECKSUM_URL => Http::response(str_repeat('0', 64))]);
        $output = new BufferedOutput;

        expect(scaffoldRelease($this->tmp, $output))->toBeFalse()
            ->and($output->fetch())->toContain('Failed to download: Checksum mismatch')
            ->and(file_exists($this->tmp.'/themes'))->toBeFalse();
    });
});
