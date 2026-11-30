<?php

$url = env('DATABASE_URL', env('DB_URL'));
if (is_string($url)) {
    $url = preg_replace('/^postgresql(?:\+psycopg)?:\/\//', 'pgsql://', $url);
}

return [
    'default' => env('DB_CONNECTION', str_starts_with($url ?? '', 'pgsql://') ? 'pgsql' : 'sqlite'),
    'connections' => [
        'sqlite' => [
            'driver' => 'sqlite',
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'foreign_key_constraints' => true,
        ],
        'pgsql' => [
            'driver' => 'pgsql',
            'url' => $url,
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'app_db'),
            'username' => env('DB_USERNAME', 'app_user'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'search_path' => 'public',
        ],
    ],
    'migrations' => ['table' => 'migrations'],
];
