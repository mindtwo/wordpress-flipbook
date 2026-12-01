<?php

declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mindtwo\Flipbook\WordPress\Flipbooks;
use Mindtwo\Flipbook\WordPress\Plugin;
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

it('removes what it created on uninstall and keeps the pdfs', function () {
    mkdir($this->wp->uploads.'/flipbooks/1/abc-run', 0775, true);
    mkdir($this->wp->uploads.'/flipbook-assets/0123456789', 0775, true);
    Functions\expect('wp_unschedule_hook')->once()->with(Flipbooks::HOOK);
    Functions\expect('delete_post_meta_by_key')->once()->with(Status::META_KEY);

    Plugin::uninstall();

    expect(is_dir($this->wp->uploads.'/flipbooks'))->toBeFalse()
        ->and(is_dir($this->wp->uploads.'/flipbook-assets'))->toBeFalse()
        ->and(is_file($this->wp->uploads.'/2026/12/sample.pdf'))->toBeTrue();
});
