<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Pollora\Route\UI\Http\Responses\SetupRequiredResponse;
use Pollora\WordPress\SqliteIntegration;

/**
 * The page and the 503 the WordPress fallback route answers before the
 * database is configured, read as a visitor and a developer get them.
 */
afterEach(function (): void {
    SqliteIntegration::useDirectories();
});

/**
 * A MySQL connection with the given options left out.
 *
 * @return array<string, string>
 */
function setupMysqlConnection(string ...$without): array
{
    return array_diff_key(
        ['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'pollora', 'username' => 'pollora', 'password' => ''],
        array_flip($without),
    );
}

describe('SetupRequiredResponse without debug', function (): void {
    beforeEach(function (): void {
        config()->set('app.debug', false);
    });

    it("renders the application's errors/503 view first", function (): void {
        $views = sys_get_temp_dir().'/pollora-503-'.uniqid();
        mkdir($views.'/errors', 0777, true);
        file_put_contents($views.'/errors/503.blade.php', 'The application is down for setup');
        View::prependLocation($views);

        $response = SetupRequiredResponse::make();
        unlink($views.'/errors/503.blade.php');
        rmdir($views.'/errors');
        rmdir($views);

        expect($response->getStatusCode())->toBe(503)
            ->and($response->getContent())->toBe('The application is down for setup');
    });

    it("falls back to Laravel's own 503 page", function (): void {
        // No application view: neither in the view paths nor in the errors namespace built from them
        config()->set('view.paths', []);
        View::getFinder()->setPaths([]);

        $response = SetupRequiredResponse::make();

        expect($response->getStatusCode())->toBe(503)
            ->and($response->getContent())
            ->toContain('<!DOCTYPE html>')
            ->toContain('Service Unavailable')
            ->not->toContain('Pollora is not set up yet');
    });

    it('answers a plain-text 503 when no 503 view exists at all', function (): void {
        View::shouldReceive('replaceNamespace')->andReturnNull();
        View::shouldReceive('exists')->with('errors.503')->once()->andReturn(false);
        View::shouldReceive('exists')->with('errors::503')->once()->andReturn(false);

        $response = SetupRequiredResponse::make();

        expect($response->getStatusCode())->toBe(503)
            ->and($response->getContent())->toBe('Service Unavailable');
    });
});

describe('SetupRequiredResponse with debug', function (): void {
    beforeEach(function (): void {
        config()->set('app.debug', true);
    });

    it('lists each missing setting, then the commands with what they do', function (): void {
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql', setupMysqlConnection('host', 'username'));

        $response = SetupRequiredResponse::make();

        expect($response->getStatusCode())->toBe(503)
            ->and($response->getContent())
            ->toContain('<title>Pollora is not set up yet</title>')
            ->toContain(
                '<p>Pollora reads Laravel’s database connection. Set these in <code>.env</code>:</p>'
                .'<ul><li><code>DB_HOST</code></li><li><code>DB_USERNAME</code></li></ul>'
                ."\n<p>Then run:</p>"
            )
            ->toContain(
                '<ul><li><code>php artisan pollora:env:setup</code> — asks for the database settings and writes them to .env</li>'
                .'<li><code>php artisan pollora:install</code> — installs WordPress and the theme</li>'
                .'<li><code>php artisan pollora:doctor</code> — checks the project and prints the fix for each problem</li></ul>'
            );
    });

    it('says the settings look complete when nothing is missing on MySQL', function (): void {
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql', setupMysqlConnection());

        expect(SetupRequiredResponse::make()->getContent())
            ->toContain('<p>The database settings look complete, yet WordPress did not load: <code>php artisan pollora:doctor</code> says why.</p>')
            ->not->toContain('Set these in');
    });

    it('adds the SQLite plugin note after the list when the file exists without the plugin', function (): void {
        $file = tempnam(sys_get_temp_dir(), 'pollora-sqlite');
        SqliteIntegration::useDirectories(sys_get_temp_dir().'/pollora-no-plugins-'.uniqid());
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => $file]);
        config()->set('database.connections.mysql', setupMysqlConnection());

        $content = SetupRequiredResponse::make()->getContent();
        unlink($file);

        expect($content)->toContain(
            '<ul><li><code>DB_CONNECTION=mysql</code></li></ul>'
            .'<p>A SQLite database file exists. To use it, WordPress needs the SQLite Database Integration plugin: '
            .'<code>composer require '.SqliteIntegration::PACKAGE.'</code>.</p>'
        );
    });

    it('treats an in-memory SQLite database as no file', function (): void {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:']);
        config()->set('database.connections.mysql', setupMysqlConnection());

        expect(SetupRequiredResponse::missingSettings())->toBe(['DB_CONNECTION=mysql'])
            ->and(SetupRequiredResponse::make()->getContent())
            ->toContain('<p>For a throwaway development database instead, run <code>php artisan pollora:install --db=sqlite</code>.</p>');
    });

    it('does not take a SQLite file for a setup while the plugin is missing', function (): void {
        $file = tempnam(sys_get_temp_dir(), 'pollora-sqlite');
        SqliteIntegration::useDirectories(sys_get_temp_dir().'/pollora-no-plugins-'.uniqid());
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => $file]);
        config()->set('database.connections.mysql', setupMysqlConnection('database'));

        $missing = SetupRequiredResponse::missingSettings();
        unlink($file);

        expect($missing)->toBe(['DB_CONNECTION=mysql', 'DB_DATABASE']);
    });

    it('does not take the SQLite plugin for a setup while the database file is missing', function (): void {
        $project = sys_get_temp_dir().'/pollora-plugin-only-'.uniqid();
        mkdir($project.'/plugins/sqlite-database-integration/wp-includes/sqlite', 0777, true);
        touch($project.'/plugins/sqlite-database-integration/wp-includes/sqlite/db.php');
        SqliteIntegration::useDirectories($project.'/plugins');
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => $project.'/site.sqlite']);
        config()->set('database.connections.mysql', setupMysqlConnection());

        $missing = SetupRequiredResponse::missingSettings();
        exec('rm -rf '.escapeshellarg($project));

        expect($missing)->toBe(['DB_CONNECTION=mysql']);
    });

    it('reads a default connection configured as null as an empty one', function (): void {
        config()->set('database.default', 'broken');
        config()->set('database.connections.broken');
        config()->set('database.connections.mysql', setupMysqlConnection('password'));

        expect(SetupRequiredResponse::missingSettings())->toBe(['DB_CONNECTION=mysql', 'DB_PASSWORD'])
            ->and(SetupRequiredResponse::make()->getContent())
            ->toContain('<li><code>DB_PASSWORD</code></li>')
            ->not->toContain('SQLite');
    });
});
