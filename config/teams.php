<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Team logo disk
    |--------------------------------------------------------------------------
    |
    | Which filesystem disk team badges are written to. The default "public"
    | disk keeps them on the local filesystem, which suits a single server
    | with persistent storage and needs `php artisan storage:link`.
    |
    | A multi-server or ephemeral deployment must point this at object
    | storage instead — set TEAM_LOGO_DISK=s3 (and install
    | league/flysystem-aws-s3-v3). On a local disk, a second web server
    | cannot see the first one's uploads, and an ephemeral filesystem
    | discards them on every deploy.
    |
    */

    'logo_disk' => env('TEAM_LOGO_DISK', 'public'),

];
