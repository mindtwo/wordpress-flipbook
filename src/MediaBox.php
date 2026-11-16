<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

use WP_Post;

/**
 * Box "Flipbook" on the edit screen of a PDF: status, shortcode and "Replace PDF".
 *
 * Replacing keeps the attachment ID and URL, so every block, shortcode and link keeps working.
 */
final class MediaBox
{
    private const NONCE = 'mindtwo_flipbook_replace';

    private const FIELD = 'mindtwo_flipbook_file';

    public function register(): void
    {
        add_action('add_meta_boxes_attachment', function (WP_Post $post): void {
            if (Flipbooks::isPdf($post->ID)) {
                add_meta_box('mindtwo-flipbook', __('Flipbook', 'mindtwo-flipbook'), [$this, 'render'], 'attachment', 'side');
            }
        });

        add_action('post_edit_form_tag', static function (WP_Post $post): void {
            if (Flipbooks::isPdf($post->ID)) {
                echo ' enctype="multipart/form-data"';
            }
        });

        add_action('edit_attachment', [$this, 'save']);
    }

    public function render(WP_Post $post): void
    {
        $id = $post->ID;
        wp_nonce_field(self::NONCE.'_'.$id, self::NONCE);

        echo '<p>'.StatusLabel::badge($id).'</p>';
        echo '<p>'.esc_html__('Pages', 'mindtwo-flipbook').': '.esc_html((string) (Flipbooks::status($id)->pages ?? '–')).'<br>'.StatusLabel::accessibility($id).'</p>';
        echo '<p><code>[flipbook id="'.$id.'"]</code></p>';
        echo '<p><label for="'.self::FIELD.'"><strong>'.esc_html__('Replace PDF', 'mindtwo-flipbook').'</strong></label><br>';
        echo '<input type="file" id="'.self::FIELD.'" name="'.self::FIELD.'" accept="application/pdf"></p>';
        echo '<p class="description">'.esc_html__('Uploads a new edition under the same address. Pages that use this PDF show the new edition as soon as it is converted.', 'mindtwo-flipbook').'</p>';
        echo '<p><a class="button" href="'.esc_url(AdminPage::regenerateUrl($id)).'">'.esc_html__('Regenerate', 'mindtwo-flipbook').'</a></p>';
    }

    public function save(int $id): void
    {
        $nonce = isset($_POST[self::NONCE]) ? sanitize_text_field(wp_unslash((string) $_POST[self::NONCE])) : '';

        if (! wp_verify_nonce($nonce, self::NONCE.'_'.$id) || ! current_user_can('edit_post', $id) || ! Flipbooks::isPdf($id)) {
            return;
        }

        $upload = $_FILES[self::FIELD] ?? null;

        if (! is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ! is_uploaded_file((string) $upload['tmp_name'])) {
            return;
        }

        $check = wp_check_filetype_and_ext((string) $upload['tmp_name'], (string) $upload['name'], ['pdf' => 'application/pdf']);
        $target = (string) get_attached_file($id);

        if (($check['type'] ?? '') !== 'application/pdf' || $target === '' || ! move_uploaded_file((string) $upload['tmp_name'], $target)) {
            return;
        }

        clearstatcache(true, $target);
        $metadata = wp_get_attachment_metadata($id);
        $metadata = is_array($metadata) ? $metadata : [];
        $metadata['filesize'] = (int) filesize($target);
        wp_update_attachment_metadata($id, $metadata);

        Flipbooks::queue($id, true);
    }
}
