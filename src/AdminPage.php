<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

use Mindtwo\Flipbook\Poppler;

/**
 * Media → Flipbooks: status of all PDFs, regenerate.
 */
final class AdminPage
{
    public const PAGE = 'mindtwo-flipbook';

    public const ACTION = 'mindtwo_flipbook_regenerate';

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            add_media_page(
                __('Flipbooks', 'mindtwo-flipbook'),
                __('Flipbooks', 'mindtwo-flipbook'),
                'upload_files',
                self::PAGE,
                [$this, 'render'],
            );
        });

        add_action('admin_post_'.self::ACTION, [$this, 'regenerate']);
    }

    public static function regenerateUrl(int $id): string
    {
        return wp_nonce_url(admin_url('admin-post.php?action='.self::ACTION.'&attachment='.$id), self::ACTION.'_'.$id);
    }

    public function regenerate(): void
    {
        $id = isset($_GET['attachment']) ? absint($_GET['attachment']) : 0;

        check_admin_referer(self::ACTION.'_'.$id);

        if (! current_user_can('edit_post', $id) || ! Flipbooks::isPdf($id)) {
            wp_die(esc_html__('You are not allowed to do this.', 'mindtwo-flipbook'), 403);
        }

        Flipbooks::queue($id, true);

        wp_safe_redirect(add_query_arg('mindtwo-flipbook-started', $id, (string) wp_get_referer() ?: admin_url('upload.php?page='.self::PAGE)));
        exit;
    }

    public function render(): void
    {
        if (! current_user_can('upload_files')) {
            return;
        }

        $ids = get_posts([
            'post_type' => 'attachment',
            'post_mime_type' => 'application/pdf',
            'post_status' => 'inherit',
            'posts_per_page' => 200,
            'orderby' => 'modified',
            'fields' => 'ids',
        ]);

        echo '<div class="wrap"><h1>'.esc_html__('Flipbooks', 'mindtwo-flipbook').'</h1>';
        echo '<p>'.esc_html__('PDFs from the media library are converted into a flipbook automatically. Insert them with the block "Flipbook" or the shortcode [flipbook id="…"]. This page shows the status and lets you restart a conversion.', 'mindtwo-flipbook').'</p>';

        if (isset($_GET['mindtwo-flipbook-started'])) {
            echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Conversion started.', 'mindtwo-flipbook').'</p></div>';
        }

        if (! (new Poppler(Flipbooks::options()))->available()) {
            echo '<div class="notice notice-error"><p>'.esc_html__('poppler-utils (pdftoppm) are missing on the server, so no flipbooks can be created. Please ask your developers to run: sudo apt install poppler-utils', 'mindtwo-flipbook').'</p></div>';
        }

        if ($ids === []) {
            echo '<p>'.esc_html__('No PDFs yet.', 'mindtwo-flipbook').'</p></div>';

            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        foreach ([__('File', 'mindtwo-flipbook'), __('Status', 'mindtwo-flipbook'), __('Pages', 'mindtwo-flipbook'), __('Accessibility', 'mindtwo-flipbook'), __('Shortcode', 'mindtwo-flipbook'), ''] as $heading) {
            echo '<th scope="col">'.esc_html($heading).'</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($ids as $id) {
            $id = (int) $id;
            $status = Flipbooks::status($id);
            echo '<tr>';
            echo '<td><a href="'.esc_url((string) get_edit_post_link($id)).'"><strong>'.esc_html(get_the_title($id)).'</strong></a><br><span class="description">'.esc_html(wp_basename((string) get_attached_file($id))).'</span></td>';
            echo '<td>'.StatusLabel::badge($id).'</td>';
            echo '<td>'.esc_html($status->pages !== null ? (string) $status->pages : '–').'</td>';
            echo '<td>'.StatusLabel::accessibility($id).'</td>';
            echo '<td><code>[flipbook id="'.$id.'"]</code></td>';
            echo '<td style="text-align:right"><a class="button" href="'.esc_url(self::regenerateUrl($id)).'">'.esc_html__('Regenerate', 'mindtwo-flipbook').'</a></td>';
            echo '</tr>';
        }

        echo '</tbody></table></div>';
    }
}
