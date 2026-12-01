<?php

declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mindtwo\Flipbook\WordPress\Flipbooks;
use Mindtwo\Flipbook\WordPress\Status;
use Mindtwo\Flipbook\WordPress\Tests\FakeWordPress;

beforeEach(function () {
    Monkey\setUp();
    $this->wp = new FakeWordPress;
    $this->wp->attach(1, __DIR__.'/../fixtures/sample.pdf');
});

afterEach(function () {
    $this->wp->cleanUp();
    Monkey\tearDown();
});

it('fingerprints the file independently of the absolute uploads path', function () {
    $before = Flipbooks::fingerprint(1);

    // A deploy into a new release directory: same relative path, same file.
    rename($this->wp->uploads, $this->wp->uploads.'-release-2');
    $this->wp->uploads .= '-release-2';

    expect(Flipbooks::fingerprint(1))->toBe($before);

    file_put_contents($this->wp->uploads.'/2026/12/sample.pdf', 'new edition', FILE_APPEND);
    clearstatcache();

    expect(Flipbooks::fingerprint(1))->not->toBe($before);
});

it('queues every pdf as its own action scheduler job with a run token', function () {
    $this->wp->attach(2, __DIR__.'/../fixtures/sample.pdf', '2026/12/other.pdf');

    Flipbooks::queue(1);
    Flipbooks::queue(2);

    expect($this->wp->jobs)->toHaveCount(2)
        ->and($this->wp->jobs[0])->toBe([Flipbooks::HOOK, [1, Flipbooks::fingerprint(1), $this->wp->status(1)->run], Flipbooks::GROUP])
        ->and($this->wp->jobs[1][1][0])->toBe(2)
        ->and($this->wp->status(1)->state)->toBe(Status::QUEUED)
        ->and($this->wp->status(1)->attempts)->toBe(1);
});

it('uses wp-cron when action scheduler is switched off, without spawning it', function () {
    Filters\expectApplied('mindtwo_flipbook_use_action_scheduler')->once()->andReturn(false);
    Functions\expect('wp_schedule_single_event')->once()->andReturnUsing(function (int $time, string $hook, array $args): bool {
        expect($hook)->toBe(Flipbooks::HOOK)
            ->and($args)->toBe([1, Flipbooks::fingerprint(1), $this->wp->status(1)->run]);

        return true;
    });

    Flipbooks::queue(1);

    expect($this->wp->jobs)->toBe([]);
});

it('queues a current file only when forced, as a new run', function () {
    Flipbooks::queue(1);
    $first = $this->wp->status(1)->run;

    Flipbooks::queue(1);
    expect($this->wp->jobs)->toHaveCount(1);

    Flipbooks::queue(1, true);
    expect($this->wp->jobs)->toHaveCount(2)
        ->and($this->wp->status(1)->run)->not->toBe($first)
        ->and($this->wp->jobs[1][1][2])->toBe($this->wp->status(1)->run);
});

it('lets a queued job wait behind others, but queues a lost one again', function () {
    Flipbooks::queue(1);
    $waiting = $this->wp->status(1)->toArray();
    $this->wp->setStatus(1, ['updated' => time() - 3600] + $waiting);

    Flipbooks::queue(1);

    expect($this->wp->jobs)->toHaveCount(1)
        ->and($this->wp->status(1)->run)->toBe($waiting['run'])
        ->and($this->wp->status(1)->attempts)->toBe(1)
        ->and(Flipbooks::isCurrent(1))->toBeTrue();

    $this->wp->jobs = []; // the job got lost, e.g. the plugin was deactivated
    $this->wp->setStatus(1, ['updated' => time() - 3600] + $waiting);

    Flipbooks::queue(1);

    expect($this->wp->jobs)->toHaveCount(1)
        ->and($this->wp->status(1)->run)->not->toBe($waiting['run'])
        ->and($this->wp->status(1)->attempts)->toBe(2);
});

it('converts a ready flipbook again when its files are gone', function () {
    $this->wp->setStatus(1, ['state' => Status::READY, 'version' => Flipbooks::fingerprint(1), 'run' => 'r1', 'active' => 'gone']);
    expect(Flipbooks::isCurrent(1))->toBeFalse();

    mkdir(Flipbooks::directory(1).'/gone', 0775, true);
    file_put_contents(Flipbooks::directory(1).'/gone/flipbook.json', '{}');
    expect(Flipbooks::isCurrent(1))->toBeTrue();
});

it('restarts an abandoned conversion until three attempts, then fails with a hint', function () {
    $abandoned = ['state' => Status::PROCESSING, 'version' => Flipbooks::fingerprint(1), 'run' => 'old', 'updated' => time() - 3600];

    $this->wp->setStatus(1, $abandoned + ['attempts' => 2]);
    Flipbooks::queue(1);

    expect($this->wp->status(1)->state)->toBe(Status::QUEUED)
        ->and($this->wp->status(1)->attempts)->toBe(3);

    $this->wp->setStatus(1, $abandoned + ['attempts' => 3]);
    Flipbooks::queue(1);

    expect($this->wp->status(1)->state)->toBe(Status::FAILED)
        ->and($this->wp->status(1)->run)->toBeNull()
        ->and($this->wp->status(1)->error)->toContain('interrupted 3 times')
        ->and($this->wp->jobs)->toHaveCount(1);

    Flipbooks::queue(1, true);

    expect($this->wp->status(1)->state)->toBe(Status::QUEUED)
        ->and($this->wp->status(1)->attempts)->toBe(1);
});

it('lets a superseded or already started job return without work', function () {
    Flipbooks::queue(1);
    [, [$id, $version, $run]] = $this->wp->jobs[0];

    Flipbooks::queue(1, true); // supersedes $run
    $status = $this->wp->status(1)->toArray();
    Flipbooks::generate($id, $version, $run);

    $this->wp->setStatus(1, ['state' => Status::READY] + $this->wp->status(1)->toArray());
    Flipbooks::generate($id, $version, $this->wp->status(1)->run ?? '');

    expect($this->wp->status(1)->toArray())->toBe(['state' => Status::READY] + $status)
        ->and(is_dir(Flipbooks::directory(1)))->toBeFalse();
});

it('marks a failed conversion and removes its build', function () {
    file_put_contents($this->wp->uploads.'/2026/12/sample.pdf', 'no pdf');
    Flipbooks::queue(1);
    Flipbooks::generate(...$this->wp->jobs[0][1]);

    expect($this->wp->status(1)->state)->toBe(Status::FAILED)
        ->and($this->wp->status(1)->error)->not->toBeNull()
        ->and(glob(Flipbooks::directory(1).'/*'))->toBe([]);
});

it('uses the raw attachment title and falls back to the file name', function () {
    $this->wp->titles[1] = 'Preise & Konditionen – 2026';
    expect(Flipbooks::title(1))->toBe('Preise & Konditionen – 2026');

    $this->wp->titles[1] = '';
    expect(Flipbooks::title(1))->toBe('sample');
});
