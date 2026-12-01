<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

final class Plugin
{
    public const TEXT_DOMAIN = 'mindtwo-flipbook';

    public static function boot(string $pluginFile): void
    {
        $dir = dirname($pluginFile);

        add_action('init', static function () use ($pluginFile, $dir): void {
            load_plugin_textdomain(self::TEXT_DOMAIN, false, dirname(plugin_basename($pluginFile)).'/languages');

            register_block_type($dir.'/blocks/flipbook', [
                'render_callback' => static fn (array $attributes): string => Renderer::block($attributes),
            ]);

            add_shortcode('flipbook', static fn (mixed $attributes): string => Renderer::render($attributes));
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
}
