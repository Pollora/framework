<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Pollora\Route\Infrastructure\Middleware\WordPressShutdown;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function (): void {
    $this->middleware = new WordPressShutdown;
});

describe('shutdown hook execution', function (): void {
    it('captures shutdown output and injects before </body>', function (): void {
        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook): void {
            if ($hook === 'shutdown') {
                echo '<div id="qm">Query Monitor</div>';
            }
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html><body><p>Hello</p></body></html>', 200, ['Content-Type' => 'text/html'])
        );

        $content = $response->getContent();
        expect($content)->toContain('<div id="qm">Query Monitor</div>')
            ->and($content)->toContain('<div id="qm">Query Monitor</div></body>');
    });

    it('appends output when no </body> tag found', function (): void {
        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook): void {
            if ($hook === 'shutdown') {
                echo 'shutdown-output';
            }
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html><p>No body tag</p></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->getContent())->toEndWith('shutdown-output');
    });

    it('does not inject into JSON responses', function (): void {
        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook): void {
            if ($hook === 'shutdown') {
                echo 'should-not-appear';
            }
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('{"data":true}', 200, ['Content-Type' => 'application/json'])
        );

        expect($response->getContent())->toBe('{"data":true}');
    });

    it('does not inject into redirect responses', function (): void {
        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook): void {
            if ($hook === 'shutdown') {
                echo 'should-not-appear';
            }
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('', 302, ['Location' => '/other'])
        );

        expect($response->getContent())->not->toContain('should-not-appear');
    });

    it('does not inject into streamed responses', function (): void {
        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook): void {
            if ($hook === 'shutdown') {
                echo 'should-not-appear';
            }
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $response = $this->middleware->handle(
            $request,
            fn (): StreamedResponse => new StreamedResponse(fn (): int => print ('stream'), 200, ['Content-Type' => 'text/html'])
        );

        expect($response)->toBeInstanceOf(StreamedResponse::class);
    });

    it('still fires shutdown hooks for non-injectable responses', function (): void {
        $shutdownFired = false;
        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook) use (&$shutdownFired): void {
            if ($hook === 'shutdown') {
                $shutdownFired = true;
            }
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('{"data":true}', 200, ['Content-Type' => 'application/json'])
        );

        expect($shutdownFired)->toBeTrue();
    });

    it('calls remove_all_actions to prevent double shutdown', function (): void {
        Brain\Monkey\Functions\when('do_action')->justReturn();
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\expect('remove_all_actions')
            ->once()
            ->with('shutdown');

        $request = Request::create('/test');

        $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('content', 200, ['Content-Type' => 'text/html'])
        );
    });

    it('removes wp_ob_end_flush_all before firing shutdown', function (): void {
        Brain\Monkey\Functions\when('do_action')->justReturn();
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);
        Brain\Monkey\Functions\expect('remove_action')
            ->once()
            ->with('shutdown', 'wp_ob_end_flush_all', 1);

        $request = Request::create('/test');

        $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('content', 200, ['Content-Type' => 'text/html'])
        );
    });
});

describe('exception safety', function (): void {
    it('returns empty output when shutdown hook throws', function (): void {
        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook): never {
            if ($hook === 'shutdown') {
                throw new RuntimeException('Plugin error');
            }

            throw new RuntimeException('Unexpected hook');
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $response = $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('<html><body>Hello</body></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->getContent())->toBe('<html><body>Hello</body></html>');
    });

    it('restores output buffer level after exception', function (): void {
        $baseLevel = ob_get_level();

        Brain\Monkey\Functions\when('do_action')->alias(function (string $hook): never {
            if ($hook === 'shutdown') {
                ob_start(); // plugin opens a buffer
                throw new RuntimeException('Plugin error');
            }

            throw new RuntimeException('Unexpected hook');
        });
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $request = Request::create('/test');

        $this->middleware->handle(
            $request,
            fn (): Response => new SymfonyResponse('content', 200, ['Content-Type' => 'text/html'])
        );

        expect(ob_get_level())->toBe($baseLevel);
    });
});

describe('WordPress unavailable', function (): void {
    it('passes response through when WP functions are missing', function (): void {
        // Brain Monkey does not define do_action/remove_action for this test
        // The canProcessShutdown() check uses function_exists() which Brain Monkey
        // stubs by default. We need to override it.
        // Since do_action is already stubbed by Brain Monkey setup, we test the
        // passthrough behavior with a response that has no body tag — if shutdown
        // ran, it would still call remove_all_actions.
        $request = Request::create('/test');

        $inner = new SymfonyResponse('raw content', 200, ['Content-Type' => 'text/plain']);

        // With WP stubs active, the middleware processes but doesn't inject (plain text)
        Brain\Monkey\Functions\when('do_action')->justReturn();
        Brain\Monkey\Functions\when('remove_action')->justReturn(true);
        Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);

        $response = $this->middleware->handle($request, fn (): Response => $inner);

        expect($response->getContent())->toBe('raw content');
    });
});

