<?php
/**
 * Configuration de l'application.
 *
 * Pour ne pas versionner les identifiants, copiez ce fichier en
 * config.local.php et modifiez-y les valeurs : config.local.php est lu en
 * dernier et écrase ce qui est défini ici.
 */

$config = [
    'app' => [
        'name'     => 'BNA Assurances',
        'url'      => 'http://localhost:8000',
        'locale'   => 'fr',
        'debug'    => true,
        'timezone' => 'Africa/Tunis',
    ],

    'db' => [
        // Renseignez ici la connexion à votre serveur PostgreSQL.
        'host'     => 'localhost',
        'port'     => 5432,
        'database' => 'postgres',
        'schema'   => 'bna_php',
        'user'     => 'postgres',
        'password' => '',
        'sslmode'  => 'prefer',
    ],

    'mail' => [
        // Sans clé API, le lien de réinitialisation est écrit dans
        // storage/logs/mail.log au lieu d'être envoyé.
        'resend_api_key' => '',
        'from'           => 'BNA Assurances <onboarding@resend.dev>',
    ],

    'security' => [
        // Durée du cookie « Se souvenir de moi ».
        'remember_days'     => 30,
        // Durée de validité d'un lien de réinitialisation.
        'reset_token_hours' => 1,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        foreach ($override as $section => $values) {
            $config[$section] = array_merge($config[$section] ?? [], $values);
        }
    }
}

return $config;
