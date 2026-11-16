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
 */
final class Flipbooks
{
    public const HOOK = 'mindtwo_flipbook_generate';

    public const GROUP = 'mindtwo-flipbook';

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
        $status = self::status($id)->with($changes);
        update_post_meta($id, Status::META_KEY, $status->toArray());

        return $status;
    }

    /** Changes whenever the file is replaced. */
    public static function fingerprint(int $id): string
    {
        $file = (string) get_attached_file($id);

        return substr(md5($id.'|'.$file.'|'.(string) @filesize($file).'|'.(string) @filemtime($file)), 0, 10);
    }

    public static function directory(int $id): string
    {
        return trailingslashit(wp_upload_dir()['basedir']).'flipbooks/'.$id;
    }

    public static function url(int $id): string
    {
        return trailingslashit(wp_upload_dir()['baseurl']).'flipbooks/'.$id;
    }

    /** Queues a conversion unless the current file is already queued or converted. */
    public static function queue(int $id, bool $force = false): void
    {
        if (! self::isPdf($id)) {
            return;
        }

        $fingerprint = self::fingerprint($id);

        if (! $force && self::status($id)->version === $fingerprint) {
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

        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(self::HOOK, $args, self::GROUP);

            return;
        }

        wp_schedule_single_event(time(), self::HOOK, $args);
        spawn_cron();
    }

    /** Runs a queued conversion (WP-Cron or Action Scheduler). */
    public static function generate(int $id, string $version): void
    {
        if (! self::isPdf($id) || self::fingerprint($id) !== $version) {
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

            $title = get_the_title($id) ?: pathinfo($pdf, PATHINFO_FILENAME);
            $manifest = (new Builder(self::options()))->build($pdf, $target, $title, static function (int $done, int $total) use ($id): void {
                self::writeStatus($id, ['progress' => $done, 'total' => $total]);
            });

            self::writeStatus($id, [
                'state' => Status::READY,
                'active' => $build,
                'pages' => $manifest->pageCount(),
                'tagged' => $manifest->tagged,
                'error' => null,
            ]);
            self::prune($id, $build);
        } catch (Throwable $e) {
            Builder::deleteDirectory($target);
            self::writeStatus($id, ['state' => Status::FAILED, 'error' => $e->getMessage()]);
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

    private static function prune(int $id, string $keep): void
    {
        foreach (glob(self::directory($id).'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (basename($dir) !== $keep) {
                Builder::deleteDirectory($dir);
            }
        }
    }
}
