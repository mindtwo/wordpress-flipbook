<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

use Mindtwo\Flipbook\Builder;
use Mindtwo\Flipbook\Manifest;
use Mindtwo\Flipbook\Options;
use RuntimeException;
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

    /** Runs per file version; an abandoned conversion is restarted until this limit. */
    public const MAX_ATTEMPTS = 3;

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
     * count, nor does a ready one whose files are gone (database copied without the uploads,
     * restored backup), so both are started again.
     */
    public static function isCurrent(int $id): bool
    {
        $status = self::status($id);

        if ($status->version !== self::fingerprint($id) || $status->isStale(time(), self::staleAfter())) {
            return false;
        }

        return $status->state !== Status::READY || is_readable(self::directory($id).'/'.$status->active.'/'.Manifest::FILENAME);
    }

    public static function staleAfter(): int
    {
        return max(60, (int) apply_filters('mindtwo_flipbook_stale_after', self::STALE_AFTER));
    }

    /**
     * Is the given run still the one the status expects? Every queue() starts a new run, so older
     * runs and runs for a replaced file must not write. Reads the stored status every time, past
     * the object cache: the answer changes while a conversion runs.
     *
     * @phpstan-impure
     */
    public static function expects(int $id, string $version, string $run): bool
    {
        wp_cache_delete($id, 'post_meta');
        $status = self::status($id);

        return $status->run === $run && $status->version === $version && self::fingerprint($id) === $version;
    }

    /**
     * Queues a conversion unless the current file is already queued or converted. Every queued
     * conversion is a new run that supersedes all earlier runs of the PDF: they stop at their
     * next page, or return without work if they have not started yet.
     */
    public static function queue(int $id, bool $force = false): void
    {
        if (! self::isPdf($id)) {
            return;
        }

        $fingerprint = self::fingerprint($id);

        if (! $force && self::isCurrent($id)) {
            return;
        }

        $status = self::status($id);

        // Queued long ago, but the job still waits, e.g. behind other conversions in Action
        // Scheduler: keep its place in the queue and look again after another staleAfter().
        if (! $force && $status->state === Status::QUEUED && $status->version === $fingerprint && $status->run !== null && self::isScheduled([$id, $fingerprint, $status->run])) {
            self::writeStatus($id, []);

            return;
        }

        // Pending for the same file, but abandoned: the request was killed, e.g. by a time limit.
        $attempts = ! $force && $status->isPending() && $status->version === $fingerprint ? $status->attempts + 1 : 1;

        if ($attempts > self::MAX_ATTEMPTS) {
            self::writeStatus($id, ['state' => Status::FAILED, 'run' => null, 'error' => sprintf(
                /* translators: %d: number of attempts */
                __('The conversion was interrupted %d times, probably by a time limit of the server. Raise the time limit or split the PDF, then click "Regenerate".', 'mindtwo-flipbook'),
                self::MAX_ATTEMPTS,
            )]);

            return;
        }

        $run = strtolower(wp_generate_password(8, false));

        self::writeStatus($id, [
            'state' => Status::QUEUED,
            'version' => $fingerprint,
            'run' => $run,
            'attempts' => $attempts,
            'progress' => 0,
            'total' => null,
            'error' => null,
        ]);

        $args = [$id, $fingerprint, $run];

        // Action Scheduler runs one batch at a time by default, so a long conversion delays its other
        // jobs; sites can choose WP-Cron instead. Without the "unique" flag of Action Scheduler: it
        // compares hook and group only and would drop the conversions of all other PDFs.
        if (function_exists('as_enqueue_async_action') && apply_filters('mindtwo_flipbook_use_action_scheduler', true)) {
            as_enqueue_async_action(self::HOOK, $args, self::GROUP);

            return;
        }

        // Due at once; wp_cron() starts it with the next request, or the system cron does. No
        // spawn_cron() here: it ignores DISABLE_WP_CRON and would run from the frontend render.
        wp_schedule_single_event(time(), self::HOOK, $args);
    }

    /** Runs a queued conversion (WP-Cron or Action Scheduler). */
    public static function generate(int $id, string $version, string $run): void
    {
        // Superseded by a newer run, deleted or replaced in the meantime, or already started.
        if (! self::isPdf($id) || ! self::expects($id, $version, $run) || self::status($id)->state !== Status::QUEUED) {
            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $build = $version.'-'.$run;
        $target = self::directory($id).'/'.$build;
        $pdf = (string) get_attached_file($id);

        try {
            self::writeStatus($id, ['state' => Status::PROCESSING, 'progress' => 0]);

            $manifest = (new Builder(self::options()))->build($pdf, $target, self::title($id), static function (int $done, int $total) use ($id, $version, $run): void {
                // A newer run took over: stop instead of rendering the remaining pages.
                if (! self::expects($id, $version, $run)) {
                    throw new RuntimeException('The conversion was superseded by a newer one.');
                }

                self::writeStatus($id, ['progress' => $done, 'total' => $total]);
            });

            // Checked again right before switching, so an older run never replaces a newer edition.
            if (! self::expects($id, $version, $run)) {
                Builder::deleteDirectory($target);

                return;
            }

            $previous = self::status($id)->active;

            // Version and run are written explicitly: should a newer run have been queued in the
            // meantime, the status still describes this build, so a changed file is detected.
            self::writeStatus($id, [
                'state' => Status::READY,
                'version' => $version,
                'run' => $run,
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

            if (self::expects($id, $version, $run)) {
                self::writeStatus($id, ['state' => Status::FAILED, 'version' => $version, 'run' => $run, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Is the job with these arguments still waiting or running?
     *
     * @param  array{int, string, string}  $args
     */
    private static function isScheduled(array $args): bool
    {
        if (function_exists('as_has_scheduled_action') && as_has_scheduled_action(self::HOOK, $args, self::GROUP)) {
            return true;
        }

        return wp_next_scheduled(self::HOOK, $args) !== false;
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
