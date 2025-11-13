<?php
use Symfony\Component\HttpClient\HttplugClient;
require_once __DIR__.'/config.php';
require_once __DIR__.'/vendor/autoload.php';

const TS_CONFIG =  [
    'api_key' => TS_API_KEY,
    'nodes' => [
        [
            'host' => TS_HOST,
            'port' => TS_PORT,
            'protocol' => TS_PROTOCOL
        ],
    ],
    'client' => new HttplugClient(),
];