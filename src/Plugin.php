<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

use Mindtwo\Flipbook\Builder;
use WP_Post;

final class Plugin
{
    public const TEXT_DOMAIN = 'mindtwo-flipbook';

    public static function boot(string $pluginFile): void
    {
        $dir = dirname($pluginFile);

        register_deactivation_hook($pluginFile, [self::class, 'deactivate']);

        add_action('init', static function () use ($pluginFile, $dir): void {
            load_plugin_textdomain(self::TEXT_DOMAIN, false, dirname(plugin_basename($pluginFile)).'/languages');

            register_block_type($dir.'/blocks/flipbook', [
                'render_callback' => static fn (array $attributes): string => Renderer::block($attributes),
            ]);

            add_shortcode('flipbook', static fn (mixed $attributes): string => Renderer::render($attributes));
        });

        // Classic themes print the head before the content is rendered: enqueue the viewer early
        // when the post embeds a flipbook, so its stylesheet does not arrive in the footer.
        add_action('wp_enqueue_scripts', static function (): void {
            $post = get_post();

            if (is_singular() && $post instanceof WP_Post && (has_block('mindtwo/flipbook', $post) || has_shortcode($post->post_content, 'flipbook'))) {
                Renderer::enqueueAssets();
            }
        });

        add_action('enqueue_block_editor_assets', static function () use ($dir): void {
            wp_set_script_translations('mindtwo-flipbook-editor-script', self::TEXT_DOMAIN, $dir.'/languages');
        });

        // New uploads, replacements and deletions. Without conversion on upload, a PDF is converted
        // when a page that embeds it is viewed for the first time.
        add_action('add_attachment', static function (int $id): void {
            if (Flipbooks::isPdf($id) && apply_filters('mindtwo_flipbook_convert_on_upload', true, $id)) {
                Flipbooks::queue($id);
            }
        });
        add_action('delete_attachment', static function (int $id): void {
            if (Flipbooks::isPdf($id)) {
                Flipbooks::delete($id);
            }
        });
        // Compatibility with the plugin "Enable Media Replace".
        add_action('enable-media-replace-upload-done', static function (mixed $target, mixed $source = null, mixed $id = null): void {
            if (is_numeric($id)) {
                Flipbooks::queue((int) $id, true);
            }
        }, 10, 3);

        // Background conversion (Action Scheduler if available, WP-Cron otherwise).
        add_action(Flipbooks::HOOK, static fn (mixed $id, mixed $version, mixed $run = '') => Flipbooks::generate((int) $id, (string) $version, (string) $run), 10, 3);

        if (is_admin()) {
            (new AdminPage)->register();
            (new MediaBox)->register();
        }
    }

    /**
     * Cancels pending conversions. After reactivation they count as abandoned and are started
     * again on the next view of a page that embeds the PDF.
     */
    public static function deactivate(): void
    {
        wp_unschedule_hook(Flipbooks::HOOK);

        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(Flipbooks::HOOK);
        }
    }

    /** Removes the flipbooks, the published viewer files and the status. The PDFs stay. */
    public static function uninstall(): void
    {
        self::deactivate();

        $uploads = trailingslashit(wp_upload_dir()['basedir']);
        Builder::deleteDirectory($uploads.'flipbooks');
        Builder::deleteDirectory($uploads.'flipbook-assets');
        delete_post_meta_by_key(Status::META_KEY);
    }
}
