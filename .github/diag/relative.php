<?php

/*
 * THROWAWAY (never merged). Runs the harness's own `changed-relative` gate (the class `pollora-qa check` uses) with a
 * time budget that cuts nothing, and times each pass. A pass is `MutationRun::run()`: the canary of harness 0.1.41
 * (suite alone, tests of the file as an unchanged mutant, loading probe) and Pest's mutation run. `.harness.json` is
 * neither read for the settings nor edited. Usage, from the repository: php relative.php <base-ref> <label>
 */

declare(strict_types=1);

use Pollora\Harness\Check\MutationMeasure;
use Pollora\Harness\Check\MutationRun;
use Pollora\Harness\Check\RelativeMutation;
use Pollora\Harness\Config\MutationSettings;

$cwd = (string) getcwd();
require $cwd.'/vendor/autoload.php';

[, $base, $label] = $argv;

$summary = getenv('GITHUB_STEP_SUMMARY') ?: '/dev/null';
$say = static function (string $line) use ($summary): void {
    echo $line, PHP_EOL;
    file_put_contents($summary, $line.PHP_EOL, FILE_APPEND);
};

$say("### Relative mutation, {$label}");
$say('');
$say('| side | file | score | caught / mutants | seconds | state |');
$say('| --- | --- | --- | --- | --- | --- |');

$passes = [];
$runner = static function (string $directory, array $paths) use ($cwd, $say, &$passes): array {
    $started = microtime(true);
    $run = MutationRun::run($directory, $paths);
    $seconds = microtime(true) - $started;
    $measure = MutationMeasure::fromRun($run);
    $side = realpath($directory) === realpath($cwd) ? 'change' : 'base';
    $passes[] = ['side' => $side, 'seconds' => $seconds];
    $say(sprintf(
        '| %s | %s | %s | %d / %d | %.0f | %s |',
        $side,
        $paths[0],
        $measure->score === null ? '-' : number_format($measure->score, 2),
        $measure->killed,
        $measure->total(),
        $seconds,
        $measure->state,
    ));

    return $run;
};

// min 80, tolerance 2, min_mutants 5 as intended for the framework; max_files and max_minutes so that nothing is cut
$settings = new MutationSettings(MutationSettings::RELATIVE, 80.0, 2.0, 5, 10, 330);
$started = microtime(true);
$result = (new RelativeMutation($cwd, $settings, $base, $runner))->run();
$total = microtime(true) - $started;

$say('');
$say(sprintf('RESULT %s: %.0f s (%.1f min), %d passes, gate %s', $label, $total, $total / 60, count($passes), $result->isFailed() ? 'FAILED' : 'passed'));
$say('');
$say("```\n".$result->detail."\n```");

exit($result->isFailed() ? 1 : 0);
