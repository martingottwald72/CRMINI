<?php
// Standardwerte. Geheimnisse und Produktionswerte gehören in config/app.local.php (nicht im Repo, nicht im Release).
return [
    'env' => 'dev',                       // dev | test | prod
    'version' => is_file(CRMINI_ROOT . '/VERSION.php') ? require CRMINI_ROOT . '/VERSION.php' : '0.1.0-dev',
    'url' => 'http://127.0.0.1:8080',     // Basis-URL für Links in E-Mails (prod: https://…)
    'db' => [
        'dsn' => 'sqlite:' . CRMINI_ROOT . '/storage/dev.sqlite',
        'user' => null,
        'pass' => null,
    ],
    'storage' => CRMINI_ROOT . '/storage',
    'session' => [
        'name' => 'crmini_sid',
        'idle_seconds' => 7200,
        'absolute_seconds' => 43200,
        'secure' => false,                // prod: true (wird bei env=prod erzwungen)
    ],
    'mail' => [
        'transport' => 'log',             // log (Datei in storage/mail) | smtp
        'from' => 'crm@example.com',
        'from_name' => 'CRMini',
        'smtp' => ['host' => '', 'port' => 587, 'user' => '', 'pass' => '', 'encryption' => 'starttls'],
    ],
    'invitation_ttl_hours' => 72,
    // Betriebsaufrufe ohne Kommandozeile (Shared Hosting, E-027): Cronjob /_ops/tick und Migration /_ops/migrate.
    // Leer = abgeschaltet (404). Mindestens 32 Zeichen, nur in app.local.php setzen.
    // Der Schlüssel ist auch die zweite Bestätigung beim endgültigen Löschen eines Mandanten (E-034);
    // dessen Sicherung unter storage/backups/tenants entfernt tick nach tenant_backup_days Tagen.
    'ops' => ['key' => '', 'tenant_backup_days' => 30],
    // Datenschutzerklärung (Pflicht für App-Store-Einreichung, Richtlinie 5.1.1(i)): eigene URL oder Angaben für /datenschutz
    'privacy' => [
        'url' => '',                      // gesetzt → /datenschutz leitet dorthin weiter
        'controller' => '',               // Verantwortlicher (Name, Anschrift) – vor Produktivbetrieb in app.local.php setzen
        'contact' => '',                  // Kontakt für Datenschutzanfragen (E-Mail)
    ],
    'timezone_default' => 'Europe/Berlin',
    // Startmandanten (werden beim ersten Seed/Deployment verwendet)
    'start' => [
        'consultancy_name' => 'Mein Beratungshaus',
        'consultancy_slug' => 'beratung',
        'demo_name' => 'Tom Kyle - der Fachmarkt für Piratenbedarf',
        'demo_slug' => 'tom-kyle-demo',
        'admin_email' => '',              // Martins bestätigte Adresse – vor erstem Deployment setzen
    ],
];
