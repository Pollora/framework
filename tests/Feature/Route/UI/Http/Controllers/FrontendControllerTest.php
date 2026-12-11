<?php

declare(strict_types=1);

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use Pollora\Route\Application\Services\AnsweringTemplate;
use Pollora\Route\Domain\Enums\TemplateOutcome;
use Pollora\Route\UI\Http\Controllers\FrontendController;
use Pollora\Route\UI\Http\Responses\SetupRequiredResponse;
use Pollora\View\Domain\Contracts\TemplateFinderInterface;
use Pollora\WordPress\SqliteIntegration;

beforeEach(function (): void {
    $this->templateFinder = Mockery::mock(TemplateFinderInterface::class);
    $this->controller = new FrontendController($this->templateFinder);
});

describe('FrontendController', function (): void {
    it('returns 404 when themes disabled', function (): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(false);

        View::shouldReceive('exists')->andReturn(false);
        View::shouldReceive('replaceNamespace')->andReturnNull();
        View::shouldReceive('addNamespace')->andReturnNull();

        $request = Request::create('/test');
        $response = $this->controller->handle($request);

        expect($response)->toBeInstanceOf(Response::class);
        expect($response->getStatusCode())->toBe(404);
    });

    it('renders blade view when available', function (): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\when('is_page')->justReturn(true);
        Brain\Monkey\Functions\when('is_404')->justReturn(false);
        Brain\Monkey\Functions\when('get_page_template')->justReturn('/theme/page.php');
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')
            ->with('/theme/page.php')
            ->andReturn('templates.page');

        View::shouldReceive('exists')
            ->with('templates.page')
            ->andReturn(true);
        View::shouldReceive('make')
            ->with('templates.page')
            ->andReturn('<html>Blade page content</html>');

        $request = Request::create('/test');
        $response = $this->controller->handle($request);

        expect($response)->toBeInstanceOf(Response::class);
        expect($response->getContent())->toBe('<html>Blade page content</html>');
        expect($response->getStatusCode())->toBe(200);
    });

    it('falls back to php template', function (): void {
        $templatePath = __DIR__.'/test-template.php';
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\when('is_page')->justReturn(true);
        Brain\Monkey\Functions\when('is_404')->justReturn(false);
        Brain\Monkey\Functions\when('get_page_template')->justReturn($templatePath);
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')
            ->with($templatePath)
            ->andReturn(null);

        $request = Request::create('/test');
        $response = $this->controller->handle($request);

        expect($response)->toBeInstanceOf(Response::class);
        expect($response->getContent())->toBe('This is a PHP template');
    });

    it("answers 404 for a block theme's own 404.html, resolved through template-canvas.php", function (): void {
        // A block theme's 404.html is resolved by WordPress core to a temporary
        // wp-includes/template-canvas.php, never a Blade view: get_404_template()
        // found a real template, so this never reaches the index-fallback branch.
        $templatePath = __DIR__.'/test-template.php';
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\when('is_embed')->justReturn(false);
        Brain\Monkey\Functions\when('is_404')->justReturn(true);
        Brain\Monkey\Functions\when('get_404_template')->justReturn($templatePath);
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')
            ->with($templatePath)
            ->andReturn(null);

        $request = Request::create('/nonexistent');
        $response = $this->controller->handle($request);

        expect($response)->toBeInstanceOf(Response::class);
        expect($response->getStatusCode())->toBe(404);
        expect($response->getContent())->toBe('This is a PHP template');
    });

    it('returns 404 response when no template found', function (): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);

        Brain\Monkey\Functions\stubs([
            'is_page' => false,
            'is_singular' => false,
            'is_archive' => false,
            'is_404' => false,
            'is_search' => false,
            'is_front_page' => false,
            'is_home' => false,
            'is_privacy_policy' => false,
            'is_post_type_archive' => false,
            'is_tax' => false,
            'is_attachment' => false,
            'is_single' => false,
            'is_category' => false,
            'is_tag' => false,
            'is_author' => false,
            'is_date' => false,
            'is_embed' => false,
        ]);

        Brain\Monkey\Functions\when('get_index_template')->justReturn('');
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')
            ->with('')
            ->andReturn(null);

        View::shouldReceive('exists')->andReturn(false);
        View::shouldReceive('replaceNamespace')->andReturnNull();
        View::shouldReceive('addNamespace')->andReturnNull();

        $request = Request::create('/test');
        $response = $this->controller->handle($request);

        expect($response)->toBeInstanceOf(Response::class);
        expect($response->getStatusCode())->toBe(404);
    });

    it('rejects non-php template paths for security', function (): void {
        $nonPhpPath = __DIR__.'/../../../../../../composer.json';
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\when('is_page')->justReturn(true);
        Brain\Monkey\Functions\when('is_404')->justReturn(false);
        Brain\Monkey\Functions\when('get_page_template')->justReturn($nonPhpPath);
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')
            ->andReturn(null);

        View::shouldReceive('exists')->andReturn(false);
        View::shouldReceive('replaceNamespace')->andReturnNull();
        View::shouldReceive('addNamespace')->andReturnNull();

        $request = Request::create('/test');
        $response = $this->controller->handle($request);

        // Should return 404 because non-.php file is rejected by isAllowedTemplatePath
        expect($response->getStatusCode())->toBe(404);
    });

    it('renders Laravel error page when 404 with index fallback', function (): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);

        Brain\Monkey\Functions\stubs([
            'is_embed' => false,
            'is_404' => true,
            'is_search' => false,
            'is_front_page' => false,
            'is_home' => false,
            'is_privacy_policy' => false,
            'is_post_type_archive' => false,
            'is_tax' => false,
            'is_attachment' => false,
            'is_single' => false,
            'is_page' => false,
            'is_singular' => false,
            'is_category' => false,
            'is_tag' => false,
            'is_author' => false,
            'is_date' => false,
            'is_archive' => false,
        ]);

        Brain\Monkey\Functions\when('get_404_template')->justReturn('');
        Brain\Monkey\Functions\when('get_index_template')->justReturn('/theme/index.php');
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')
            ->with('/theme/index.php')
            ->andReturn('index');

        View::shouldReceive('exists')
            ->with('errors.404')
            ->andReturn(false);
        View::shouldReceive('replaceNamespace')->andReturnNull();
        View::shouldReceive('addNamespace')->andReturnNull();
        View::shouldReceive('exists')
            ->with('errors::404')
            ->andReturn(false);

        $request = Request::create('/nonexistent');
        $response = $this->controller->handle($request);

        expect($response)->toBeInstanceOf(Response::class);
        expect($response->getStatusCode())->toBe(404);
        expect($response->getContent())->toBe('Not Found');
    });

    it('renders the first 404 view the finder knows, with a 404 status', function (bool $applicationView, string $expected): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\stubs([
            'is_embed' => false, 'is_404' => true, 'is_search' => false, 'is_front_page' => false,
            'is_home' => false, 'is_privacy_policy' => false, 'is_post_type_archive' => false,
            'is_tax' => false, 'is_attachment' => false, 'is_single' => false, 'is_page' => false,
            'is_singular' => false, 'is_category' => false, 'is_tag' => false, 'is_author' => false,
            'is_date' => false, 'is_archive' => false,
        ]);
        Brain\Monkey\Functions\when('get_404_template')->justReturn('');
        Brain\Monkey\Functions\when('get_index_template')->justReturn('/theme/index.php');
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')->with('/theme/index.php')->andReturn('index');

        View::shouldReceive('exists')->with('errors.404')->andReturn($applicationView);
        View::shouldReceive('replaceNamespace')->andReturnNull();
        View::shouldReceive('addNamespace')->andReturnNull();
        View::shouldReceive('exists')->with('errors::404')->andReturn(true);
        View::shouldReceive('make')->with($expected)->once()->andReturn("rendered {$expected}");

        $response = $this->controller->handle(Request::create('/nonexistent'));

        expect($response)->toBeInstanceOf(Response::class)
            ->and($response->getStatusCode())->toBe(404)
            ->and($response->getContent())->toBe("rendered {$expected}");
    })->with([
        'the application view first' => [true, 'errors.404'],
        "then Laravel's own" => [false, 'errors::404'],
    ]);

    it('remembers the condition and the Blade view that answered', function (): void {
        $answering = new AnsweringTemplate;
        $controller = new FrontendController($this->templateFinder, $answering);

        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\stubs([
            'is_embed' => false,
            'is_404' => false,
            'is_search' => false,
            'is_front_page' => false,
            'is_home' => false,
            'is_privacy_policy' => false,
            'is_post_type_archive' => false,
            'is_tax' => false,
            'is_attachment' => false,
            'is_single' => true,
        ]);
        Brain\Monkey\Functions\when('get_single_template')->justReturn('/theme/single.blade.php');
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')->andReturn('single');
        View::shouldReceive('exists')->with('single')->andReturn(true);
        View::shouldReceive('make')->with('single')->andReturn('<html>single</html>');

        $controller->handle(Request::create('/hello-world'));

        $resolution = $answering->resolution();

        expect($resolution)->not->toBeNull()
            ->and($resolution->template)->toBe('/theme/single.blade.php')
            ->and($resolution->condition)->toBe('is_single')
            ->and($resolution->view)->toBe('single')
            ->and($resolution->usedIndexFallback)->toBeFalse()
            ->and($resolution->outcome)->toBe(TemplateOutcome::View);
    });

    it('remembers a 404 that only the index could answer as not found', function (): void {
        $answering = new AnsweringTemplate;
        $controller = new FrontendController($this->templateFinder, $answering);

        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\stubs([
            'is_embed' => false,
            'is_404' => true,
            'is_search' => false,
            'is_front_page' => false,
            'is_home' => false,
            'is_privacy_policy' => false,
            'is_post_type_archive' => false,
            'is_tax' => false,
            'is_attachment' => false,
            'is_single' => false,
            'is_page' => false,
            'is_singular' => false,
            'is_category' => false,
            'is_tag' => false,
            'is_author' => false,
            'is_date' => false,
            'is_archive' => false,
        ]);
        Brain\Monkey\Functions\when('get_404_template')->justReturn('');
        Brain\Monkey\Functions\when('get_index_template')->justReturn('/theme/index.php');
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);

        $this->templateFinder->shouldReceive('getViewNameFromPath')->andReturn('index');
        View::shouldReceive('exists')->andReturn(false);
        View::shouldReceive('replaceNamespace')->andReturnNull();
        View::shouldReceive('addNamespace')->andReturnNull();

        $controller->handle(Request::create('/nothing-here'));

        expect($answering->resolution()?->condition)->toBeNull()
            ->and($answering->resolution()?->usedIndexFallback)->toBeTrue()
            ->and($answering->resolution()?->outcome)->toBe(TemplateOutcome::NotFound);
    });

    it('leaves nothing behind for requests the hierarchy never saw', function (): void {
        expect((new AnsweringTemplate)->resolution())->toBeNull();
    });
});

