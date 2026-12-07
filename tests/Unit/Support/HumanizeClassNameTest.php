<?php

declare(strict_types=1);

it('turns a class name into words, with a capital on the first one', function (string $class, string $expected): void {
    expect(humanize_class_name($class))->toBe($expected);
})->with([
    'plain' => ['Book', 'Book'],
    'pascal case' => ['EventCategory', 'Event category'],
    'with a namespace' => ['App\\PostTypes\\ProductReview', 'Product review'],
    'with a number' => ['Top10Posts', 'Top10 posts'],
    'snake case' => ['product_review', 'Product review'],
    'acronym' => ['HTMLBlock', 'H t m l block'],
    'already spaced' => ['Product Review', 'Product review'],
]);
