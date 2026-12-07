import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    comparePairs,
    describeCalibration,
    describeComparison,
    judgePairs,
    type Diagnostics,
    lowestCounts,
    median,
    overBudget,
    type Pair,
    parseDiagnostics,
    referenceRelease,
    unmeasured,
    withMeasured,
} from './perf.ts';

const report = (wordpress: number, laravel = 0): Diagnostics => ({ wordpress_queries: wordpress, laravel_queries: laravel, boot_ms: 40.2, elapsed_ms: 90 });

describe('parseDiagnostics', () => {
    it('reads the REST header', () => {
        assert.deepEqual(parseDiagnostics(JSON.stringify(report(12, 1)), '{}'), report(12, 1));
    });

    it('reads the trailing comment of an HTML page, the last one when a theme printed its own', () => {
        const html = `<html></html>\n<!-- pollora:diagnostics {"note":"theirs"} -->\n<!-- pollora:diagnostics ${JSON.stringify(report(31))} -->\n`;

        assert.deepEqual(parseDiagnostics(undefined, html), report(31));
    });

    it('accepts a boot time of null', () => {
        const noBoot = { ...report(3), boot_ms: null };

        assert.deepEqual(parseDiagnostics(JSON.stringify(noBoot), ''), noBoot);
    });

    it('answers null when the response carries no report, or a malformed one', () => {
        assert.equal(parseDiagnostics(undefined, '<html></html>'), null);
        assert.equal(parseDiagnostics('not json', ''), null);
        assert.equal(parseDiagnostics('{"wordpress_queries":"12"}', ''), null);
        assert.equal(parseDiagnostics('{"wordpress_queries":1.5,"laravel_queries":0,"boot_ms":null,"elapsed_ms":1}', ''), null);
        assert.equal(parseDiagnostics('null', ''), null);
    });

    it('falls back to the comment when the header is unusable', () => {
        assert.deepEqual(parseDiagnostics('garbage', `<!-- pollora:diagnostics ${JSON.stringify(report(7))} -->`), report(7));
    });
});

describe('lowestCounts', () => {
    it('takes the lowest of each layer, separately', () => {
        assert.deepEqual(lowestCounts([report(30, 2), report(28, 3), report(29, 1)]), { wordpress: 28, laravel: 1 });
    });

    it('refuses to answer without a sample', () => {
        assert.throws(() => lowestCounts([]), /no sample/);
    });
});

describe('overBudget', () => {
    it('fails above the budget, with no margin', () => {
        assert.deepEqual(overBudget('home', { wordpress: 20, laravel: 0 }, { wordpress: 21, laravel: 0 }), [
            { page: 'home', layer: 'wordpress', budget: 20, measured: 21 },
        ]);
    });

    it('passes at the budget and below it', () => {
        assert.deepEqual(overBudget('home', { wordpress: 20, laravel: 2 }, { wordpress: 20, laravel: 0 }), []);
    });

    it('reports every layer that is over', () => {
        assert.equal(overBudget('post', { wordpress: 1, laravel: 1 }, { wordpress: 2, laravel: 2 }).length, 2);
    });

    it('never fails a layer without a budget yet', () => {
        assert.deepEqual(overBudget('home', { wordpress: null, laravel: null }, { wordpress: 999, laravel: 999 }), []);
    });

    it('treats a budget of zero as a real limit', () => {
        assert.equal(overBudget('rest', { wordpress: 5, laravel: 0 }, { wordpress: 5, laravel: 1 }).length, 1);
    });
});

describe('unmeasured', () => {
    it('is true for a missing page and for a page with a null layer', () => {
        assert.equal(unmeasured(undefined), true);
        assert.equal(unmeasured({ wordpress: 3, laravel: null }), true);
        assert.equal(unmeasured({ wordpress: null, laravel: 0 }), true);
        assert.equal(unmeasured({ wordpress: 3, laravel: 0 }), false);
    });
});

