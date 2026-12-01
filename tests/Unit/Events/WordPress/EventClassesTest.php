<?php

declare(strict_types=1);

use Pollora\Events\WordPress\Installer\Plugin\PluginActivated;
use Pollora\Events\WordPress\Installer\Theme\ThemeActivated;
use Pollora\Events\WordPress\Plugins\TwoFactor\TwoFactorConfigurationChanged;
use Pollora\Events\WordPress\Taxonomy\TermUpdated;
use Pollora\Events\WordPress\User\UserCreated;
use Pollora\Events\WordPress\Widget\WidgetMoved;
use Pollora\Events\WordPress\Widget\WidgetReordered;
use Tests\Unit\Events\Fixtures\FakeComment;
use Tests\Unit\Events\Fixtures\FakePost;
use Tests\Unit\Events\Fixtures\FakeSite;
use Tests\Unit\Events\Fixtures\FakeTerm;
use Tests\Unit\Events\Fixtures\FakeUser;

require_once __DIR__.'/fixtures.php';

/**
 * Every concrete event class of src/Events/WordPress.
 *
 * @return array<string, array{0: class-string}>
 */
function pollora_concrete_event_classes(): array
{
    $root = dirname(__DIR__, 4).'/src/Events/WordPress';
    $classes = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        // A hidden file is not a class: in the process of a mutant, the test bootstrap writes its copy next to the original
        if (str_starts_with($file->getFilename(), '.')) {
            continue;
        }

        $name = substr($file->getPathname(), strlen($root) + 1, -4);

        if (str_ends_with($name, 'Dispatcher') || str_ends_with($name, 'Provider')) {
            continue;
        }

        $class = 'Pollora\\Events\\WordPress\\'.str_replace('/', '\\', $name);

        if ((new ReflectionClass($class))->isInstantiable()) {
            $classes[$class] = [$class];
        }
    }

    ksort($classes);

    return $classes;
}

/**
 * A distinct, recognisable value for every constructor parameter.
 */
function pollora_event_argument(ReflectionParameter $parameter, int $index): mixed
{
    $type = $parameter->getType();
    $name = $parameter->getName();

    $typeName = $type instanceof ReflectionNamedType ? ltrim($type->getName(), '\\') : 'mixed';

    return match ($typeName) {
        'WP_Post' => new FakePost('post-'.$name),
        'WP_User' => new FakeUser(100 + $index),
        'WP_Comment' => new FakeComment('comment'),
        'WP_Site' => new FakeSite(200 + $index),
        'WP_Term' => new FakeTerm('term-'.$name),
        'string' => 'value-'.$name,
        'int' => 1000 + $index,
        'bool' => true,
        'array' => [$name => 'item-'.$index],
        default => 'mixed-'.$name,
    };
}

describe('WordPress event classes', function (): void {
    it('covers the whole event catalogue', function (): void {
        // Concrete events only: a new event class must be added to the catalogue knowingly.
        expect(pollora_concrete_event_classes())->toHaveCount(94);
    });

    it('exposes every constructor argument unchanged', function (string $class): void {
        $reflection = new ReflectionClass($class);
        $parameters = $reflection->getConstructor()->getParameters();

        $arguments = [];
        foreach ($parameters as $index => $parameter) {
            $arguments[$parameter->getName()] = pollora_event_argument($parameter, $index);
        }

        $event = new $class(...$arguments);

        foreach ($arguments as $name => $expected) {
            $getter = null;
            foreach (['get'.ucfirst($name), 'is'.ucfirst($name)] as $candidate) {
                if ($reflection->hasMethod($candidate)) {
                    $getter = $candidate;
                }
            }

            $actual = $getter !== null ? $event->{$getter}() : $event->{$name};

            expect($actual)->toBe($expected, sprintf('%s::$%s', $class, $name));
        }
    })->with(fn (): array => pollora_concrete_event_classes());

    it('does not mix up two arguments of the same type', function (): void {
        $first = new FakeTerm('first');
        $second = new FakeTerm('second');

        $event = new TermUpdated($first, $second);

        expect($event->term)->toBe($first)
            ->and($event->previousTerm)->toBe($second);
    });
});

it('lists no event class for the copy a mutant bootstrap writes next to a source file', function (): void {
    $copy = dirname(__DIR__, 4).'/src/Events/WordPress/.mutant-'.getmypid().'-Probe.php';
    file_put_contents($copy, '<?php');

    try {
        $classes = pollora_concrete_event_classes();
    } finally {
        unlink($copy);
    }

    expect($classes)->not->toBeEmpty()
        ->and(implode(' ', array_keys($classes)))->not->toContain('.mutant');
});

describe('WordPress event classes with derived state', function (): void {
    it('keeps a moved widget in its new sidebar', function (): void {
        $event = new WidgetMoved('text-2', 'sidebar-1', 'footer', 'Text', 'Hello');

        expect($event->widgetId)->toBe('text-2')
            ->and($event->oldSidebarId)->toBe('sidebar-1')
            ->and($event->newSidebarId)->toBe('footer')
            ->and($event->sidebarId)->toBe('footer')
            ->and($event->widgetName)->toBe('Text')
            ->and($event->widgetTitle)->toBe('Hello');
    });

    it('identifies a reordered sidebar rather than a widget', function (): void {
        $event = new WidgetReordered('sidebar-1', ['a', 'b'], ['b', 'a']);

        expect($event->sidebarId)->toBe('sidebar-1')
            ->and($event->widgetId)->toBe('')
            ->and($event->widgetName)->toBeNull()
            ->and($event->oldOrder)->toBe(['a', 'b'])
            ->and($event->newOrder)->toBe(['b', 'a']);
    });

    it('defaults optional data of installer events', function (): void {
        $plugin = new PluginActivated('Akismet');
        $theme = new ThemeActivated('Nectar');

        expect($plugin->name)->toBe('Akismet')
            ->and($plugin->version)->toBeNull()
            ->and($plugin->slug)->toBeNull()
            ->and($plugin->networkWide)->toBeFalse()
            ->and($theme->name)->toBe('Nectar')
            ->and($theme->version)->toBeNull();
    });

    it('defaults optional data of user and two-factor events', function (): void {
        $user = new FakeUser(5);

        $created = new UserCreated($user);
        $changed = new TwoFactorConfigurationChanged($user, 'enabled', 'totp');

        expect($created->creator)->toBeNull()
            ->and($changed->oldValue)->toBeNull()
            ->and($changed->newValue)->toBeNull();
    });
});
