<?php

declare(strict_types=1);

use Mindtwo\Flipbook\WordPress\Attributes;

it('normalises shortcode attributes', function () {
    expect(Attributes::normalize(['id' => '42', 'title' => ' Magazin ', 'download' => 'false', 'class' => 'mt-flipbook--dark my-12']))
        ->toBe(['id' => 42, 'title' => 'Magazin', 'download' => false, 'class' => 'mt-flipbook--dark my-12', 'hash_key' => '']);
});

it('normalises block attributes and leaves className to the block supports', function () {
    expect(Attributes::normalize(['id' => 7, 'download' => true, 'className' => 'alignwide']))
        ->toMatchArray(['id' => 7, 'download' => true, 'class' => '']);
});

it('defaults to download on and rejects unsafe values', function () {
    expect(Attributes::normalize(''))->toMatchArray(['id' => 0, 'download' => true])
        ->and(Attributes::normalize(['id' => -3])['id'])->toBe(0)
        ->and(Attributes::normalize(['class' => '"><script> ok-class'])['class'])->toBe('ok-class')
        ->and(Attributes::normalize(['hash_key' => 'a b"<c'])['hash_key'])->toBe('abc')
        ->and(Attributes::normalize(['download' => 'nein'])['download'])->toBeFalse();
});
