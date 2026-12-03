<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/**
 * The CI reads the tag of a template with tests/e2e/bin/latest-template-tag.php instead
 * of asking api.github.com. A local repository stands for github.com.
 *
 * @param  list<string>  $tags
 */
function latestTemplateTag(array $tags, string $asked = 'owner/template'): Process
{
    $base = sys_get_temp_dir().'/pollora-tags-'.bin2hex(random_bytes(6));
    $repository = $base.'/owner/template.git';
    mkdir($repository, 0700, true);

    $git = static fn (string ...$arguments): string => trim((new Process(
        ['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false', ...$arguments],
        $repository,
    ))->mustRun()->getOutput());

    $git('init', '--quiet', '--bare');
    $tree = $git('hash-object', '-w', '-t', 'tree', '/dev/null');
    $commit = $git('commit-tree', $tree, '-m', 'initial');

    foreach ($tags as $position => $tag) {
        // Annotated every other time: git lists those twice unless asked not to
        $position % 2 === 0 ? $git('tag', '-a', '-m', $tag, $tag, $commit) : $git('tag', $tag, $commit);
    }

    $script = new Process(
        [PHP_BINARY, 'tests/e2e/bin/latest-template-tag.php', $asked],
        dirname(__DIR__, 3),
        ['POLLORA_TEMPLATE_GIT_BASE' => $base.'/'],
    );
    $script->run();

    (new Process(['rm', '-rf', $base]))->mustRun();

    return $script;
}

it('prints the tag the make commands would install', function (array $tags, string $expected): void {
    $script = latestTemplateTag($tags);

    expect($script->getExitCode())->toBe(0, $script->getErrorOutput())
        ->and($script->getOutput())->toBe($expected."\n");
})->with([
    'highest version, not highest name' => [['0.9', '0.10.1', '0.10.0'], '0.10.1'],
    'with and without a v, annotated or not' => [['1.1.2', 'v1.7.2', 'v1.4.0', 'latest'], 'v1.7.2'],
    'a stable version over a newer pre-release' => [['v1.0.0', 'v2.0.0-beta.1'], 'v1.0.0'],
    'a pre-release when there is nothing else' => [['v2.0.0-beta.1', 'v2.0.0-beta.2'], 'v2.0.0-beta.2'],
]);

it('fails without printing a tag when it cannot tell which one', function (array $tags, string $asked, string $reason): void {
    $script = latestTemplateTag($tags, $asked);

    expect($script->getExitCode())->toBe(1)
        ->and($script->getOutput())->toBe('')
        ->and($script->getErrorOutput())->toContain($reason);
})->with([
    'no tag' => [[], 'owner/template', 'no tag that is a version'],
    'no version among the tags' => [['latest', 'nightly'], 'owner/template', 'no tag that is a version'],
    'unreadable repository' => [['v1.0.0'], 'owner/absent', 'git ls-remote failed'],
]);
