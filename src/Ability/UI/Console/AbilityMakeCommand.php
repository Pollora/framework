<?php

declare(strict_types=1);

namespace Pollora\Ability\UI\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Support\Str;
use Pollora\Abilities\Domain\Exception\InvalidAbilityException;
use Pollora\Abilities\Domain\Model\AbilityCategory;
use Pollora\Abilities\Domain\Model\Behaviour;
use Pollora\Console\AbstractGeneratorCommand;
use Pollora\Console\Exceptions\StubNotReadableException;
use Pollora\Console\Support\ConsoleInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

/**
 * Generates an `#[Ability]` class in the app, a theme, a plugin or a module, and a Pest test for it.
 *
 * The test is written under the project's tests/Feature directory whatever the
 * target, the one place `php artisan test` reads.
 */
#[Description('Create a new ability class and its test')]
class AbilityMakeCommand extends AbstractGeneratorCommand
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $name = 'pollora:make:ability';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected $type = 'Ability';

    /**
     * The subpath where the class should be generated.
     */
    protected string $subPath = 'Cms/Abilities';

    /**
     * Check what the attribute will carry before writing anything, then write the class and its test.
     */
    public function handle(): ?bool
    {
        $behaviour = Behaviour::tryFrom($this->value('behaviour') ?? Behaviour::Reads->value);

        if (! $behaviour instanceof Behaviour) {
            $this->components->error('--behaviour is one of: '.implode(', ', array_column(Behaviour::cases(), 'value')).'.');

            return false;
        }

        if (preg_match('#^[a-z0-9]+(?:-[a-z0-9]+)*/[a-z0-9]+(?:-[a-z0-9]+)*$#D', $this->abilityName()) !== 1) {
            $this->components->error(sprintf('"%s" is not an ability name: expected "namespace/slug", lowercase letters and digits separated by single dashes. Set it with --ability.', $this->abilityName()));

            return false;
        }

        try {
            AbilityCategory::make($this->category());
        } catch (InvalidAbilityException $invalidAbilityException) {
            $this->components->error($invalidAbilityException->getMessage());

            return false;
        }

        if (parent::handle() === false) {
            return false;
        }

        $this->createTest();

        return null;
    }

    /**
     * Write the Pest test of the class. An existing test is only replaced with --force.
     */
    protected function createTest(): void
    {
        $fqcn = $this->qualifyClass($this->getNameInput());
        $class = class_basename($fqcn);
        $path = base_path('tests/Feature/'.$this->testDirectory().'/'.$class.'Test.php');

        if ($this->files->exists($path) && ! $this->option('force')) {
            $this->components->warn(sprintf('Test [%s] already exists, left as it is.', $path));

            return;
        }

        $this->makeDirectory($path);
        $this->files->put($path, $this->sortImports(strtr($this->stub('ability-test'), [
            '{{ fqcn }}' => $fqcn,
            '{{ class }}' => $class,
            '{{ require }}' => $this->requireStatement($path, $this->getPath($fqcn), $class),
            '{{ title }}' => var_export('declares the '.$this->abilityName().' ability', true),
            '{{ name }}' => var_export($this->abilityName(), true),
            '{{ category }}' => var_export($this->category(), true),
            '{{ behaviour }}' => $this->behaviour()->name,
        ])));

        $this->components->success(sprintf('Test [%s] created successfully.', $path));
    }

    /**
     * Where the test goes under tests/Feature: Abilities, or Themes/{Name}/Abilities and alike.
     */
    protected function testDirectory(): string
    {
        $location = $this->resolveTargetLocation();
        $name = match ($location['type']) {
            'theme', 'plugin' => $location['name'] ?? '',
            'module' => (string) $this->getModuleName(),
            default => '',
        };

        return $name === '' ? 'Abilities' : Str::studly($location['type']).'s/'.Str::studly($name).'/Abilities';
    }

    /**
     * What lets the test load a class Composer may not know: a theme, plugin or module that is
     * not active has no autoloader. The classes of app/ need nothing.
     */
    protected function requireStatement(string $testPath, string $classPath, string $class): string
    {
        if ($this->resolveTargetLocation()['type'] === 'app') {
            return '';
        }

        $base = rtrim(base_path(), '/').'/';
        $file = var_export($classPath, true);

        if (str_starts_with($classPath, $base)) {
            $depth = substr_count(substr($testPath, strlen($base)), '/');
            $file = sprintf('dirname(__DIR__, %d).%s', $depth, var_export('/'.substr($classPath, strlen($base)), true));
        }

        return sprintf("\nif (! class_exists(%s::class)) {\n    require_once %s;\n}\n", $class, $file);
    }

    /**
     * Get the stub file for the generator.
     */
    protected function getStub(): string
    {
        return __DIR__.'/stubs/ability.stub';
    }

    /**
     * Build the class with the given name.
     *
     * @param  string  $name
     */
    protected function buildClass($name): string
    {
        return strtr($this->stub('ability'), [
            '{{ namespace }}' => $this->getNamespace($name),
            '{{ class }}' => class_basename($name),
            '{{ name }}' => var_export($this->abilityName(), true),
            '{{ description }}' => var_export($this->value('description') ?? 'Describe what '.$this->label().' does.', true),
            '{{ category }}' => var_export($this->category(), true),
            '{{ label }}' => var_export($this->label(), true),
            '{{ behaviour }}' => $this->behaviour()->name,
        ]);
    }

    /**
     * The ability name: --ability, else {target}/{class-in-kebab-case}, without an "Ability" suffix.
     */
    protected function abilityName(): string
    {
        $class = class_basename(str_replace('/', '\\', $this->getNameInput()));
        $class = Str::endsWith($class, 'Ability') && $class !== 'Ability' ? Str::beforeLast($class, 'Ability') : $class;

        return $this->value('ability') ?? $this->targetSlug().'/'.$this->slug($class);
    }

    /**
     * The category: --category, else the namespace of the ability name.
     */
    protected function category(): string
    {
        return $this->value('category') ?? Str::before($this->abilityName(), '/');
    }

    /**
     * The label: --label, else the slug of the ability name in words.
     */
    protected function label(): string
    {
        return $this->value('label') ?? Str::ucfirst(str_replace('-', ' ', Str::after($this->abilityName(), '/')));
    }

    /**
     * The behaviour, validated by handle().
     */
    protected function behaviour(): Behaviour
    {
        return Behaviour::from($this->value('behaviour') ?? Behaviour::Reads->value);
    }

    /**
     * The theme, plugin or module the class goes to, or "app", as a slug.
     */
    protected function targetSlug(): string
    {
        $location = $this->resolveTargetLocation();

        return match ($location['type']) {
            'theme', 'plugin' => $this->slug($location['name'] ?? ''),
            'module' => $this->slug((string) $this->getModuleName()),
            default => 'app',
        };
    }

    /**
     * CreatePost, create_post and "create post" all give create-post.
     */
    private function slug(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower(Str::kebab($value))), '-');
    }

    /**
     * A text option, null when absent or blank.
     */
    private function value(string $option): ?string
    {
        $value = trim((string) ConsoleInput::nullableString($this->option($option)));

        return $value === '' ? null : $value;
    }

    private function stub(string $name): string
    {
        $path = __DIR__.'/stubs/'.$name.'.stub';
        $content = file_get_contents($path);

        if ($content === false) {
            throw StubNotReadableException::for($path);
        }

        return $content;
    }

    /**
     * Get the console command arguments.
     */
    protected function getArguments(): array
    {
        return [
            ['name', InputArgument::REQUIRED, 'The name of the ability class'],
        ];
    }

    /**
     * Get the console command options.
     */
    protected function getOptions(): array
    {
        return [
            ...parent::getOptions(),
            ['ability', null, InputOption::VALUE_REQUIRED, 'The ability name, namespace/slug'],
            ['label', null, InputOption::VALUE_REQUIRED, 'The human-readable title'],
            ['description', null, InputOption::VALUE_REQUIRED, 'What the ability does'],
            ['category', null, InputOption::VALUE_REQUIRED, 'The category slug'],
            ['behaviour', null, InputOption::VALUE_REQUIRED, 'reads (default), creates, updates or deletes'],
            ['force', 'f', InputOption::VALUE_NONE, 'Replace the class and its test if they exist'],
        ];
    }
}
