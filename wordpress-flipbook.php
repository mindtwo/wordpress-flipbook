<?php

declare(strict_types=1);

/**
 * Plugin Name:       mindtwo Flipbook
 * Plugin URI:        https://github.com/mindtwo/wordpress-flipbook
 * Description:       Turns PDFs from the media library into self-hosted, accessible page-flip flipbooks. Block "Flipbook" and shortcode [flipbook id="…"]; overview under Media → Flipbooks.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.2
 * Author:            mindtwo GmbH
 * Author URI:        https://www.mindtwo.de
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       mindtwo-flipbook
 * Domain Path:       /languages
 */
if (! defined('ABSPATH')) {
    exit;
}

// Composer-managed installs autoload globally; ZIP installs bundle the vendor
// directory inside the plugin (bin/build-zip.sh).
if (! class_exists(Mindtwo\Flipbook\WordPress\Plugin::class)) {
    $autoloader = __DIR__.'/vendor/autoload.php';

    if (is_readable($autoloader)) {
        require $autoloader;
    }
}

if (class_exists(Mindtwo\Flipbook\WordPress\Plugin::class)) {
    Mindtwo\Flipbook\WordPress\Plugin::boot(__FILE__);
} else {
    // A source checkout without its dependencies: say so instead of silently doing nothing.
    add_action('admin_notices', static function (): void {
        if (current_user_can('activate_plugins')) {
            load_plugin_textdomain('mindtwo-flipbook', false, dirname(plugin_basename(__FILE__)).'/languages');
            echo '<div class="notice notice-error"><p>'.esc_html__('mindtwo Flipbook cannot run because its vendor/ directory is missing. Install the release ZIP or run "composer install" in the plugin directory.', 'mindtwo-flipbook').'</p></div>';
        }
    });
}
