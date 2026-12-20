<?php

return [
    'back' => 'Go back',
    '413' => [
        'title' => 'What you sent was too large',
        'text' => 'The server does not accept that much data in a single request, so nothing was saved.',
        'limit' => 'The server accepts at most :max at a time.',
        'tip' => 'Upload fewer or smaller files at a time. Raise post_max_size (and upload_max_filesize) in PHP if you need to send larger files.',
    ],
];
