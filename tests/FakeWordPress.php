<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress\Tests;

use Brain\Monkey\Functions;
use Closure;
use Mindtwo\Flipbook\Builder;
use Mindtwo\Flipbook\WordPress\Status;

/**
 * Just enough WordPress for the conversion logic: PDF attachments with post meta in memory and an
 * uploads directory in a temporary folder. Brain Monkey must be set up before.
 */
final class FakeWordPress
{
    public string $uploads;

    /** @var array<int, array<string, mixed>> */
    public array $meta = [];

    /** @var array<int, string> */
    public array $titles = [];

    /** @var list<list<mixed>> arguments of every as_enqueue_async_action() call */
    public array $jobs = [];

    /** Runs on every status read past the object cache, i.e. in Flipbooks::expects(). */
    public ?Closure $onFreshRead = null;

    public function __construct()
    {
        $this->uploads = sys_get_temp_dir().'/mt-flipbook-wp-'.bin2hex(random_bytes(4));
        mkdir($this->uploads, 0775, true);

        Functions\stubTranslationFunctions();
        Functions\when('get_post_type')->justReturn('attachment');
        Functions\when('get_post_mime_type')->justReturn('application/pdf');
        Functions\when('get_post_meta')->alias(fn (int $id, string $key): mixed => $this->meta[$id][$key] ?? '');
        Functions\when('update_post_meta')->alias(function (int $id, string $key, mixed $value): bool {
            $this->meta[$id][$key] = $value;

            return true;
        });
        Functions\when('get_post_field')->alias(fn (string $field, int $id): string => $this->titles[$id] ?? '');
        Functions\when('get_attached_file')->alias(fn (int $id): string => $this->uploads.'/'.($this->meta[$id]['_wp_attached_file'] ?? ''));
        Functions\when('wp_upload_dir')->alias(fn (): array => ['basedir' => $this->uploads, 'baseurl' => 'https://example.test/app/uploads']);
        Functions\when('wp_generate_password')->alias(fn (int $length): string => substr(bin2hex(random_bytes($length)), 0, $length));
        Functions\when('wp_cache_delete')->alias(function (): bool {
            if ($this->onFreshRead !== null) {
                ($this->onFreshRead)();
            }

            return true;
        });
        Functions\when('as_enqueue_async_action')->alias(function (mixed ...$arguments): int {
            $this->jobs[] = $arguments;

            return count($this->jobs);
        });
        Functions\when('as_has_scheduled_action')->alias(fn (string $hook, array $args): bool => in_array($args, array_column($this->jobs, 1), true));
        Functions\when('wp_next_scheduled')->justReturn(false);
    }

    /** Adds a PDF attachment; the file is copied into the uploads directory. */
    public function attach(int $id, string $pdf, string $relative = '2026/12/sample.pdf', string $title = 'Sample'): void
    {
        $file = $this->uploads.'/'.$relative;

        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }

        copy($pdf, $file);

        $this->meta[$id]['_wp_attached_file'] = $relative;
        $this->titles[$id] = $title;
    }

    public function status(int $id): Status
    {
        return Status::fromArray($this->meta[$id][Status::META_KEY] ?? null);
    }

    /**
     * @param  array<string, scalar|null>  $data
     */
    public function setStatus(int $id, array $data): void
    {
        $this->meta[$id][Status::META_KEY] = $data;
    }

    public function cleanUp(): void
    {
        Builder::deleteDirectory($this->uploads);
    }
}
