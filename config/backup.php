<?php

return [
    'encryption_enabled' => env('BACKUP_ENCRYPTION_ENABLED', false),
    // Keep the dedicated backup key independent of the application key.
    // Only absent configuration falls back to app.key for existing deployments.
    'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),
];
