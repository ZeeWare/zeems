<?php

// Swedish messages for the validation rules ZeeMS uses. Laravel falls back to
// English for any rule that is missing here.
return [
    'between' => [
        'numeric' => ':attribute måste vara mellan :min och :max.',
        'string' => ':attribute måste vara mellan :min och :max tecken.',
    ],
    'confirmed' => ':attribute stämmer inte med bekräftelsen.',
    'email' => ':attribute måste vara en giltig e-postadress.',
    'in' => 'Det valda värdet för :attribute är ogiltigt.',
    'integer' => ':attribute måste vara ett heltal.',
    'max' => [
        'numeric' => ':attribute får inte vara större än :max.',
        'string' => ':attribute får inte vara längre än :max tecken.',
    ],
    'min' => [
        'numeric' => ':attribute måste vara minst :min.',
        'string' => ':attribute måste vara minst :min tecken.',
    ],
    'password' => [
        'letters' => ':attribute måste innehålla minst en bokstav.',
        'mixed' => ':attribute måste innehålla både stora och små bokstäver.',
        'numbers' => ':attribute måste innehålla minst en siffra.',
        'symbols' => ':attribute måste innehålla minst ett specialtecken.',
        'uncompromised' => ':attribute har förekommit i en dataläcka. Välj ett annat.',
    ],
    'regex' => ':attribute har ett ogiltigt format.',
    'required' => ':attribute måste fyllas i.',
    'string' => ':attribute måste vara text.',
    'timezone' => ':attribute måste vara en giltig tidszon.',
    'url' => ':attribute måste vara en giltig URL.',

    'attributes' => [
        'name' => 'namn',
        'email' => 'e-post',
        'password' => 'lösenord',
        'url' => 'adress',
        'host' => 'värd',
        'port' => 'port',
        'database' => 'databasnamn',
        'username' => 'användarnamn',
        'prefix' => 'tabellprefix',
        'timezone' => 'tidszon',
        'locale' => 'språk',
        'mode' => 'renderingsläge',
        'driver' => 'databastyp',
    ],
];