describe('withMeasured', () => {
    it('writes the measured counts and keeps the pages it did not measure', () => {
        const budgets = { pages: { home: { wordpress: null, laravel: null }, post: { wordpress: 9, laravel: 0 } } };

        assert.deepEqual(withMeasured(budgets, { home: { wordpress: 20, laravel: 1 } }), {
            pages: { home: { wordpress: 20, laravel: 1 }, post: { wordpress: 9, laravel: 0 } },
        });
    });

    it('does not change its input', () => {
        const budgets = { pages: { home: { wordpress: null, laravel: null } } };
        withMeasured(budgets, { home: { wordpress: 1, laravel: 1 } });

        assert.equal(budgets.pages.home.wordpress, null);
    });
});

describe('median', () => {
    it('takes the middle value, whatever the order', () => {
        assert.equal(median([9, 1, 5]), 5);
    });

    it('averages the two middle values of an even list', () => {
        assert.equal(median([4, 1, 2, 10]), 3);
    });

    it('refuses an empty list', () => {
        assert.throws(() => median([]), /no value/);
    });
});

const measure = (metrics: Record<string, number>, calibration?: Record<string, number>) => ({ measuredAt: '2026-12-06T12:43:00Z', run: '1', metrics, calibration });
const pair = (reference: Record<string, number>, current: Record<string, number>): Pair => ({ reference: measure(reference), current: measure(current) });
const three = (reference: Record<string, number>, current: Record<string, number>): Pair[] => [pair(reference, current), pair(reference, current), pair(reference, current)];

describe('comparePairs', () => {
    it('flags a median change beyond 10 %, not one at 10 %', () => {
        const comparison = comparePairs(three({ boot_ms: 100, cold_boot_ms: 400 }, { boot_ms: 110.1, cold_boot_ms: 440 }));

        assert.deepEqual(comparison.regressions.map((finding) => finding.metric), ['boot_ms']);
        assert.deepEqual(comparison.steady.map((finding) => finding.metric), ['cold_boot_ms']);
    });

    it('is not decided by one disturbed pair out of five', () => {
        const comparison = comparePairs([40, 70, 41, 39, 40].map((after) => pair({ boot_ms: 40 }, { boot_ms: after })));

        assert.deepEqual(comparison.steady.map((finding) => finding.metric), ['boot_ms']);
    });

    it('does not call steady what its pairs cannot agree on', () => {
        const comparison = comparePairs([30, 40, 52, 28, 55].map((after) => pair({ boot_ms: 40 }, { boot_ms: after })));

        assert.deepEqual(comparison.inconclusive.map((finding) => finding.metric), ['boot_ms']);
        assert.equal(comparison.steady.length, 0);
    });

    it('still fails a 15 % slowdown measured with 3 % of noise', () => {
        const comparison = comparePairs([44.6, 47.4, 46, 45.1, 46.9].map((after) => pair({ boot_ms: 40 }, { boot_ms: after })));

        assert.deepEqual(comparison.regressions.map((finding) => finding.metric), ['boot_ms']);
    });

    it('judges the change of each pair, so a machine that changes speed between pairs does not matter', () => {
        const comparison = comparePairs([pair({ boot_ms: 30 }, { boot_ms: 36 }), pair({ boot_ms: 60 }, { boot_ms: 72 }), pair({ boot_ms: 45 }, { boot_ms: 45 })]);

        assert.equal(comparison.regressions.length, 1);
        assert.equal(Math.round(comparison.regressions[0].change * 100), 20);
    });

    it('reports an improvement without failing it', () => {
        assert.deepEqual(comparePairs(three({ boot_ms: 100 }, { boot_ms: 80 })).improvements.map((finding) => finding.metric), ['boot_ms']);
    });

    it('names a metric the run lost and one it gained', () => {
        const comparison = comparePairs(three({ boot_ms: 100, thumbnail_ms: 200 }, { boot_ms: 100, new_ms: 5 }));

        assert.deepEqual(comparison.missing, ['thumbnail_ms']);
        assert.deepEqual(comparison.added, ['new_ms']);
    });

    it('counts a metric lost in a single pair, or measured as zero by the reference, as lost', () => {
        const pairs = [...three({ boot_ms: 100 }, { boot_ms: 100 }), pair({ boot_ms: 100 }, {})];

        assert.deepEqual(comparePairs(pairs).missing, ['boot_ms']);
        assert.deepEqual(comparePairs(three({ boot_ms: 0 }, { boot_ms: 50 })).missing, ['boot_ms']);
    });

    it('honours another tolerance', () => {
        assert.equal(comparePairs(three({ boot_ms: 100 }, { boot_ms: 106 }), 0.05).regressions.length, 1);
    });
});