/**
 * Pollora loads WordPress only once the database is configured, but the
 * fallback route is always there: it used to call WordPress anyway and
 * answer 500 (Pollora/pollora#78).
 */
describe('FrontendController before WordPress is set up', function (): void {
    beforeEach(function (): void {
        $this->controller = new class($this->templateFinder) extends FrontendController
        {
            protected function wordPressIsLoaded(): bool
            {
                return false;
            }
        };

        config()->set('database.default', 'sqlite');
    });

    afterEach(function (): void {
        SqliteIntegration::useDirectories();
    });

    it('answers a plain 503 without debug', function (): void {
        config()->set('app.debug', false);

        $response = $this->controller->handle(Request::create('/'));

        expect($response->getStatusCode())->toBe(503)
            ->and($response->getContent())->not->toContain('DB_CONNECTION');
    });

    it('names the missing settings and the commands to run with debug', function (): void {
        config()->set('app.debug', true);
        config()->set('database.connections.mysql.host');

        $response = $this->controller->handle(Request::create('/'));

        expect($response->getStatusCode())->toBe(503)
            ->and($response->getContent())
            ->toContain('Pollora is not set up yet')
            ->toContain('DB_CONNECTION=mysql')
            ->toContain('DB_HOST')
            ->toContain('php artisan pollora:env:setup')
            ->toContain('php artisan pollora:install')
            ->toContain('php artisan pollora:doctor');
    });

    it('asks only for what a MySQL connection still lacks', function (): void {
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => '',
            'username' => 'pollora',
            'password' => '',
        ]);

        expect(SetupRequiredResponse::missingSettings())->toBe(['DB_DATABASE']);
    });

    it('suggests the SQLite opt-in when Laravel only fell back to a SQLite connection with no file', function (): void {
        config()->set('app.debug', true);
        config()->set('database.connections.sqlite.database', '/nonexistent/site.sqlite');

        $content = $this->controller->handle(Request::create('/'))->getContent();

        expect($content)->toContain('DB_CONNECTION=mysql')
            ->toContain('php artisan pollora:install --db=sqlite');
    });

    it('does not mention SQLite to a MySQL project', function (): void {
        config()->set('app.debug', true);
        config()->set('database.default', 'mysql');
        config()->set('database.connections.mysql.host');

        expect($this->controller->handle(Request::create('/'))->getContent())->not->toContain('sqlite');
    });

    it('says the plugin is what to install when the SQLite file is there but the plugin is not', function (): void {
        $file = tempnam(sys_get_temp_dir(), 'pollora-sqlite');
        SqliteIntegration::useDirectories(sys_get_temp_dir().'/pollora-no-plugins-'.uniqid());
        config()->set('app.debug', true);
        config()->set('database.connections.sqlite.database', $file);

        $content = $this->controller->handle(Request::create('/'))->getContent();
        unlink($file);

        expect($content)->toContain('A SQLite database file exists')
            ->toContain('composer require wp-plugin/sqlite-database-integration')
            ->not->toContain('--db=sqlite');
    });

    it('misses no setting once SQLite has its file and its plugin, and points to the doctor', function (): void {
        $project = sys_get_temp_dir().'/pollora-ready-'.uniqid();
        mkdir($project.'/plugins/sqlite-database-integration/wp-includes/sqlite', 0777, true);
        touch($project.'/plugins/sqlite-database-integration/wp-includes/sqlite/db.php');
        touch($project.'/site.sqlite');
        SqliteIntegration::useDirectories($project.'/plugins');
        config()->set('app.debug', true);
        config()->set('database.connections.sqlite.database', $project.'/site.sqlite');

        $content = $this->controller->handle(Request::create('/'))->getContent();

        expect(SetupRequiredResponse::missingSettings())->toBe([])
            ->and($content)->toContain('The SQLite database file and plugin are in place')
            ->toContain('php artisan pollora:doctor')
            ->not->toContain('DB_CONNECTION=mysql');
    });
});

