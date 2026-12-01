<?php

declare(strict_types=1);

return [
    'dependencies' => ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-element', 'wp-i18n'],
    'version' => (string) filemtime(__DIR__.'/editor.js'), // a changed editor.js is loaded again
];
