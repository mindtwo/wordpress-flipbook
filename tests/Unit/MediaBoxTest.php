<?php

declare(strict_types=1);

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Mindtwo\Flipbook\WordPress\MediaBox;
use Mindtwo\Flipbook\WordPress\Tests\FakeWordPress;

beforeEach(function () {
    Monkey\setUp();
    $this->wp = new FakeWordPress;
    $this->wp->attach(7, __DIR__.'/../fixtures/sample.pdf');

    Functions\when('wp_unslash')->returnArg();
    Functions\when('sanitize_text_field')->returnArg();
    Functions\when('wp_verify_nonce')->justReturn(1);
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('add_query_arg')->alias(fn (string $key, string $value, string $url): string => "{$url}&{$key}={$value}");
    $_POST['mindtwo_flipbook_replace'] = 'nonce';
});

afterEach(function () {
    unset($_POST['mindtwo_flipbook_replace'], $_FILES['mindtwo_flipbook_file']);
    $this->wp->cleanUp();
    Monkey\tearDown();
});

it('reports a failed replacement after the redirect', function (int $error, string $reason) {
    $_FILES['mindtwo_flipbook_file'] = ['error' => $error, 'tmp_name' => '/tmp/not-uploaded', 'name' => 'new.pdf'];
    $location = null;
    Filters\expectAdded('redirect_post_location')->once()->whenHappen(function (callable $callback) use (&$location): void {
        $location = $callback('post.php?post=7&action=edit');
    });

    (new MediaBox)->save(7);

    expect($location)->toBe("post.php?post=7&action=edit&mindtwo-flipbook-error={$reason}")
        ->and($this->wp->jobs)->toBe([]);
})->with([
    'above upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, 'size'],
    'above MAX_FILE_SIZE' => [UPLOAD_ERR_FORM_SIZE, 'size'],
    'partial upload' => [UPLOAD_ERR_PARTIAL, 'upload'],
    'not an uploaded file' => [UPLOAD_ERR_OK, 'upload'],
]);

it('does nothing when no file was chosen', function () {
    $_FILES['mindtwo_flipbook_file'] = ['error' => UPLOAD_ERR_NO_FILE, 'tmp_name' => '', 'name' => ''];
    Filters\expectAdded('redirect_post_location')->never();

    (new MediaBox)->save(7);

    expect($this->wp->jobs)->toBe([]);
});
