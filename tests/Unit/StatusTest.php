<?php

declare(strict_types=1);

use Mindtwo\Flipbook\WordPress\Status;

it('reads stored meta defensively', function () {
    expect(Status::fromArray('broken')->state)->toBeNull()
        ->and(Status::fromArray(['state' => 'ready', 'pages' => '36', 'tagged' => 0])->pages)->toBe(36)
        ->and(Status::fromArray(['tagged' => 0])->tagged)->toBeFalse()
        ->and(Status::fromArray([])->tagged)->toBeNull();
});

it('round-trips and merges changes', function () {
    $status = Status::fromArray(['state' => 'queued', 'version' => 'abc', 'active' => 'old-1'])
        ->with(['state' => 'ready', 'active' => 'abc-2', 'pages' => 3]);

    expect($status->toArray())->toMatchArray(['state' => 'ready', 'version' => 'abc', 'active' => 'abc-2', 'pages' => 3]);
});

it('knows pending and outdated states', function () {
    expect(Status::fromArray(['state' => 'processing'])->isPending())->toBeTrue()
        ->and(Status::fromArray(['state' => 'ready'])->isPending())->toBeFalse()
        ->and(Status::fromArray(['state' => 'ready', 'version' => 'a'])->isOutdated('b'))->toBeTrue()
        ->and(Status::fromArray(['state' => 'ready', 'version' => 'a'])->isOutdated('a'))->toBeFalse();
});
