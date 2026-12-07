/**
 * Pure helpers of the performance gates (rules PERF-01 and PERF-07 of the harness).
 *
 * Nothing here touches the site, the network or the disk: the specs and the nightly
 * script feed these functions what they measured, so every decision (what a report
 * says, when a number is a regression) can be tested without a browser or WordPress.
 */

/** What the framework reports about one request (see `RequestDiagnostics` in the framework). */
export type Diagnostics = {
    wordpress_queries: number;
    laravel_queries: number;
    boot_ms: number | null;
    elapsed_ms: number;
};

/** The request header that asks for the report, and the response header that carries it on REST. */
export const DIAGNOSTICS_HEADER = 'X-Pollora-Diagnostics';

/** Absorbs floating point noise, so a change of exactly the tolerance is not a regression. */
const EPSILON = 1e-9;

const COMMENT = /<!-- pollora:diagnostics (\{.*?\}) -->/s;

function isDiagnostics(value: unknown): value is Diagnostics {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const report = value as Record<string, unknown>;

    return Number.isInteger(report.wordpress_queries)
        && Number.isInteger(report.laravel_queries)
        && (report.boot_ms === null || typeof report.boot_ms === 'number')
        && typeof report.elapsed_ms === 'number';
}

/**
 * Read the report out of a response: the header (REST) or, for an HTML page, the trailing
 * comment. The last comment wins: a theme that printed its own would come first.
 *
 * @returns the report, or null when the response carries none (WP_DEBUG off, an older framework)
 */
export function parseDiagnostics(header: string | undefined, body: string): Diagnostics | null {
    const candidates: string[] = [];

    if (header) {
        candidates.push(header);
    }

    const comments = [...body.matchAll(new RegExp(COMMENT, 'gs'))];

    if (comments.length > 0) {
        candidates.push(comments[comments.length - 1][1]);
    }

    for (const candidate of candidates) {
        try {
            const parsed: unknown = JSON.parse(candidate);

            if (isDiagnostics(parsed)) {
                return parsed;
            }
        } catch {
            // Not JSON: try the next source.
        }
    }

    return null;
}

/** A query count, per layer. `null` means "not measured yet". */
export type Budget = { wordpress: number | null; laravel: number | null };

export type Budgets = { pages: Record<string, Budget> };

export type Counts = { wordpress: number; laravel: number };

/**
 * The count of a page: the lowest of several samples.
 *
 * Counts are deterministic, so the samples agree; when they do not, the extra queries
 * come from something that is not the page (a transient expiring, WP-Cron spawning), and
 * the lowest sample is the page's own cost. A regression raises every sample.
 */
export function lowestCounts(samples: Diagnostics[]): Counts {
    if (samples.length === 0) {
        throw new Error('lowestCounts: no sample');
    }

    return {
        wordpress: Math.min(...samples.map((sample) => sample.wordpress_queries)),
        laravel: Math.min(...samples.map((sample) => sample.laravel_queries)),
    };
}

export type BudgetFinding = { page: string; layer: keyof Counts; budget: number; measured: number };

/**
 * Where a page exceeds its budget. The margin is zero: the count is deterministic, and a
 * margin would let queries creep in unseen. Fewer queries than budgeted is not a finding
 * (it is good news: lower the budget with the update mode).
 *
 * A budget of `null` is not measured yet and never fails; `unmeasured()` lists those.
 */
export function overBudget(page: string, budget: Budget, measured: Counts): BudgetFinding[] {
    const findings: BudgetFinding[] = [];

    for (const layer of ['wordpress', 'laravel'] as const) {
        const limit = budget[layer];

        if (limit !== null && measured[layer] > limit) {
            findings.push({ page, layer, budget: limit, measured: measured[layer] });
        }
    }

    return findings;
}

/** Whether a page has any layer without a budget yet. */
export function unmeasured(budget: Budget | undefined): boolean {
    return budget === undefined || budget.wordpress === null || budget.laravel === null;
}

/**
 * The budgets file with the measured counts written in: what the update mode saves.
 * Pages that were not measured keep what they had.
 */
export function withMeasured(budgets: Budgets, measured: Record<string, Counts>): Budgets {
    const pages: Record<string, Budget> = { ...budgets.pages };

    for (const [page, counts] of Object.entries(measured)) {
        pages[page] = { wordpress: counts.wordpress, laravel: counts.laravel };
    }

    return { ...budgets, pages };
}

