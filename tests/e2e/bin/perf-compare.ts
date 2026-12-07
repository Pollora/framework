/**
 * Compare the framework with the previous release (PERF-07), from the pairs bin/perf-paired.sh
 * measured on one machine.
 *
 *   node bin/perf-compare.ts <directory> [--tolerance=0.1]
 *
 * The directory holds current-<n>.json and reference-<n>.json. Exits 1 on a regression beyond
 * the tolerance, a lost metric or too few pairs, 0 otherwise. The decision is `judgePairs()`,
 * tested in support/perf.test.ts; this file only reads the files and prints.
 */
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { judgePairs, type MetricsReport, type Pair } from '../support/perf.ts';

const args = process.argv.slice(2);
const [directory] = args.filter((arg) => ! arg.startsWith('--'));
const tolerance = Number(args.find((arg) => arg.startsWith('--tolerance='))?.split('=')[1] ?? '0.1');

if (directory === undefined || ! existsSync(directory) || ! Number.isFinite(tolerance) || tolerance < 0) {
    console.error('Usage: node bin/perf-compare.ts <directory> [--tolerance=0.1]');
    process.exit(2);
}

const read = (name: string): MetricsReport => JSON.parse(readFileSync(join(directory, name), 'utf8')) as MetricsReport;
const rounds = readdirSync(directory).flatMap((name) => name.match(/^current-(\d+)\.json$/)?.[1] ?? []).sort((a, b) => Number(a) - Number(b));

// A round without its reference half is not a pair.
const pairs: Pair[] = rounds
    .filter((round) => existsSync(join(directory, `reference-${round}.json`)))
    .map((round) => ({ current: read(`current-${round}.json`), reference: read(`reference-${round}.json`) }));

const verdict = judgePairs(pairs, tolerance);

for (const line of verdict.lines) {
    console.log(line);
}

process.exit(verdict.failed ? 1 : 0);