/**
 * Stub every conditional tag the hierarchy walks: false, except those given.
 */
function stubTemplateConditionals(string ...$true): void
{
    $tags = [
        'is_embed', 'is_404', 'is_search', 'is_front_page', 'is_home', 'is_privacy_policy',
        'is_post_type_archive', 'is_tax', 'is_attachment', 'is_single', 'is_page', 'is_singular',
        'is_category', 'is_tag', 'is_author', 'is_date', 'is_archive',
    ];

    Brain\Monkey\Functions\stubs(array_combine($tags, array_map(fn (string $tag): bool => in_array($tag, $true, true), $tags)));
}

describe('FrontendController template hierarchy', function (): void {
    beforeEach(function (): void {
        $this->answering = new AnsweringTemplate;
        $this->controller = new FrontendController($this->templateFinder, $this->answering);
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);
        $this->templateFinder->shouldReceive('getViewNameFromPath')->andReturn(null);
    });

    it('asks the template getter of the conditional that matches', function (string $tag, string $getter): void {
        stubTemplateConditionals($tag);
        Brain\Monkey\Functions\when($getter)->justReturn(__DIR__.'/test-template.php');

        $this->controller->handle(Request::create('/somewhere'));

        expect($this->answering->resolution()?->condition)->toBe($tag)
            ->and($this->answering->resolution()?->usedIndexFallback)->toBeFalse();
    })->with([
        ['is_embed', 'get_embed_template'],
        ['is_404', 'get_404_template'],
        ['is_search', 'get_search_template'],
        ['is_front_page', 'get_front_page_template'],
        ['is_home', 'get_home_template'],
        ['is_privacy_policy', 'get_privacy_policy_template'],
        ['is_post_type_archive', 'get_post_type_archive_template'],
        ['is_tax', 'get_taxonomy_template'],
        ['is_single', 'get_single_template'],
        ['is_page', 'get_page_template'],
        ['is_singular', 'get_singular_template'],
        ['is_category', 'get_category_template'],
        ['is_tag', 'get_tag_template'],
        ['is_author', 'get_author_template'],
        ['is_date', 'get_date_template'],
        ['is_archive', 'get_archive_template'],
    ]);

    it('answers an attachment without the attachment prepended to its content', function (): void {
        stubTemplateConditionals('is_attachment', 'is_single', 'is_singular');
        Brain\Monkey\Functions\when('get_attachment_template')->justReturn(__DIR__.'/test-template.php');
        $removed = [];
        Brain\Monkey\Functions\when('remove_filter')->alias(function (string $hook, string $callback) use (&$removed): bool {
            $removed[] = [$hook, $callback];

            return true;
        });

        $this->controller->handle(Request::create('/photo'));

        expect($this->answering->resolution()?->condition)->toBe('is_attachment')
            ->and($removed)->toBe([['the_content', 'prepend_attachment']]);
    });

    it('leaves the attachment filter alone for any other template', function (): void {
        stubTemplateConditionals('is_single', 'is_singular');
        Brain\Monkey\Functions\when('get_single_template')->justReturn(__DIR__.'/test-template.php');
        $removed = [];
        Brain\Monkey\Functions\when('remove_filter')->alias(function (string $hook, string $callback) use (&$removed): bool {
            $removed[] = [$hook, $callback];

            return true;
        });

        $this->controller->handle(Request::create('/hello-world'));

        expect($this->answering->resolution()?->condition)->toBe('is_single')
            ->and($removed)->toBe([]);
    });

    it('remembers a PHP template it included as a file outcome', function (): void {
        stubTemplateConditionals('is_page', 'is_singular');
        Brain\Monkey\Functions\when('get_page_template')->justReturn(__DIR__.'/test-template.php');

        $response = $this->controller->handle(Request::create('/about'));

        expect($response->getContent())->toBe('This is a PHP template')
            ->and($this->answering->resolution()?->outcome)->toBe(TemplateOutcome::File)
            ->and($this->answering->resolution()?->template)->toBe(__DIR__.'/test-template.php')
            ->and($this->answering->resolution()?->view)->toBeNull();
    });

    it('keeps what was printed before the template out of the response', function (): void {
        stubTemplateConditionals('is_page', 'is_singular');
        Brain\Monkey\Functions\when('get_page_template')->justReturn(__DIR__.'/test-template.php');

        ob_start();
        echo 'printed earlier';
        $response = $this->controller->handle(Request::create('/about'));
        $printed = ob_get_clean();

        expect($response->getContent())->toBe('This is a PHP template')
            ->and($printed)->toBe('printed earlier');
    });

    it('remembers a request no template answers as not found', function (): void {
        stubTemplateConditionals('is_page', 'is_singular');
        Brain\Monkey\Functions\when('get_page_template')->justReturn('/nowhere/page.php');
        View::shouldReceive('exists')->andReturn(false);
        View::shouldReceive('replaceNamespace')->andReturnNull();

        $response = $this->controller->handle(Request::create('/about'));

        expect($response->getStatusCode())->toBe(404)
            ->and($this->answering->resolution()?->outcome)->toBe(TemplateOutcome::NotFound)
            ->and($this->answering->resolution()?->template)->toBe('/nowhere/page.php')
            ->and($this->answering->resolution()?->condition)->toBe('is_page');
    });

    it('remembers an empty template when the site uses no theme', function (): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(false);
        View::shouldReceive('exists')->andReturn(false);
        View::shouldReceive('replaceNamespace')->andReturnNull();

        $this->controller->handle(Request::create('/'));

        expect($this->answering->resolution()?->template)->toBe('')
            ->and($this->answering->resolution()?->outcome)->toBe(TemplateOutcome::NotFound);
    });
});

