<?php

return [
    'back' => 'Gå tillbaka',
    '413' => [
        'title' => 'Det du skickade var för stort',
        'text' => 'Servern tar inte emot så mycket data i en och samma förfrågan, så inget sparades.',
        'limit' => 'Servern tar emot högst :max per gång.',
        'tip' => 'Ladda upp färre eller mindre filer åt gången. Höj gränsen post_max_size (och upload_max_filesize) i PHP om du behöver skicka större filer.',
    ],
];
