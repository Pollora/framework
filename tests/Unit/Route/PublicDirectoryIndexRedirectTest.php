<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Pollora\Route\UI\Http\Responses\PublicDirectoryIndexRedirect;

beforeEach(function (): void {
    $this->public = sys_get_temp_dir().'/pollora-public-'.bin2hex(random_bytes(6));
    mkdir($this->public.'/cms/wp-admin', 0777, true);
    mkdir($this->public.'/cms/empty', 0777, true);
    mkdir($this->public.'/cms/wp-content/plugins', 0777, true);
    mkdir($this->public.'/content/plugins', 0777, true);
    touch($this->public.'/cms/wp-content/plugins/index.php');
    touch($this->public.'/content/plugins/index.php');
    touch($this->public.'/index.php');
    touch($this->public.'/cms/wp-admin/index.php');
    touch($this->public.'/cms/wp-login.php');
});

afterEach(function (): void {
    exec('rm -rf '.escapeshellarg($this->public));
});

describe('PublicDirectoryIndexRedirect', function (): void {
    it('sends a directory URL to the index.php inside it', function (): void {
        $response = PublicDirectoryIndexRedirect::for(Request::create('/cms/wp-admin/'), $this->public);

        expect($response?->getTargetUrl())->toBe('/cms/wp-admin/index.php');
    });

    it('keeps the query string', function (): void {
        $response = PublicDirectoryIndexRedirect::for(Request::create('/cms/wp-admin/?page=x'), $this->public);

        expect($response?->getTargetUrl())->toBe('/cms/wp-admin/index.php?page=x');
    });

    it('leaves alone what is not a directory with an index.php', function (string $uri): void {
        expect(PublicDirectoryIndexRedirect::for(Request::create($uri), $this->public))->toBeNull();
    })->with([
        'directory without index' => '/cms/empty/',
        'no trailing slash' => '/cms/wp-admin',
        'a file' => '/cms/wp-login.php',
        'the root' => '/',
        'a WordPress page' => '/sample-page/',
        'outside public' => '/../',
        'WordPress content folder' => '/cms/wp-content/plugins/',
        'content folder' => '/content/plugins/',
    ]);

    it('only redirects reads', function (): void {
        expect(PublicDirectoryIndexRedirect::for(Request::create('/cms/wp-admin/', 'POST'), $this->public))->toBeNull();
    });

    it('keeps the base path of an application served from a subdirectory', function (): void {
        $request = Request::create('http://example.test/site/cms/wp-admin/', 'GET', server: [
            'SCRIPT_FILENAME' => $this->public.'/index.php',
            'SCRIPT_NAME' => '/site/index.php',
            'PHP_SELF' => '/site/index.php',
        ]);

        expect(PublicDirectoryIndexRedirect::for($request, $this->public)?->getTargetUrl())->toBe('/site/cms/wp-admin/index.php');
    });

    it('does not follow a link out of the public directory', function (string $target): void {
        $outside = $this->public.$target;
        mkdir($outside, 0777, true);
        touch($outside.'/index.php');
        symlink($outside, $this->public.'/linked');

        try {
            expect(PublicDirectoryIndexRedirect::for(Request::create('/linked/'), $this->public))->toBeNull();
        } finally {
            exec('rm -rf '.escapeshellarg($outside));
        }
    })->with([
        'a sibling sharing its name as a prefix' => ['-sibling'],
        'another place' => ['-elsewhere/deep'],
    ]);
});