describe('FrontendController views and redirects', function (): void {
    beforeEach(function (): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(true);
        Brain\Monkey\Functions\when('apply_filters')->alias(fn ($filter, $value) => $value);
    });

    it('includes the PHP template when the finder names a view that does not exist', function (): void {
        stubTemplateConditionals('is_page', 'is_singular');
        Brain\Monkey\Functions\when('get_page_template')->justReturn(__DIR__.'/test-template.php');
        $this->templateFinder->shouldReceive('getViewNameFromPath')->andReturn('templates.missing');

        $response = $this->controller->handle(Request::create('/about'));

        expect($response->getStatusCode())->toBe(200)
            ->and($response->getContent())->toBe('This is a PHP template');
    });

    it("renders Laravel's own 404 page when the application has none", function (): void {
        Brain\Monkey\Functions\when('wp_using_themes')->justReturn(false);
        config()->set('view.paths', []);
        View::getFinder()->setPaths([]);

        $response = $this->controller->handle(Request::create('/nothing'));

        expect($response->getStatusCode())->toBe(404)
            ->and($response->getContent())->toContain('<!DOCTYPE html>')->toContain('Not Found');
    });

    it('redirects a public directory to its index.php before asking WordPress', function (): void {
        $public = sys_get_temp_dir().'/pollora-public-'.uniqid();
        mkdir($public.'/cms/wp-admin', 0777, true);
        touch($public.'/cms/wp-admin/index.php');
        app()->usePublicPath($public);
        Brain\Monkey\Functions\expect('wp_using_themes')->never();

        $response = $this->controller->handle(Request::create('/cms/wp-admin/'));
        exec('rm -rf '.escapeshellarg($public));

        expect($response)->toBeInstanceOf(RedirectResponse::class)
            ->and($response->getTargetUrl())->toEndWith('/cms/wp-admin/index.php');
    });
});
