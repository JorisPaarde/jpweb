<?php

/**
 * Config voor schilders offline-conversies (fase 2).
 *
 * Plaats BUITEN de webroot, bijvoorbeeld:
 *   /home/jpwebcreation/private/schilders-ads-config.php
 *
 * Standaard blijft alles uit (enabled=false) en dry_run=true.
 * Zet enabled pas aan nadat secrets, opslagmap en tests kloppen.
 *
 * Geen secrets in git.
 */

declare(strict_types=1);

return [
    // Master switch: false = sync doet niets behalve statusrapport.
    'enabled' => false,
    // true = geen echte uploads naar Google/Meta; wel Rompslomp-lezen als token staat.
    'dry_run' => true,

    // Opslag buiten webroot (map mode 0700, bestand 0600).
    // Productie: /home/jpwebcreation/private/schilders-leads
    // Test (test.jpwebcreation.nl): code forceert /home/jpwebcreation/private/test/schilders-leads
    // en dry_run=true, zodat test nooit echte conversies stuurt of productiedata raakt.
    'leads_dir' => '/home/jpwebcreation/private/schilders-leads',
    // Bewaartermijn in dagen na ontvangen_op (ook zonder klantstatus).
    'retention_days' => 180,

    // Token voor GET/POST /api/schilders-offline.php (zelfde stijl als runner_token).
    // Minimaal 32 tekens. Leeg = HTTP-endpoint geweigerd; CLI blijft werken.
    'sync_token' => '',

    // Google Ads offline actie "Afgeronde aanvraag (offline)".
    'google' => [
        'customer_id' => '1896497464',
        'conversion_action_id' => '7964942340',
        // true = PHP-sync uploadt niet naar Google; externe connector via CLI
        // google_export / google_check / google_ack. Meta CAPI blijft onafhankelijk.
        'external' => false,
        'developer_token' => '',
        'oauth_client_id' => '',
        'oauth_client_secret' => '',
        'oauth_refresh_token' => '',
        // Optioneel: MCC login-customer-id als de OAuth-user via een manager werkt.
        'login_customer_id' => '',
        // Configureerbaar; v18 is verlopen — standaard v26.
        'api_version' => 'v26',
    ],

    // Meta: aparte aankoopmelding (Purchase), niet opnieuw Lead.
    // Pixel-id is publiek (JP Web Creation). Het CAPI-access_token is geheim:
    // alleen hier in $HOME/private/schilders-ads-config.php zetten (mode 600),
    // nooit in git, nooit in de webroot, nooit in logs.
    'meta' => [
        'pixel_id' => '1714283113475920',
        'access_token' => '',
        'event_name' => 'Purchase',
        'api_version' => 'v21.0',
        // Alleen voor tests in Events Manager; leeg in productie.
        'test_event_code' => '',
    ],

    // Rompslomp (alleen lezen): goedgekeurde/gefactureerde offertes → klant.
    'rompslomp' => [
        'base_url' => 'https://api.rompslomp.nl',
        'company_id' => '',
        'api_token' => '',
        // Offerte telt mee als een regelomschrijving een van deze woorden bevat (hoofdletterongevoelig).
        // Leeg = elke goedgekeurde offerte van het matched contact telt.
        'product_keywords' => [
            'profielbeheer',
            'digitale opname',
            'plek- en profielcheck',
            'google-bedrijfsprofiel',
        ],
    ],
];
