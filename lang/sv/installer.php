<?php

return [
    'title' => 'Installera ZeeMS',
    'next' => 'Fortsätt',
    'back' => 'Tillbaka',
    'steps' => [
        'welcome' => 'Välkommen',
        'requirements' => 'Systemkrav',
        'database' => 'Databas',
        'site' => 'Webbplats',
        'admin' => 'Administratör',
        'review' => 'Installera',
        'done' => 'Klart',
    ],

    'welcome' => [
        'heading' => 'Välkommen till ZeeMS',
        'intro' => 'Den här guiden sätter upp din webbplats på några minuter. Ha databasens namn, användare och lösenord till hands.',
        'language' => 'Språk',
    ],

    'requirements' => [
        'heading' => 'Systemkrav',
        'intro' => 'ZeeMS kontrollerar att servern har det som behövs.',
        'required' => 'Krävs',
        'recommended' => 'Rekommenderas',
        'failed' => 'Åtgärda de obligatoriska punkterna som är markerade i rött och ladda sedan om sidan.',
        'warnings' => 'Rekommenderade punkter behövs inte för installationen, men vissa funktioner saknas utan dem.',
        'recheck' => 'Kontrollera igen',
    ],

    'database' => [
        'heading' => 'Databas',
        'intro' => 'ZeeMS lagrar innehållet i MariaDB eller MySQL. SQLite räcker för att prova ZeeMS.',
        'driver' => 'Databastyp',
        'host' => 'Värd',
        'port' => 'Port',
        'name' => 'Databasnamn',
        'sqlite_path' => 'Databasfil',
        'sqlite_hint' => 'Lämna tomt för att använda :path',
        'username' => 'Användarnamn',
        'password' => 'Lösenord',
        'password_hint' => 'Lämna tomt om användaren saknar lösenord.',
        'prefix' => 'Tabellprefix',
        'prefix_hint' => 'Valfritt. Användbart när flera program delar på en databas, t.ex. zee_',
        'test' => 'Testa anslutningen och fortsätt',
        'failed' => 'Kunde inte ansluta: :error',
        'sqlite_dir_not_writable' => 'Mappen :dir finns inte eller är inte skrivbar.',
    ],

    'site' => [
        'heading' => 'Din webbplats',
        'name' => 'Webbplatsens namn',
        'url' => 'Webbplatsens adress (URL)',
        'locale' => 'Språk för webbplats och admin',
        'timezone' => 'Tidszon',
        'mode' => 'Renderingsläge',
        'modes' => [
            'dynamic' => 'Dynamiskt',
            'dynamic_hint' => 'Sidorna renderas vid varje besök. Behövs för formulär, sök och inloggning på webbplatsen.',
            'static' => 'Statiskt',
            'static_hint' => 'Sidorna renderas till ren HTML när du publicerar. Snabbt, billigt och säkert att lägga var som helst.',
        ],
        'mode_hint' => 'Du kan ändra detta senare.',
    ],

    'admin' => [
        'heading' => 'Administratörskonto',
        'intro' => 'Det här är kontot du loggar in i admin med.',
        'name' => 'Namn',
        'email' => 'E-post',
        'password' => 'Lösenord',
        'password_hint' => 'Minst 10 tecken.',
        'password_confirmation' => 'Upprepa lösenordet',
    ],

    'review' => [
        'heading' => 'Redo att installera',
        'intro' => 'Kontrollera dina svar. Installationen skapar databastabellerna och ditt konto.',
        'install' => 'Installera ZeeMS',
        'installing' => 'Installerar…',
        'edit' => 'Ändra',
        'failed' => 'Installationen misslyckades: :error',
    ],

    'done' => [
        'heading' => 'ZeeMS är installerat',
        'intro' => 'Din webbplats är klar och du är inloggad. Installationsguiden är nu låst.',
        'admin' => 'Gå till admin',
        'site' => 'Visa webbplatsen',
    ],

    'sample' => [
        'title' => 'Välkommen',
        'slug' => 'hem',
        'intro' => "Din nya ZeeMS-webbplats är igång.\n\nRedigera den här sidan i admin under **Sidor**, eller skapa nya. Sidor byggs av block: text, rubriker, bilder, knappar, vanliga frågor och videor. Varje sida får automatiskt sökmotorvänliga rubriker, beskrivningar, strukturerad data och en plats i sitemap.",
        'next_heading' => 'Nästa steg',
        'next' => "- Lägg till ditt mät-ID för Google Analytics 4 under **Inställningar**\n- Skriv en metabeskrivning för den här sidan\n- Skapa dina första sidor",
    ],
];
