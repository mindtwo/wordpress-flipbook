<?php

declare(strict_types=1);

/**
 * Runs when the plugin is deleted under Plugins: removes the flipbooks, the published viewer files
 * and the conversion status. The PDFs stay in the media library.
 */
if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (! class_exists(Mindtwo\Flipbook\WordPress\Plugin::class) && is_readable(__DIR__.'/vendor/autoload.php')) {
    require __DIR__.'/vendor/autoload.php';
}

if (class_exists(Mindtwo\Flipbook\WordPress\Plugin::class)) {
    Mindtwo\Flipbook\WordPress\Plugin::uninstall();
}
