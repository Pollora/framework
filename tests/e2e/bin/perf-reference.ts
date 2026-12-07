/**
 * Print the release the nightly performance gate (PERF-07) compares with.
 *
 *   node bin/perf-reference.ts [<framework checkout>]
 *
 * The checkout needs its tags (fetch-depth: 0). PERF07_REFERENCE names another tag or commit:
 * the way to accept a slowdown on purpose. The choice is `referenceRelease()`, tested in
 * support/perf.test.ts.
 */
import { execFileSync, spawnSync } from 'node:child_process';
import { referenceRelease } from '../support/perf.ts';

const checkout = process.argv[2] ?? '../..';
// What Composer installs and a request runs: a release that touched none of it is the same code.
const shipped = ['src', 'config', 'resources', 'patches', 'composer.json'];
const git = (...args: string[]): string => execFileSync('git', ['-C', checkout, ...args], { encoding: 'utf8' }).trim();

const differs = (tag: string): boolean => {
    const { status } = spawnSync('git', ['-C', checkout, 'diff', '--quiet', tag, 'HEAD', '--', ...shipped]);

    if (status !== 0 && status !== 1) {
        throw new Error(`git diff against ${tag} failed`);
    }

    return status === 1;
};

const chosen = process.env.PERF07_REFERENCE || referenceRelease(git('tag', '--list').split('\n'), differs);

if (! chosen) {
    console.error('No release to compare with: does the checkout have its tags?');
    process.exit(1);
}

console.log(chosen);
