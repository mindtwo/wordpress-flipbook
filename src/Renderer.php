<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

use Mindtwo\Flipbook\Assets;
use Mindtwo\Flipbook\Html;
use WP_HTML_Tag_Processor;

/**
 * Frontend output for the block and the shortcode.
 */
final class Renderer
{
    public const HANDLE = 'mindtwo-flipbook';

    /**
     * The block: classes and styles of the block supports (alignment, margin, additional CSS
     * class) go onto the flipbook element itself, so modifiers like mt-flipbook--dark apply.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function block(array $attributes): string
    {
        $html = self::render($attributes);
        $supports = new WP_HTML_Tag_Processor('<div '.get_block_wrapper_attributes().'>');
        $root = new WP_HTML_Tag_Processor($html);

        if ($html === '' || ! $supports->next_tag() || ! $root->next_tag()) {
            return $html;
        }

        foreach ($supports->class_list() as $class) {
            $root->add_class($class);
        }

        $style = $supports->get_attribute('style');

        if (is_string($style) && $style !== '') {
            $root->set_attribute('style', $style);
        }

        return $root->get_updated_html();
    }

    /** The shortcode, and the markup of the block. */
    public static function render(mixed $attributes): string
    {
        $attributes = Attributes::normalize($attributes);
        $id = $attributes['id'];

        if ($id === 0 || ! Flipbooks::isPdf($id)) {
            return '';
        }

        // Self-healing: never converted, the file changed without a hook (e.g. replaced via FTP) or
        // a conversion was abandoned. The conversion itself runs in WP-Cron or Action Scheduler.
        if (! Flipbooks::isCurrent($id)) {
            Flipbooks::queue($id);
        }

        self::enqueueAssets();

        $lang = (string) get_bloginfo('language');
        $published = Flipbooks::published($id);
        $file = (string) get_attached_file($id);
        $title = $attributes['title'] !== '' ? $attributes['title'] : Flipbooks::title($id);
        $common = [
            'id' => 'flipbook-'.$id,
            'class' => $attributes['class'],
            'title' => $title,
            // Versioned, so browsers and CDNs fetch a replaced PDF under the same address again.
            'pdf_url' => $attributes['download'] ? add_query_arg('v', Flipbooks::fingerprint($id), (string) wp_get_attachment_url($id)) : null,
            'pdf_size' => Html::fileSize((int) @filesize($file), $lang),
            'lang' => $lang,
        ];

        return $published
            ? Html::viewer($published['manifest'], $published['url'], $common + ['hash_key' => $attributes['hash_key'] ?: null])
            : Html::placeholder($common + ['processing' => Flipbooks::status($id)->isPending()]);
    }

    /**
     * The viewer files are copied from the Composer package into the uploads directory once per
     * version, so they are reachable even when vendor/ lies outside the web root (Bedrock).
     */
    public static function enqueueAssets(): void
    {
        if (wp_script_is(self::HANDLE, 'enqueued')) {
            return;
        }

        $version = Assets::version();
        $uploads = wp_upload_dir();
        $dir = trailingslashit($uploads['basedir']).'flipbook-assets/'.$version;
        $url = trailingslashit($uploads['baseurl']).'flipbook-assets/'.$version;

        if (! is_file($dir.'/flipbook.js')) {
            Assets::publish($dir);
        }

        wp_enqueue_style(self::HANDLE, $url.'/flipbook.css', [], $version);
        wp_enqueue_script(self::HANDLE, $url.'/flipbook.js', [], $version, ['strategy' => 'defer', 'in_footer' => true]);
    }
}
