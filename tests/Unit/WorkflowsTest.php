<?php

declare(strict_types=1);

/**
 * A job may run on a self-hosted runner, which costs no Actions minutes, but only for this repository's own
 * events: a fork's pull request stays on GitHub's runners, because a self-hosted runner would run its code.
 * The opt-in is the RUNS_ON variable, and leaving it unset must keep the job on GitHub's runners, so a
 * required check reports either way.
 */
it('lets a job on to a self-hosted runner only behind the fork guard', function (): void {
    $root = dirname(__DIR__, 2);
    $files = glob($root.'/.github/workflows/*.yml') ?: [];

    expect(count($files))->toBeGreaterThanOrEqual(2);

    $forkGuard = 'github.event.pull_request.head.repo.full_name == github.repository';
    $jobs = 0;

    foreach ($files as $file) {
        $name = basename($file);
        $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
        $runsOn = 0;

        foreach ($lines as $number => $line) {
            if (! preg_match('/^\s+runs-on:\s*(.+)$/', $line, $match)) {
                continue;
            }

            $runsOn++;
            $where = $name.':'.($number + 1);

            if (str_contains($match[1], 'vars.RUNS_ON')) {
                expect(str_contains($match[1], $forkGuard))->toBeTrue($where.' reads RUNS_ON without the fork guard')
                    ->and(str_contains($match[1], "'ubuntu-latest'"))->toBeTrue($where.' has no GitHub-hosted fallback');
            } else {
                expect(str_contains($match[1], 'self-hosted'))->toBeFalse($where.' names a runner with no fork guard');
            }
        }

        // A workflow that reads the variable on any other line would escape the check above.
        foreach ($lines as $number => $line) {
            if (str_contains($line, 'vars.RUNS_ON')) {
                expect((bool) preg_match('/^\s+runs-on:/', $line))
                    ->toBeTrue($name.':'.($number + 1).' reads RUNS_ON outside runs-on');
            }
        }

        $text = (string) file_get_contents($file);

        expect($runsOn)->toBeGreaterThanOrEqual(1, $name)
            ->and(substr_count($text, 'timeout-minutes:'))->toBe($runsOn, $name);

        $jobs += $runsOn;
    }

    expect($jobs)->toBeGreaterThanOrEqual(2);
});