/** Median of a non-empty list: the middle value, or the mean of the two middle ones. */
export function median(values: number[]): number {
    if (values.length === 0) {
        throw new Error('median: no value');
    }

    const sorted = [...values].sort((a, b) => a - b);
    const middle = Math.floor(sorted.length / 2);

    return sorted.length % 2 === 1 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2;
}

/** The nightly measures, in milliseconds. Each is the median of several runs. */
export type Metrics = Record<string, number>;

/**
 * What one measure writes: the metrics, and how fast the machine was.
 *
 * `calibration` holds fixed pieces of work that do not depend on the framework (see
 * fixtures/perf/calibration.php). It is printed next to the verdict and never fails a metric by
 * itself; `cpu_ref_ms` only decides whether a pair can be used (see `steadyMachine()`).
 */
export type MetricsReport = { measuredAt: string; run: string; metrics: Metrics; calibration?: Metrics };

/**
 * Two measures taken one after the other on the same machine: the framework under test, and
 * the previous release.
 */
export type Pair = { current: MetricsReport; reference: MetricsReport };

/** Below this, one disturbed pair can decide the median. */
export const MINIMUM_PAIRS = 3;

/**
 * How far apart `cpu_ref_ms` may be between the two measures of a pair. Different runners of
 * one kind agreed within 1.5 % over twelve nights, so a wider gap means the machine changed
 * speed between the two measures, and their difference is not the framework's.
 */
export const MAXIMUM_CPU_GAP = 0.1;

/** Whether both measures of a pair ran at the same speed. A pair without calibration is kept. */
export function steadyMachine({ current, reference }: Pair): boolean {
    const [after, before] = [current.calibration?.cpu_ref_ms, reference.calibration?.cpu_ref_ms];

    return after === undefined || before === undefined || Math.abs(after - before) / Math.min(after, before) <= MAXIMUM_CPU_GAP + EPSILON;
}

/** The width of the changes of a night, without the two extremes once there are five of them. */
function spread(changes: number[]): number {
    const sorted = [...changes].sort((a, b) => a - b);
    const kept = sorted.length >= 5 ? sorted.slice(1, -1) : sorted;

    return kept[kept.length - 1] - kept[0];
}

export type MetricFinding = {
    metric: string;
    /** Median of the reference measures */
    reference: number;
    /** Median of the current measures */
    current: number;
    /** Median of the changes of each pair (0.10 = 10 % slower) */
    change: number;
    /** The change of each pair, in measuring order: how noisy the night was */
    changes: number[];
};

export type Comparison = {
    /** Metrics that grew by more than the tolerance */
    regressions: MetricFinding[];
    /** Metrics that shrank by more than the tolerance: worth knowing, never a failure */
    improvements: MetricFinding[];
    /** Metrics within the tolerance */
    steady: MetricFinding[];
    /** Metrics whose pairs disagree too much to say that there is no regression */
    inconclusive: MetricFinding[];
    /** Metrics the reference produced that at least one pair could not compare: a measure was lost */
    missing: string[];
    /** Metrics the reference does not know yet */
    added: string[];
};

/**
 * Compare the framework with the previous release, pair by pair.
 *
 * Each pair ran on one machine, so its change is the framework's and not the machine's. The
 * median of the changes is what is judged: one disturbed pair does not decide, a slower
 * framework is slower in every pair. A median within the tolerance whose pairs spread over more
 * than twice the tolerance proves nothing, and is not reported as steady. A reference of 0 gives
 * no percentage and counts as lost.
 */
export function comparePairs(pairs: Pair[], tolerance = 0.1): Comparison {
    const result: Comparison = { regressions: [], improvements: [], steady: [], inconclusive: [], missing: [], added: [] };
    const known = new Set(pairs.flatMap((pair) => Object.keys(pair.reference.metrics)));

    for (const metric of known) {
        const usable = pairs.filter((pair) => pair.reference.metrics[metric] > 0 && pair.current.metrics[metric] !== undefined);

        if (usable.length < pairs.length) {
            result.missing.push(metric);
            continue;
        }

        const changes = usable.map((pair) => (pair.current.metrics[metric] - pair.reference.metrics[metric]) / pair.reference.metrics[metric]);
        const finding = {
            metric,
            reference: median(usable.map((pair) => pair.reference.metrics[metric])),
            current: median(usable.map((pair) => pair.current.metrics[metric])),
            change: median(changes),
            changes,
        };

        if (finding.change > tolerance + EPSILON) {
            result.regressions.push(finding);
        } else if (spread(changes) > 2 * tolerance + EPSILON) {
            result.inconclusive.push(finding);
        } else if (finding.change < -tolerance - EPSILON) {
            result.improvements.push(finding);
        } else {
            result.steady.push(finding);
        }
    }

    result.added = [...new Set(pairs.flatMap((pair) => Object.keys(pair.current.metrics)))].filter((metric) => ! known.has(metric));

    return result;
}

