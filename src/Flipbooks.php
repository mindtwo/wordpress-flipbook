<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

use Mindtwo\Flipbook\Builder;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Options;
use Throwable;

/**
 * Storage, status and conversion of the flipbooks.
 *
 *   wp-content/uploads/flipbooks/{attachment-id}/{build}/flipbook.json
 *   wp-content/uploads/flipbooks/{attachment-id}/{build}/pages/…
 *
 * A new build only becomes active once it is complete; the previous edition stays online until then.
 * Afterwards the previous build is kept until the next switch, so pages from a full-page cache that
 * still point at it keep working.
 */
final class Flipbooks
{
    public const HOOK = 'mindtwo_flipbook_generate';

    public const GROUP = 'mindtwo-flipbook';

    /** Seconds without progress after which a pending conversion counts as abandoned. */
    public const STALE_AFTER = 900;

    public static function options(): Options
    {
        /** @var array<string, mixed> $config */
        $config = (array) apply_filters('mindtwo_flipbook_options', [
            'widths' => [800, 1600],
            'format' => 'webp',
            'quality' => 80,
            'max_pages' => 400,
        ]);

        return Options::fromArray($config);
    }

    public static function isPdf(int $id): bool
    {
        return get_post_type($id) === 'attachment' && get_post_mime_type($id) === 'application/pdf';
    }

    public static function status(int $id): Status
    {
        return Status::fromArray(get_post_meta($id, Status::META_KEY, true));
    }

    /**
     * @param  array<string, scalar|null>  $changes
     */
    public static function writeStatus(int $id, array $changes): Status
    {
        $status = self::status($id)->with($changes + ['updated' => time()]);
        update_post_meta($id, Status::META_KEY, $status->toArray());

        return $status;
    }

    /**
     * Changes whenever the file is replaced. Uses the path relative to the uploads directory, so
     * deploys into a new release directory or moving the site keep every flipbook current.
     */
    public static function fingerprint(int $id): string
    {
        $file = (string) get_attached_file($id);
        $relative = (string) get_post_meta($id, '_wp_attached_file', true);

        return substr(md5($id.'|'.$relative.'|'.(string) @filesize($file).'|'.(string) @filemtime($file)), 0, 10);
    }

    /**
     * The attachment title as entered, read on every render so renaming takes effect at once.
     * get_the_title() is not used: it returns texturised HTML entities, which would be escaped twice.
     */
    public static function title(int $id): string
    {
        $title = get_post_field('post_title', $id, 'raw');
        $title = is_string($title) ? trim($title) : '';

        return $title !== '' ? $title : pathinfo((string) get_attached_file($id), PATHINFO_FILENAME);
    }

    public static function directory(int $id): string
    {
        return trailingslashit(wp_upload_dir()['basedir']).'flipbooks/'.$id;
    }

    public static function url(int $id): string
    {
        return trailingslashit(wp_upload_dir()['baseurl']).'flipbooks/'.$id;
    }

    /**
     * Has the current file already been queued or converted? An abandoned conversion does not
     * count, so it is started again.
     */
    public static function isCurrent(int $id): bool
    {
        $status = self::status($id);

        return $status->version === self::fingerprint($id) && ! $status->isStale(time(), self::staleAfter());
    }

    public static function staleAfter(): int
    {
        return max(60, (int) apply_filters('mindtwo_flipbook_stale_after', self::STALE_AFTER));
    }

    /**
     * Is the given conversion still the one the status expects? Outdated runs must not write.
     * Reads the stored status every time, the answer changes while a conversion runs.
     *
     * @phpstan-impure
     */
    public static function expects(int $id, string $version): bool
    {
        return self::status($id)->version === $version && self::fingerprint($id) === $version;
    }

    /** Queues a conversion unless the current file is already queued or converted. */
    public static function queue(int $id, bool $force = false): void
    {
        if (! self::isPdf($id)) {
            return;
        }

        $fingerprint = self::fingerprint($id);

        if (! $force && self::isCurrent($id)) {
            return;
        }

        self::writeStatus($id, [
            'state' => Status::QUEUED,
            'version' => $fingerprint,
            'progress' => 0,
            'total' => null,
            'error' => null,
        ]);

        $args = [$id, $fingerprint];

        if (function_exists('as_enqueue_async_action') && function_exists('as_has_scheduled_action')) {
            // Not the "unique" flag: it compares hook and group only, so it would drop the
            // conversions of all other PDFs. The arguments identify the file version.
            if (! as_has_scheduled_action(self::HOOK, $args, self::GROUP)) {
                as_enqueue_async_action(self::HOOK, $args, self::GROUP);
            }

            return;
        }

        wp_schedule_single_event(time(), self::HOOK, $args);
        spawn_cron();
    }

    /** Runs a queued conversion (WP-Cron or Action Scheduler). */
    public static function generate(int $id, string $version): void
    {
        if (! self::isPdf($id) || ! self::expects($id, $version)) {
            return; // deleted or replaced again in the meantime
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $build = $version.'-'.strtolower(wp_generate_password(6, false));
        $target = self::directory($id).'/'.$build;
        $pdf = (string) get_attached_file($id);

        try {
            self::writeStatus($id, ['state' => Status::PROCESSING, 'progress' => 0]);

            $manifest = (new Builder(self::options()))->build($pdf, $target, self::title($id), static function (int $done, int $total) use ($id, $version): void {
                if (self::expects($id, $version)) {
                    self::writeStatus($id, ['progress' => $done, 'total' => $total]);
                }
            });

            // Checked again right before switching, so an older run never replaces a newer edition.
            if (! self::expects($id, $version)) {
                Builder::deleteDirectory($target);

                return;
            }

            $previous = self::status($id)->active;

            self::writeStatus($id, [
                'state' => Status::READY,
                'active' => $build,
                'pages' => $manifest->pageCount(),
                'tagged' => $manifest->tagged,
                'error' => null,
            ]);
            self::prune($id, [$build, $previous]);

            /** Fires after a new build became active, e.g. to purge cached pages. */
            do_action('mindtwo_flipbook_published', $id, $build);
        } catch (Throwable $e) {
            Builder::deleteDirectory($target);

            if (self::expects($id, $version)) {
                self::writeStatus($id, ['state' => Status::FAILED, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * The active (complete) build.
     *
     * @return array{url: string, manifest: Manifest}|null
     */
    public static function published(int $id): ?array
    {
        $build = self::status($id)->active;

        if ($build === null) {
            return null;
        }

        $file = self::directory($id).'/'.$build.'/'.Manifest::FILENAME;
        $manifest = is_readable($file) ? Manifest::fromJson((string) file_get_contents($file)) : null;

        return $manifest ? ['url' => self::url($id).'/'.$build.'/'.Manifest::FILENAME, 'manifest' => $manifest] : null;
    }

    public static function delete(int $id): void
    {
        Builder::deleteDirectory(self::directory($id));
        delete_post_meta($id, Status::META_KEY);
    }

    /**
     * Removes every build except the given ones.
     *
     * @param  list<string|null>  $keep
     */
    private static function prune(int $id, array $keep): void
    {
        foreach (glob(self::directory($id).'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (! in_array(basename($dir), $keep, true)) {
                Builder::deleteDirectory($dir);
            }
        }
    }
}