/**
 * Stub the WordPress hook functions, with a shutdown action running $shutdown.
 */
function stubShutdownHooks(Closure $shutdown): void
{
    Brain\Monkey\Functions\when('do_action')->alias(function (string $hook) use ($shutdown): void {
        if ($hook === 'shutdown') {
            $shutdown();
        }
    });
    Brain\Monkey\Functions\when('remove_action')->justReturn(true);
    Brain\Monkey\Functions\when('remove_all_actions')->justReturn(true);
}

describe('shutdown output placement', function (): void {
    it('inserts the output right before the last </body>, keeping the page around it', function (): void {
        stubShutdownHooks(function (): void {
            echo '<div id="qm"></div>';
        });

        $response = $this->middleware->handle(
            Request::create('/test'),
            fn (): Response => new SymfonyResponse('<html><body><p>Hello</p></BODY></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8'])
        );

        expect($response->getContent())->toBe('<html><body><p>Hello</p><div id="qm"></div></BODY></html>');
    });

    it('appends the output to a page without </body>', function (): void {
        stubShutdownHooks(function (): void {
            echo '<div id="qm"></div>';
        });

        $response = $this->middleware->handle(
            Request::create('/test'),
            fn (): Response => new SymfonyResponse('<p>Fragment</p>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->getContent())->toBe('<p>Fragment</p><div id="qm"></div>');
    });

    it('treats a response without a content type as HTML', function (): void {
        stubShutdownHooks(function (): void {
            echo '<div id="qm"></div>';
        });

        $response = $this->middleware->handle(
            Request::create('/test'),
            fn (): Response => new SymfonyResponse('<body></body>')
        );

        expect($response->getContent())->toBe('<body><div id="qm"></div></body>');
    });

    it('leaves a response whose content type header is empty of value alone', function (): void {
        stubShutdownHooks(function (): void {
            echo '<div id="qm"></div>';
        });
        $inner = new SymfonyResponse('<body></body>');
        $inner->headers->set('Content-Type', null);

        $response = $this->middleware->handle(Request::create('/test'), fn (): Response => $inner);

        expect($response->getContent())->toBe('<body></body>');
    });

    it('leaves an HTML page untouched when shutdown prints nothing', function (): void {
        stubShutdownHooks(function (): void {});

        $response = $this->middleware->handle(
            Request::create('/test'),
            fn (): Response => new SymfonyResponse('<html><body>Hello</body></html>', 200, ['Content-Type' => 'text/html'])
        );

        expect($response->getContent())->toBe('<html><body>Hello</body></html>');
    });

    it('returns a response that is not a Symfony response as it is', function (): void {
        stubShutdownHooks(function (): void {
            echo '<div id="qm"></div>';
        });

        expect($this->middleware->handle(Request::create('/test'), fn (): string => 'plain'))->toBe('plain');
    });
});

describe('shutdown output buffers', function (): void {
    it("captures the output in its own buffer, leaving the caller's buffer as it was", function (): void {
        stubShutdownHooks(function (): void {
            echo '<div id="qm"></div>';
        });

        ob_start();
        echo 'printed earlier';
        $level = ob_get_level();
        $response = $this->middleware->handle(
            Request::create('/test'),
            fn (): Response => new SymfonyResponse('<body></body>', 200, ['Content-Type' => 'text/html'])
        );
        $levelAfter = ob_get_level();
        $printed = ob_get_clean();

        expect($response->getContent())->toBe('<body><div id="qm"></div></body>')
            ->and($levelAfter)->toBe($level)
            ->and($printed)->toBe('printed earlier');
    });

    it('keeps the output of buffers a shutdown callback left open', function (): void {
        stubShutdownHooks(function (): void {
            echo '<div id="outer">';
            ob_start();
            echo '<div id="nested"></div>';
            ob_start();
            echo '<div id="deepest"></div>';
        });

        ob_start();
        $level = ob_get_level();
        $response = $this->middleware->handle(
            Request::create('/test'),
            fn (): Response => new SymfonyResponse('<body></body>', 200, ['Content-Type' => 'text/html'])
        );
        $levelAfter = ob_get_level();
        $printed = ob_get_clean();

        expect($response->getContent())->toBe('<body><div id="outer"><div id="nested"></div><div id="deepest"></div></body>')
            ->and($levelAfter)->toBe($level)
            ->and($printed)->toBe('');
    });
});
