<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Pollora\Route\Infrastructure\Services\WordPressConditionManager;

/**
 * A condition manager reading the given configuration values.
 *
 * @param  array<string, mixed>  $values
 */
function conditionManagerWithConfig(array $values): WordPressConditionManager
{
    $container = new Container;
    $container->instance('config', new Repository($values));

    return new WordPressConditionManager($container);
}

describe('WordPressConditionManager', function (): void {
    beforeEach(function (): void {
        $this->manager = new WordPressConditionManager(new Container);
    });

    it('loads default conditions', function (): void {
        $conditions = $this->manager->getConditions();

        expect($conditions)->toBeArray();
        expect($conditions)->toHaveKey('home');
        expect($conditions['home'])->toBe('is_home');
        expect($conditions)->toHaveKey('single');
        expect($conditions['single'])->toBe('is_single');
        expect($conditions)->toHaveKey('archive');
        expect($conditions['archive'])->toBe('is_archive');
    });

    it('can resolve known conditions', function (): void {
        expect($this->manager->resolveCondition('home'))->toBe('is_home');
        expect($this->manager->resolveCondition('single'))->toBe('is_single');
        expect($this->manager->resolveCondition('archive'))->toBe('is_archive');
    });

    it('returns original condition for unknown aliases', function (): void {
        expect($this->manager->resolveCondition('unknown_condition'))->toBe('unknown_condition');
    });

    it('can add custom conditions', function (): void {
        $this->manager->addCondition('custom', 'is_custom');

        expect($this->manager->resolveCondition('custom'))->toBe('is_custom');

        $conditions = $this->manager->getConditions();
        expect($conditions)->toHaveKey('custom');
        expect($conditions['custom'])->toBe('is_custom');
    });

    it('resolves WordPress function names as passthrough', function (): void {
        expect($this->manager->resolveCondition('is_home'))->toBe('is_home');
        expect($this->manager->resolveCondition('is_single'))->toBe('is_single');
        expect($this->manager->resolveCondition('is_404'))->toBe('is_404');
    });

    it('resolves multiple aliases for same condition', function (): void {
        // is_tax has aliases ['tax', 'taxonomy']
        expect($this->manager->resolveCondition('tax'))->toBe('is_tax');
        expect($this->manager->resolveCondition('taxonomy'))->toBe('is_tax');
    });

    it('resolves 404 alias correctly', function (): void {
        expect($this->manager->resolveCondition('404'))->toBe('is_404');
    });

    it('addCondition updates reverse index immediately', function (): void {
        $this->manager->addCondition('woo_shop', 'is_shop');

        // Should resolve immediately without reloading
        expect($this->manager->resolveCondition('woo_shop'))->toBe('is_shop');
        // The function name itself should also passthrough
        expect($this->manager->resolveCondition('is_shop'))->toBe('is_shop');
    });
    it('maps every built-in alias to its WordPress conditional', function (string $alias, string $function): void {
        expect($this->manager->getConditions())->toHaveKey($alias, $function)
            ->and($this->manager->resolveCondition($alias))->toBe($function);
    })->with([
        ['home', 'is_home'],
        ['front', 'is_front_page'],
        ['single', 'is_single'],
        ['singular', 'is_singular'],
        ['page', 'is_page'],
        ['category', 'is_category'],
        ['tag', 'is_tag'],
        ['archive', 'is_archive'],
        ['search', 'is_search'],
        ['404', 'is_404'],
        ['admin', 'is_admin'],
        ['author', 'is_author'],
        ['date', 'is_date'],
        ['year', 'is_year'],
        ['month', 'is_month'],
        ['day', 'is_day'],
        ['time', 'is_time'],
        ['tax', 'is_tax'],
        ['taxonomy', 'is_tax'],
        ['attachment', 'is_attachment'],
        ['feed', 'is_feed'],
        ['trackback', 'is_trackback'],
        ['paged', 'is_paged'],
        ['preview', 'is_preview'],
        ['robots', 'is_robots'],
        ['comments_popup', 'is_comments_popup'],
    ]);

    it('lists both aliases of a condition that has two', function (): void {
        expect($this->manager->getConditions())
            ->toHaveKey('tax', 'is_tax')
            ->toHaveKey('taxonomy', 'is_tax');
    });

    it('keeps a WordPress function name when another condition uses it as an alias', function (): void {
        $this->manager->addCondition('is_page', 'is_shop');

        expect($this->manager->resolveCondition('is_page'))->toBe('is_page');
    });
});

describe('WordPressConditionManager configuration', function (): void {
    it('adds the conditions of wordpress.conditions, one alias or several', function (): void {
        $manager = conditionManagerWithConfig(['wordpress' => ['conditions' => [
            'is_shop' => 'shop',
            'is_product' => ['product', 'item'],
        ]]]);

        expect($manager->getConditions())
            ->toHaveKey('shop', 'is_shop')
            ->toHaveKey('product', 'is_product')
            ->toHaveKey('item', 'is_product')
            ->toHaveKey('home', 'is_home')
            ->and($manager->resolveCondition('item'))->toBe('is_product');
    });

    it('lets wordpress.conditions rename a built-in alias', function (): void {
        $manager = conditionManagerWithConfig(['wordpress' => ['conditions' => ['is_home' => 'blog']]]);

        expect($manager->resolveCondition('blog'))->toBe('is_home')
            ->and($manager->getConditions())->not->toHaveKey('home');
    });

    it('adds every group of wordpress.plugin_conditions and skips what is not a group', function (): void {
        $manager = conditionManagerWithConfig(['wordpress' => ['plugin_conditions' => [
            'woocommerce' => ['is_shop' => 'shop', 'is_cart' => 'cart'],
            'events' => ['is_event' => ['event', 'happening']],
            'broken' => 'is_broken',
        ]]]);

        expect($manager->getConditions())
            ->toHaveKey('shop', 'is_shop')
            ->toHaveKey('cart', 'is_cart')
            ->toHaveKey('event', 'is_event')
            ->toHaveKey('happening', 'is_event')
            ->not->toContain('is_broken')
            ->and($manager->resolveCondition('cart'))->toBe('is_cart');
    });

    it('lists only the string aliases of a condition', function (): void {
        $manager = conditionManagerWithConfig(['wordpress' => ['conditions' => [
            'is_shop' => ['shop', 42, null],
            'is_cart' => 7,
        ]]]);

        $conditions = $manager->getConditions();

        expect($conditions)->toHaveKey('shop', 'is_shop')
            ->not->toContain('is_cart')
            ->toHaveCount(27);
    });

    it('uses the built-in conditions alone without a container', function (): void {
        $manager = new WordPressConditionManager;

        expect($manager->resolveCondition('front'))->toBe('is_front_page')
            ->and($manager->getConditions())->toHaveCount(26);
    });
});
