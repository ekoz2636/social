<?php

declare(strict_types=1);

/*
 * Only the values that differ from the package defaults (vendor/dedoc/scramble/config/scramble.php).
 */
return [
    'export_path' => 'docs/openapi.json',

    'info' => [
        'version' => '1.0.0',
        'description' => '',
    ],

    'ui' => [
        'title' => 'Social API',
    ],

    'dev_tools' => [
        'enabled' => false,
    ],
];
