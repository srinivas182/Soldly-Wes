<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    // Sprint 49.1: the cell's file folder on DigitalOcean Spaces (used by the disks below when
    // FILES_ON_SPACES=true, and by soldly:files:to-spaces before switching).
    'cell' => [
        'on_spaces' => filter_var(env('FILES_ON_SPACES', false), FILTER_VALIDATE_BOOL),
        'key' => env('SPACES_KEY'),
        'secret' => env('SPACES_SECRET'),
        'region' => env('SPACES_REGION', 'syd1'),
        'bucket' => env('SPACES_FILES_BUCKET', env('SPACES_BUCKET')),
        'endpoint' => env('SPACES_ENDPOINT', ''),
        'prefix' => trim((string) env('FILES_PREFIX', 'cell-1'), '/'),
        'cdn' => rtrim((string) env('SPACES_CDN', ''), '/'),
    ],

    'disks' => [

        // Sprint 49.1: with several app servers, files can't live on one server's disk. FILES_ON_SPACES=true
        // keeps the same two disks ('local' private, 'public') on DigitalOcean Spaces in Sydney, each in
        // its own folder of the bucket (one folder per cell: FILES_PREFIX). Off by default: no change.
        'local' => filter_var(env('FILES_ON_SPACES', false), FILTER_VALIDATE_BOOL) ? [
            'driver' => 'spaces',
            'key' => env('SPACES_KEY'),
            'secret' => env('SPACES_SECRET'),
            'region' => env('SPACES_REGION', 'syd1'),
            'bucket' => env('SPACES_FILES_BUCKET', env('SPACES_BUCKET')),
            'endpoint' => env('SPACES_ENDPOINT', ''),
            'root' => trim(env('FILES_PREFIX', 'cell-1'), '/').'/private',
            'visibility' => 'private',
            'throw' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
        ],

        'public' => filter_var(env('FILES_ON_SPACES', false), FILTER_VALIDATE_BOOL) ? [
            'driver' => 'spaces',
            'key' => env('SPACES_KEY'),
            'secret' => env('SPACES_SECRET'),
            'region' => env('SPACES_REGION', 'syd1'),
            'bucket' => env('SPACES_FILES_BUCKET', env('SPACES_BUCKET')),
            'endpoint' => env('SPACES_ENDPOINT', ''),
            'root' => trim(env('FILES_PREFIX', 'cell-1'), '/').'/public',
            // Served from the Spaces CDN (SPACES_CDN, e.g. https://soldly-files.syd1.cdn.digitaloceanspaces.com).
            'url' => rtrim((string) env('SPACES_CDN', ''), '/').'/'.trim(env('FILES_PREFIX', 'cell-1'), '/').'/public',
            'visibility' => 'public',
            'throw' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