describe('describeComparison', () => {
    it('writes one line per metric, regressions first, with the change of every pair', () => {
        const lines = describeComparison(comparePairs(three({ boot_ms: 100, cold_boot_ms: 400, gone_ms: 9, same_ms: 5 }, { boot_ms: 150, cold_boot_ms: 300, same_ms: 5, fresh_ms: 1 })));

        assert.equal(lines.length, 5);
        assert.equal(lines[0], 'REGRESSION boot_ms: 100 ms -> 150 ms (+50.0 %; pairs +50.0 %, +50.0 %, +50.0 %), limit +10 %');
        assert.match(lines[1], /^MISSING gone_ms/);
        assert.match(lines[2], /^improved cold_boot_ms.*-25\.0 %/);
        assert.match(lines[3], /^ok same_ms/);
        assert.match(lines[4], /^new fresh_ms/);
    });
});

describe('describeCalibration', () => {
    it('says nothing when the measures have no calibration', () => {
        assert.deepEqual(describeCalibration(three({}, {})), []);
    });

    it('prints both sides and how far the machine moved, or this side alone', () => {
        const both: Pair = { current: measure({}, { cpu_ref_ms: 60 }), reference: measure({}, { cpu_ref_ms: 50 }) };

        assert.deepEqual(describeCalibration([both]), ['calibration cpu_ref_ms: 60 ms (reference side 50 ms, from 50 to 60 ms over the run)']);
        assert.deepEqual(describeCalibration([{ current: both.current, reference: measure({}) }]), ['calibration cpu_ref_ms: 60 ms']);
    });
});

describe('judgePairs', () => {
    it('passes within the tolerance and fails on a regression', () => {
        assert.equal(judgePairs(three({ boot_ms: 100 }, { boot_ms: 109 })).failed, false);
        assert.equal(judgePairs(three({ boot_ms: 100 }, { boot_ms: 120 })).failed, true);
    });

    it('fails with too few pairs, or nothing compared: that is not a pass', () => {
        assert.equal(judgePairs(three({ boot_ms: 100 }, { boot_ms: 100 }).slice(1)).failed, true);
        assert.equal(judgePairs([]).failed, true);
        assert.equal(judgePairs(three({}, { boot_ms: 100 })).failed, true);
        assert.equal(judgePairs(three({ boot_ms: 100 }, {})).failed, true);
    });
});

/**
 * Nights the former gate saw, as recorded by it: the same two commits on the runners GitHub
 * handed out. 2026-12-04 was its reference; 12-05 and 12-06 ran the same commit as each other.
 */
describe('replay of the nights of December 2026', () => {
    const nights = {
        '11-28': { boot_ms: 42.1, cold_boot_ms: 43.6, thumbnail_ms: 1238.1 },
        '11-30': { boot_ms: 57.9, cold_boot_ms: 67.9, thumbnail_ms: 1660.3 },
        '12-04': { boot_ms: 33.4, cold_boot_ms: 36.5, thumbnail_ms: 1321.9 },
        '12-05': { boot_ms: 41.3, cold_boot_ms: 43.5, thumbnail_ms: 1241.1 },
        '12-06': { boot_ms: 53.1, cold_boot_ms: 63.2, thumbnail_ms: 1656.6 },
    };
    const slower = (metrics: Record<string, number>, metric: string, factor: number) => ({ ...metrics, [metric]: metrics[metric as keyof typeof metrics] * factor });

    it('failed 12-06 only because it compared two machines', () => {
        assert.deepEqual(comparePairs(three(nights['12-04'], nights['12-06'])).regressions.map((finding) => finding.metric), ['boot_ms', 'cold_boot_ms', 'thumbnail_ms']);
    });

    it('passes when both sides ran on the same kind of runner', () => {
        assert.equal(judgePairs(three(nights['11-28'], nights['12-05'])).failed, false);
        assert.equal(judgePairs(three(nights['11-30'], nights['12-06'])).failed, false);
    });

    it('still fails a 15 % slowdown of any one metric, on the fast runner and on the slow one', () => {
        for (const night of [nights['12-04'], nights['12-05'], nights['12-06']]) {
            for (const metric of Object.keys(night)) {
                const verdict = judgePairs(three(night, slower(night, metric, 1.15)));

                assert.equal(verdict.failed, true);
                assert.ok(verdict.lines.some((line) => line.startsWith(`REGRESSION ${metric}:`)));
            }
        }
    });
});

