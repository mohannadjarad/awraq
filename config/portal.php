<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Portal links
    |--------------------------------------------------------------------------
    */

    // Days after the due date (or after sending when there is no due date).
    'token_ttl_days' => (int) env('PORTAL_LINK_TTL_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Uploads (all client documents live on a private disk only)
    |--------------------------------------------------------------------------
    */

    'disk' => env('PRIVATE_FILESYSTEM_DISK', 'local'),

    'max_upload_kb' => (int) env('MAX_UPLOAD_KB', 25600),

    'max_files_per_item' => (int) env('MAX_FILES_PER_ITEM', 10),

    'accepted_mimes' => [
        'pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'zip',
    ],

    /*
    |--------------------------------------------------------------------------
    | Reminders
    |--------------------------------------------------------------------------
    */

    // Automatic email reminders (days after the request is sent).
    'reminder_days' => [3, 7, 14],

    // Minimum hours between two manual email reminders for the same request.
    'manual_reminder_cooldown_hours' => 12,

];
