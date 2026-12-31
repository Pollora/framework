<?php

declare(strict_types=1);

use Pollora\WordPress\Domain\Services\ThirdPartyErrorPolicy;

describe('ThirdPartyErrorPolicy', function (): void {
    it('tolerates a warning or a notice raised in a third-party directory', function (int $level): void {
        expect((new ThirdPartyErrorPolicy)->tolerates($level, '/site/content/plugins/shop/shop.php', ['/site/content/plugins']))->toBeTrue();
    })->with([E_WARNING, E_NOTICE, E_USER_WARNING, E_USER_NOTICE]);

    it('does not tolerate an error PHP or the code means as fatal', function (int $level): void {
        expect((new ThirdPartyErrorPolicy)->tolerates($level, '/site/content/plugins/shop/shop.php', ['/site/content/plugins']))->toBeFalse();
    })->with([E_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR]);

    it('keeps the rest of the project strict', function (string $file): void {
        expect((new ThirdPartyErrorPolicy)->tolerates(E_WARNING, $file, ['/site/cms/', '/site/content/plugins', '']))->toBeFalse();
    })->with([
        'application' => '/site/app/Models/Post.php',
        'theme' => '/site/themes/shop/functions.php',
        'vendor' => '/site/vendor/acme/lib/Client.php',
        'directory sharing a prefix' => '/site/content/plugins-mine/a.php',
        'no file' => '',
    ]);

    it('tolerates nothing under an empty or root directory', function (): void {
        expect((new ThirdPartyErrorPolicy)->tolerates(E_WARNING, '/site/app/a.php', ['', '/']))->toBeFalse();
    });

    it('does not read an empty directory or file as the current directory', function (): void {
        $policy = new ThirdPartyErrorPolicy;
        $here = (string) getcwd();

        expect($policy->tolerates(E_WARNING, $here.'/composer.json', ['']))->toBeFalse()
            ->and($policy->tolerates(E_WARNING, '', [dirname($here)]))->toBeFalse();
    });

    it('reads code run by eval() under the directory of the file that ran it', function (): void {
        $file = "/site/content/plugins/shop/shop.php(3) : eval()'d code";

        expect((new ThirdPartyErrorPolicy)->tolerates(E_WARNING, $file, ['/site/content/plugins']))->toBeTrue();
    });

    it('reads Windows separators', function (): void {
        expect((new ThirdPartyErrorPolicy)->tolerates(E_WARNING, 'C:\\site\\cms\\wp-load.php', ['C:\\site\\cms\\']))->toBeTrue();
    });

    it('compares real paths, so a linked directory matches the file PHP reports', function (): void {
        $root = sys_get_temp_dir().'/pollora-policy-'.uniqid();
        mkdir($root.'/real', recursive: true);
        touch($root.'/real/a.php');
        symlink($root.'/real', $root.'/link');

        try {
            expect((new ThirdPartyErrorPolicy)->tolerates(E_WARNING, (string) realpath($root.'/real/a.php'), [$root.'/link']))->toBeTrue();
        } finally {
            unlink($root.'/link');
            unlink($root.'/real/a.php');
            rmdir($root.'/real');
            rmdir($root);
        }
    });
});