describe('a machine that changes speed', () => {
    const at = (boot: number, cpu: number) => measure({ boot_ms: boot }, { cpu_ref_ms: cpu });
    const quiet: Pair = { reference: at(40, 43), current: at(40, 43.5) };
    const disturbed: Pair = { reference: at(40, 43), current: at(80, 60) };

    it('sets aside the pairs measured at two speeds, and judges the others', () => {
        const verdict = judgePairs([quiet, disturbed, quiet, disturbed, quiet]);

        assert.equal(verdict.failed, false);
        assert.ok(verdict.lines.some((line) => line.startsWith('2 pair(s) set aside')));
    });

    it('fails as inconclusive when too few pairs are left', () => {
        const verdict = judgePairs([quiet, disturbed, quiet, disturbed, disturbed]);

        assert.equal(verdict.failed, true);
        assert.match(verdict.lines[0], /^INCONCLUSIVE: 2 usable pair\(s\) of 5/);
    });
});

/**
 * A run on a laptop busy with other work, whose speed moved almost fourfold: every metric looked
 * 30 % faster than a release it barely differs from. Each side is boot, cold boot, thumbnail, cpu.
 */
describe('replay of a run on an overloaded machine', () => {
    const side = ([boot, cold, thumbnail, cpu]: number[]) => measure({ boot_ms: boot, cold_boot_ms: cold, thumbnail_ms: thumbnail }, { cpu_ref_ms: cpu });

    it('is inconclusive, not an improvement', () => {
        const pairs = [
            [[156.8, 220.8, 5192.2, 222.5], [66.6, 92.7, 1669.2, 69.3]],
            [[179.7, 217.5, 5146.6, 161.1], [174, 191.9, 5493.4, 228.9]],
            [[163.5, 183.1, 5286.4, 244.5], [192.1, 203.8, 5309.9, 216.7]],
            [[169.7, 190.6, 5284.7, 173.7], [63.5, 71.4, 1313.5, 63.2]],
        ].map(([reference, current]) => ({ reference: side(reference), current: side(current) }));
        const verdict = judgePairs(pairs);

        assert.equal(verdict.failed, true);
        assert.match(verdict.lines[0], /^INCONCLUSIVE/);
    });
});

/** Pairs made of two different nights on one kind of runner: noisier than two measures of one job. */
describe('replay of uneven pairs', () => {
    const night = (boot: number) => ({ boot_ms: boot });

    it('stays green although one pair alone moves by 20 %', () => {
        const pairs = [[34.4, 35.7], [33.4, 40], [35.7, 36.8], [36.8, 33.4], [40, 34.4]].map(([before, after]) => pair(night(before), night(after)));

        assert.equal(judgePairs(pairs).failed, false);
    });
});

describe('referenceRelease', () => {
    const tags = ['v13.9.0', 'v13.45.3', 'v13.45.10', 'v13.45.2', 'v13.46.0-beta.1', 'nightly', ''];

    it('takes the highest stable release, by version and not by text', () => {
        assert.equal(referenceRelease(tags, () => true), 'v13.45.10');
    });

    it('skips the releases that ship the code under test: on the released branch, the previous one answers', () => {
        assert.equal(referenceRelease(tags, (tag) => tag !== 'v13.45.10'), 'v13.45.3');
    });

    it('answers null when there is nothing to compare with', () => {
        assert.equal(referenceRelease(tags, () => false), null);
        assert.equal(referenceRelease([], () => true), null);
    });
});
