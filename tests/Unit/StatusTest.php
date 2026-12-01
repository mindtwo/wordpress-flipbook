<?php

declare(strict_types=1);

use Mindtwo\Flipbook\WordPress\Status;

it('reads stored meta defensively', function () {
    expect(Status::fromArray('broken')->state)->toBeNull()
        ->and(Status::fromArray(['state' => 'ready', 'pages' => '36', 'tagged' => 0])->pages)->toBe(36)
        ->and(Status::fromArray(['tagged' => 0])->tagged)->toBeFalse()
        ->and(Status::fromArray([])->tagged)->toBeNull()
        ->and(Status::fromArray(['attempts' => '2'])->attempts)->toBe(2)
        ->and(Status::fromArray([])->attempts)->toBe(0);
});

it('round-trips and merges changes', function () {
    $status = Status::fromArray(['state' => 'queued', 'version' => 'abc', 'run' => 'r1', 'active' => 'old-1'])
        ->with(['state' => 'ready', 'active' => 'abc-r1', 'pages' => 3]);

    expect($status->toArray())->toMatchArray(['state' => 'ready', 'version' => 'abc', 'run' => 'r1', 'active' => 'abc-r1', 'pages' => 3]);
});

it('knows pending and outdated states', function () {
    expect(Status::fromArray(['state' => 'processing'])->isPending())->toBeTrue()
        ->and(Status::fromArray(['state' => 'ready'])->isPending())->toBeFalse()
        ->and(Status::fromArray(['state' => 'ready', 'version' => 'a'])->isOutdated('b'))->toBeTrue()
        ->and(Status::fromArray(['state' => 'ready', 'version' => 'a'])->isOutdated('a'))->toBeFalse();
});

it('treats a pending conversion without progress as abandoned', function () {
    $now = 1_800_000_000;

    expect(Status::fromArray(['state' => 'processing', 'updated' => $now - 60])->isStale($now, 900))->toBeFalse()
        ->and(Status::fromArray(['state' => 'processing', 'updated' => $now - 901])->isStale($now, 900))->toBeTrue()
        ->and(Status::fromArray(['state' => 'queued'])->isStale($now, 900))->toBeTrue()
        ->and(Status::fromArray(['state' => 'ready', 'updated' => $now - 99999])->isStale($now, 900))->toBeFalse()
        ->and(Status::fromArray(['state' => 'failed'])->isStale($now, 900))->toBeFalse();
});
