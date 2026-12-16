<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Pollora\Abilities\Domain\Model\Behaviour;
use Pollora\Ability\UI\Console\AbilityMakeCommand;
use Pollora\Attributes\Ability;

beforeEach(function (): void {
    $this->themesDir = base_path('themes-'.uniqid());
    mkdir($this->themesDir.'/my-theme', 0755, true);
    config(['theme.path' => $this->themesDir]);
    $this->app->make(Kernel::class)->registerCommand($this->app->make(AbilityMakeCommand::class));
    $this->appFile = fn (string $class): string => app_path('Cms/Abilities/'.$class.'.php');
    $this->testFile = fn (string $class, string $directory = 'Abilities'): string => base_path('tests/Feature/'.$directory.'/'.$class.'Test.php');
});

afterEach(function (): void {
    File::deleteDirectory($this->themesDir);
    File::deleteDirectory(app_path('Cms/Abilities'));
    File::deleteDirectory(base_path('tests/Feature/Abilities'));
    File::deleteDirectory(base_path('tests/Feature/Themes'));
    File::deleteDirectory(base_path('custom-abilities'));
});

it('generates the class in the app, with a name derived from the class', function (): void {
    $class = 'CreatePostAbility';

    $this->artisan('pollora:make:ability', ['name' => $class])->assertSuccessful();

    expect(file_get_contents(($this->appFile)($class)))
        ->toContain('namespace '.app()->getNamespace().'Cms\\Abilities;')
        ->toContain("    name: 'app/create-post',\n")
        ->toContain("    description: 'Describe what Create post does.',\n")
        ->toContain("    category: 'app',\n")
        ->toContain("    label: 'Create post',\n")
        ->toContain("    behaviour: Behaviour::Reads,\n")
        ->toContain('final class CreatePostAbility implements AbilityHandler');
});

it('writes a test for an app class that needs no require', function (): void {
    $this->artisan('pollora:make:ability', ['name' => 'CountUsers'])->assertSuccessful();

    expect(file_get_contents(($this->testFile)('CountUsers')))
        ->toContain('use '.app()->getNamespace()."Cms\\Abilities\\CountUsers;\n")
        ->toContain("it('declares the app/count-users ability', function (): void {")
        ->toContain("->and(\$ability->name)->toBe('app/count-users')")
        ->toContain("->and(\$ability->category)->toBe('app')")
        ->toContain('->and($ability->behaviour)->toBe(Behaviour::Reads);')
        ->not->toContain('require_once');
});

it('puts the given values in the attribute, escaped', function (): void {
    $description = "Returns the site's \\ posts, {{ class }} included.";

    $this->artisan('pollora:make:ability', [
        'name' => 'ListThingsByHand',
        '--ability' => 'acme/list-things',
        '--label' => "The 'things'",
        '--description' => $description,
        '--category' => 'acme-content',
        '--behaviour' => 'deletes',
    ])->assertSuccessful();

    require_once ($this->appFile)('ListThingsByHand');
    $class = app()->getNamespace().'Cms\\Abilities\\ListThingsByHand';
    $ability = (new ReflectionClass($class))->getAttributes(Ability::class)[0]->newInstance();

    expect($ability->name)->toBe('acme/list-things')
        ->and($ability->label)->toBe("The 'things'")
        ->and($ability->description)->toBe($description)
        ->and($ability->category)->toBe('acme-content')
        ->and($ability->behaviour)->toBe(Behaviour::Deletes);
});

it('uses the namespace of --ability as the category', function (): void {
    $this->artisan('pollora:make:ability', ['name' => 'PingThing', '--ability' => 'acme/ping'])->assertSuccessful();

    expect(file_get_contents(($this->appFile)('PingThing')))->toContain("category: 'acme',");
});

it('generates into a theme, with a test that loads the class itself', function (): void {
    $this->artisan('pollora:make:ability', ['name' => 'SyncStock', '--theme' => 'my-theme'])->assertSuccessful();

    $relative = '/'.basename($this->themesDir).'/my-theme/app/Cms/Abilities/SyncStock.php';
    $test = (string) file_get_contents(($this->testFile)('SyncStock', 'Themes/MyTheme/Abilities'));

    expect(file_get_contents($this->themesDir.'/my-theme/app/Cms/Abilities/SyncStock.php'))
        ->toContain('namespace Theme\\MyTheme\\Cms\\Abilities;')
        ->toContain("name: 'my-theme/sync-stock',")
        ->and($test)->toContain("if (! class_exists(SyncStock::class)) {\n    require_once dirname(__DIR__, 5).'{$relative}';\n}\n")
        ->and(dirname(($this->testFile)('SyncStock', 'Themes/MyTheme/Abilities'), 6).$relative)->toBeFile();
});

it('generates into a custom path', function (): void {
    $this->artisan('pollora:make:ability', ['name' => 'FromPath', '--path' => 'custom-abilities'])->assertSuccessful();

    expect(base_path('custom-abilities/Cms/Abilities/FromPath.php'))->toBeFile()
        ->and(file_get_contents(($this->testFile)('FromPath')))
        ->toContain("require_once dirname(__DIR__, 3).'/custom-abilities/Cms/Abilities/FromPath.php';");
});

it('refuses an existing class unless forced', function (): void {
    $this->artisan('pollora:make:ability', ['name' => 'Twice'])->assertSuccessful();
    $this->artisan('pollora:make:ability', ['name' => 'Twice', '--behaviour' => 'updates'])->assertFailed();

    expect(file_get_contents(($this->appFile)('Twice')))->toContain('Behaviour::Reads');

    $this->artisan('pollora:make:ability', ['name' => 'Twice', '--behaviour' => 'updates', '--force' => true])->assertSuccessful();

    expect(file_get_contents(($this->appFile)('Twice')))->toContain('Behaviour::Updates')
        ->and(file_get_contents(($this->testFile)('Twice')))->toContain('Behaviour::Updates');
});

it('leaves an existing test alone', function (): void {
    File::ensureDirectoryExists(dirname(($this->testFile)('Kept')));
    File::put(($this->testFile)('Kept'), '<?php // mine');

    $this->artisan('pollora:make:ability', ['name' => 'Kept'])
        ->expectsOutputToContain('already exists, left as it is')
        ->assertSuccessful();

    expect(file_get_contents(($this->testFile)('Kept')))->toBe('<?php // mine');
});

it('writes nothing when the declaration would be refused', function (array $options, string $message): void {
    $this->artisan('pollora:make:ability', ['name' => 'Refused', ...$options])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(($this->appFile)('Refused'))->not->toBeFile()
        ->and(($this->testFile)('Refused'))->not->toBeFile();
})->with([
    'unknown behaviour' => [['--behaviour' => 'destroys'], '--behaviour is one of: reads, creates, updates, deletes.'],
    'name without namespace' => [['--ability' => 'refused'], 'is not an ability name'],
    'underscore in the name' => [['--ability' => 'my_theme/refused'], 'is not an ability name'],
    'malformed category' => [['--category' => 'Not A Slug'], 'Not A Slug'],
]);
