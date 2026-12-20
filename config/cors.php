<?php

/*
| Laravel's own CORS handling is off: the headless API (ApiAccess) and forms
| (Front\FormController) answer browsers themselves, from the origins set
| in the admin.
*/
return [
    'paths' => [],
    'allowed_methods' => ['*'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
