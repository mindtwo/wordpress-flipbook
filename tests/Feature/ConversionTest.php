<?php

declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Poppler;
use Mindtwo\Flipbook\WordPress\Flipbooks;
use Mindtwo\Flipbook\WordPress\Status;
use Mindtwo\Flipbook\WordPress\Tests\FakeWordPress;

beforeEach(function () {
    if (! (new Poppler)->available()) {
        $this->markTestSkipped('poppler-utils are not installed.');
    }

    Monkey\setUp();
    Filters\expectApplied('mindtwo_flipbook_options')->zeroOrMoreTimes()->andReturn(['widths' => [200]]);
    $this->wp = new FakeWordPress;
    $this->wp->attach(1, __DIR__.'/../fixtures/sample.pdf');
});

afterEach(function () {
    $this->wp?->cleanUp();
    Monkey\tearDown();
});

it('switches to the new build, keeps the previous one and announces the switch', function () {
    foreach (['older', 'previous'] as $build) {
        mkdir(Flipbooks::directory(1).'/'.$build, 0775, true);
    }
    $this->wp->setStatus(1, ['state' => Status::READY, 'version' => 'outdated', 'active' => 'previous']);

    Flipbooks::queue(1);
    [$id, $version, $run] = $this->wp->jobs[0][1];
    Actions\expectDone('mindtwo_flipbook_published')->once()->with(1, "{$version}-{$run}");

    Flipbooks::generate($id, $version, $run);

    $status = $this->wp->status(1);
    $builds = array_map('basename', glob(Flipbooks::directory(1).'/*') ?: []);
    sort($builds);

    expect($status->state)->toBe(Status::READY)
        ->and($status->active)->toBe("{$version}-{$run}")
        ->and($status->pages)->toBe(3)
        ->and($builds)->toBe(["{$version}-{$run}", 'previous'])
        ->and(Flipbooks::published(1)['manifest'] ?? null)->toBeInstanceOf(Manifest::class)
        ->and(Flipbooks::published(1)['url'] ?? null)->toBe("https://example.test/app/uploads/flipbooks/1/{$version}-{$run}/flipbook.json");
});

it('stops a run that was superseded while converting', function () {
    Flipbooks::queue(1);
    [$id, $version, $run] = $this->wp->jobs[0][1];

    $reads = 0;
    $this->wp->onFreshRead = function () use (&$reads): void {
        if (++$reads === 2) { // first page done: a newer run takes over
            $this->wp->setStatus(1, ['run' => 'newer'] + $this->wp->status(1)->toArray());
        }
    };

    Flipbooks::generate($id, $version, $run);

    // Reads: start, first page, failure handling. Pages 2 and 3 were never rendered.
    expect($reads)->toBe(3)
        ->and($this->wp->status(1)->state)->toBe(Status::PROCESSING)
        ->and($this->wp->status(1)->run)->toBe('newer')
        ->and($this->wp->status(1)->progress)->toBe(0)
        ->and($this->wp->status(1)->active)->toBeNull()
        ->and(glob(Flipbooks::directory(1).'/*') ?: [])->toBe([]);
});
