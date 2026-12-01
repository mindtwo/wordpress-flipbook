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

    /** Query argument that reports a failed replacement after the redirect. */
    private const ERROR = 'mindtwo-flipbook-error';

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
        add_action('admin_notices', [$this, 'notice']);
        add_filter('removable_query_args', static fn (array $args): array => [...$args, self::ERROR]);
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
        echo '<p class="description">'.esc_html__('Uploads a new edition under the same address. Pages that use this PDF show the new edition as soon as it is converted.', 'mindtwo-flipbook').' '.esc_html(sprintf(
            /* translators: %s: maximum upload size, e.g. "64 MB" */
            __('Maximum file size: %s.', 'mindtwo-flipbook'),
            size_format(wp_max_upload_size()),
        )).'</p>';
        echo '<p><a class="button" href="'.esc_url(AdminPage::regenerateUrl($id)).'">'.esc_html__('Regenerate', 'mindtwo-flipbook').'</a></p>';
    }

    public function save(int $id): void
    {
        $nonce = isset($_POST[self::NONCE]) ? sanitize_text_field(wp_unslash((string) $_POST[self::NONCE])) : '';

        if (! wp_verify_nonce($nonce, self::NONCE.'_'.$id) || ! current_user_can('edit_post', $id) || ! Flipbooks::isPdf($id)) {
            return;
        }

        $upload = $_FILES[self::FIELD] ?? null;
        $error = is_array($upload) ? (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;

        if ($error === UPLOAD_ERR_NO_FILE) {
            return; // nothing to replace
        }

        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            self::fail('size');

            return;
        }

        if (! is_array($upload) || $error !== UPLOAD_ERR_OK || ! is_uploaded_file((string) $upload['tmp_name'])) {
            self::fail('upload');

            return;
        }

        $check = wp_check_filetype_and_ext((string) $upload['tmp_name'], (string) $upload['name'], ['pdf' => 'application/pdf']);

        if (($check['type'] ?? '') !== 'application/pdf') {
            self::fail('type');

            return;
        }

        $target = (string) get_attached_file($id);

        if ($target === '' || ! move_uploaded_file((string) $upload['tmp_name'], $target)) {
            self::fail('upload');

            return;
        }

        clearstatcache(true, $target);
        self::regenerateMetadata($id, $target);

        Flipbooks::queue($id, true);
    }

    public function notice(): void
    {
        $code = isset($_GET[self::ERROR]) ? sanitize_key(wp_unslash((string) $_GET[self::ERROR])) : '';
        $message = match ($code) {
            'size' => sprintf(
                /* translators: %s: maximum upload size, e.g. "64 MB" */
                __('The PDF was not replaced: the file is larger than the upload limit of %s.', 'mindtwo-flipbook'),
                size_format(wp_max_upload_size()),
            ),
            'type' => __('The PDF was not replaced: the file is not a PDF.', 'mindtwo-flipbook'),
            'upload' => __('The PDF was not replaced: the upload failed. Please try again.', 'mindtwo-flipbook'),
            default => null,
        };

        if ($message !== null) {
            echo '<div class="notice notice-error is-dismissible"><p>'.esc_html($message).'</p></div>';
        }
    }

    /**
     * File size and PDF previews (rendered by Imagick) of the new file; offload plugins hook into
     * this as well. The old previews are deleted first, WordPress would otherwise keep them and
     * name the new ones "-pdf-1.jpg".
     */
    private static function regenerateMetadata(int $id, string $file): void
    {
        $metadata = wp_get_attachment_metadata($id);
        $sizes = is_array($metadata) && is_array($metadata['sizes'] ?? null) ? $metadata['sizes'] : [];

        foreach ($sizes as $size) {
            if (is_array($size) && is_string($size['file'] ?? null) && $size['file'] !== '') {
                wp_delete_file(dirname($file).'/'.wp_basename($size['file']));
            }
        }

        require_once ABSPATH.'wp-admin/includes/image.php';
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $file));
    }

    /** WordPress reports "Media file updated." regardless; the reason is shown after the redirect. */
    private static function fail(string $code): void
    {
        add_filter('redirect_post_location', static fn (string $location): string => add_query_arg(self::ERROR, $code, $location));
    }
}
