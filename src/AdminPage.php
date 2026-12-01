<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

use Mindtwo\Flipbook\Poppler;
use WP_Post;
use WP_Query;

/**
 * Media → Flipbooks: status of all PDFs, regenerate.
 */
final class AdminPage
{
    public const PAGE = 'mindtwo-flipbook';

    public const ACTION = 'mindtwo_flipbook_regenerate';

    /** Query argument that confirms a started conversion after the redirect. */
    private const STARTED = 'mindtwo-flipbook-started';

    private const PER_PAGE = 50;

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

        // On every screen: "Regenerate" also redirects back to the edit screen of the PDF.
        add_action('admin_notices', static function (): void {
            if (isset($_GET[self::STARTED])) {
                echo '<div class="notice notice-success is-dismissible"><p>'.esc_html__('Conversion started.', 'mindtwo-flipbook').'</p></div>';
            }
        });
        add_filter('removable_query_args', static fn (array $args): array => [...$args, self::STARTED]);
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

        wp_safe_redirect(add_query_arg(self::STARTED, $id, (string) wp_get_referer() ?: admin_url('upload.php?page='.self::PAGE)));
        exit;
    }

    public function render(): void
    {
        if (! current_user_can('upload_files')) {
            return;
        }

        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        // Full posts instead of IDs: WP_Query then loads the post meta of all rows at once.
        $query = new WP_Query([
            'post_type' => 'attachment',
            'post_mime_type' => 'application/pdf',
            'post_status' => 'inherit',
            'posts_per_page' => self::PER_PAGE,
            'paged' => $paged,
            'orderby' => 'modified',
        ]);
        $posts = array_filter($query->posts, static fn (mixed $post): bool => $post instanceof WP_Post);

        echo '<div class="wrap"><h1>'.esc_html__('Flipbooks', 'mindtwo-flipbook').'</h1>';
        echo '<p>'.esc_html__('PDFs from the media library are converted into a flipbook automatically. Insert them with the block "Flipbook" or the shortcode [flipbook id="…"]. This page shows the status and lets you restart a conversion.', 'mindtwo-flipbook').'</p>';

        foreach (self::missingRequirements() as $message) {
            echo '<div class="notice notice-error"><p>'.esc_html($message).'</p></div>';
        }

        if ($posts === []) {
            echo '<p>'.esc_html__('No PDFs yet.', 'mindtwo-flipbook').'</p></div>';

            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        foreach ([__('File', 'mindtwo-flipbook'), __('Status', 'mindtwo-flipbook'), __('Pages', 'mindtwo-flipbook'), __('Accessibility', 'mindtwo-flipbook'), __('Shortcode', 'mindtwo-flipbook'), ''] as $heading) {
            echo '<th scope="col">'.esc_html($heading).'</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($posts as $post) {
            $id = $post->ID;
            $status = Flipbooks::status($id);
            echo '<tr>';
            echo '<td><a href="'.esc_url((string) get_edit_post_link($id)).'"><strong>'.esc_html(get_the_title($post)).'</strong></a><br><span class="description">'.esc_html(wp_basename((string) get_attached_file($id))).'</span></td>';
            echo '<td>'.StatusLabel::badge($id).'</td>';
            echo '<td>'.esc_html($status->pages !== null ? (string) $status->pages : '–').'</td>';
            echo '<td>'.StatusLabel::accessibility($id).'</td>';
            echo '<td><code>[flipbook id="'.$id.'"]</code></td>';
            echo '<td style="text-align:right">';
            if (current_user_can('edit_post', $id)) {
                echo '<a class="button" href="'.esc_url(self::regenerateUrl($id)).'">'.esc_html__('Regenerate', 'mindtwo-flipbook').'</a>';
            }
            echo '</td></tr>';
        }

        echo '</tbody></table>';

        $pagination = paginate_links([
            'base' => add_query_arg('paged', '%#%'),
            'format' => '',
            'current' => $paged,
            'total' => $query->max_num_pages,
        ]);

        if (is_string($pagination)) {
            echo '<div class="tablenav bottom"><div class="tablenav-pages">'.wp_kses_post($pagination).'</div></div>';
        }

        echo '</div>';
    }

    /**
     * What the conversion needs on the server, as messages for the editors.
     *
     * @return list<string>
     */
    private static function missingRequirements(): array
    {
        $missing = [];

        if (! extension_loaded('gd')) {
            $missing[] = __('The PHP extension GD is missing on the server, so no flipbooks can be created. Please ask your hosting provider to enable it.', 'mindtwo-flipbook');
        }

        // A disabled function is undefined: calling it would end this page with a fatal error.
        if (! function_exists('proc_open')) {
            $missing[] = __('The PHP function proc_open is disabled on the server, so no flipbooks can be created. Please ask your hosting provider to enable it.', 'mindtwo-flipbook');
        } elseif (! (new Poppler(Flipbooks::options()))->available()) {
            $missing[] = __('poppler-utils (pdftoppm) are missing on the server, so no flipbooks can be created. Please ask your developers to run: sudo apt install poppler-utils', 'mindtwo-flipbook');
        }

        return $missing;
    }
}
