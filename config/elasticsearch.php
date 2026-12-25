<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Elasticsearch Connection
    |--------------------------------------------------------------------------
    */

    'hosts' => [env('ELASTICSEARCH_HOST', 'http://elasticsearch:9200')],

    'retries' => 1,

    /*
    |--------------------------------------------------------------------------
    | Index Names
    |--------------------------------------------------------------------------
    */

    'indices' => [
        'messages' => env('ELASTICSEARCH_MESSAGES_INDEX', 'messages'),
    ],

];
