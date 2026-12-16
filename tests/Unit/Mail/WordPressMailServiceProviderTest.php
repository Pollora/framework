<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Pollora\Hook\Domain\Contract\Filter;
use Pollora\Mail\Mailer;
use Pollora\Mail\WordPressMailServiceProvider;

afterEach(function (): void {
    Mockery::close();
});

/**
 * The callback the provider hooks into pre_wp_mail, with $mailer as the bound mailer.
 */
function preWpMailCallback(Mailer $mailer): Closure
{
    $app = new Container;
    $app->instance('config', new Repository);
    $app->instance('wp.mail', $mailer);

    $callback = null;
    $filter = Mockery::mock(Filter::class);
    $filter->shouldReceive('add')->with('pre_wp_mail', Mockery::type(Closure::class), 10, 2)
        ->andReturnUsing(function (string $hook, Closure $added) use (&$callback, $filter): Filter {
            $callback = $added;

            return $filter;
        });

    (new WordPressMailServiceProvider($app))->boot($filter);

    return $callback;
}

describe('WordPressMailServiceProvider pre_wp_mail', function (): void {
    it('splits attachments given as a text into their paths', function (string $given, array $paths): void {
        $mailer = Mockery::mock(Mailer::class);
        $mailer->shouldReceive('send')->once()->with('jane@example.test', 'Subject', 'Body', '', $paths)->andReturnNull();

        preWpMailCallback($mailer)(null, ['to' => 'jane@example.test', 'subject' => 'Subject', 'message' => 'Body', 'attachments' => $given]);
    })->with([
        'one path' => ['/tmp/a.pdf', ['/tmp/a.pdf']],
        'a path per line' => ["/tmp/a.pdf\r\n/tmp/b.pdf", ['/tmp/a.pdf', '/tmp/b.pdf']],
    ]);
});
