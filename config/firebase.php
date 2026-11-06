<?php

return [
    'project_id' => env('FIREBASE_PROJECT_ID'),
    'credentials' => env('GOOGLE_APPLICATION_CREDENTIALS'),
    'send_timeout' => (int) env('FCM_SEND_TIMEOUT', 10),
];