const percent = (change: number): string => `${change >= 0 ? '+' : ''}${(change * 100).toFixed(1)} %`;

/** A comparison as the lines a CI log shows. */
export function describeComparison(comparison: Comparison, tolerance = 0.1): string[] {
    const measured = (finding: MetricFinding): string => `${finding.metric}: ${finding.reference} ms -> ${finding.current} ms (${percent(finding.change)}; pairs ${finding.changes.map(percent).join(', ')})`;

    return [
        ...comparison.regressions.map((finding) => `REGRESSION ${measured(finding)}, limit +${(tolerance * 100).toFixed(0)} %`),
        ...comparison.inconclusive.map((finding) => `INCONCLUSIVE ${measured(finding)}: the pairs disagree by more than ${(2 * tolerance * 100).toFixed(0)} points`),
        ...comparison.missing.map((metric) => `MISSING ${metric}: not measured on both sides of every pair`),
        ...comparison.improvements.map((finding) => `improved ${measured(finding)}`),
        ...comparison.steady.map((finding) => `ok ${measured(finding)}`),
        ...comparison.added.map((metric) => `new ${metric}: the reference does not measure it`),
    ];
}

/**
 * The calibration of both sides as lines for the CI log: whether the machine held still while the
 * pairs were measured.
 */
export function describeCalibration(pairs: Pair[]): string[] {
    const names = [...new Set(pairs.flatMap((pair) => Object.keys(pair.current.calibration ?? {})))];

    return names.map((name) => {
        const values = (side: keyof Pair): number[] => pairs.flatMap((pair) => pair[side].calibration?.[name] ?? []);
        const [current, reference] = [values('current'), values('reference')];

        if (reference.length === 0) {
            return `calibration ${name}: ${median(current)} ms`;
        }

        return `calibration ${name}: ${median(current)} ms (reference side ${median(reference)} ms, from ${Math.min(...current, ...reference)} to ${Math.max(...current, ...reference)} ms over the run)`;
    });
}

/** The verdict of a nightly run: what to print and whether the job fails. */
export type Verdict = { failed: boolean; lines: string[] };

/**
 * Judge the pairs of a run. A regression, a lost metric, or a night that cannot tell fails:
 * too few pairs on a steady machine, or pairs that disagree. Nothing is kept from one night to
 * the next, so such a failure does not outlive its night.
 */
export function judgePairs(pairs: Pair[], tolerance = 0.1): Verdict {
    const kept = pairs.filter(steadyMachine);
    const dropped = pairs.length - kept.length;
    const note = dropped > 0 ? [`${dropped} pair(s) set aside: cpu_ref_ms moved by more than ${(MAXIMUM_CPU_GAP * 100).toFixed(0)} % between their two measures`] : [];

    if (kept.length < MINIMUM_PAIRS) {
        return { failed: true, lines: [`INCONCLUSIVE: ${kept.length} usable pair(s) of ${pairs.length}, at least ${MINIMUM_PAIRS} are needed.`, ...note, ...describeCalibration(pairs)] };
    }

    const comparison = comparePairs(kept, tolerance);
    const compared = comparison.regressions.length + comparison.improvements.length + comparison.steady.length + comparison.inconclusive.length;

    return {
        failed: comparison.regressions.length > 0 || comparison.inconclusive.length > 0 || comparison.missing.length > 0 || compared === 0,
        lines: [`${kept.length} pairs, each on this machine`, ...note, ...describeComparison(comparison, tolerance), ...describeCalibration(pairs)],
    };
}

/**
 * The release to compare with: the highest stable tag whose shipped code is not the one under
 * test. On the nightly, which runs the released branch, that is the previous release.
 *
 * @param tags    every tag of the repository, in any order
 * @param differs whether the shipped code of a tag differs from the code under test
 */
export function referenceRelease(tags: string[], differs: (tag: string) => boolean): string | null {
    const stable = tags.filter((tag) => /^v\d+\.\d+\.\d+$/.test(tag));

    stable.sort((a, b) => b.localeCompare(a, 'en', { numeric: true }));

    return stable.find(differs) ?? null;
}
