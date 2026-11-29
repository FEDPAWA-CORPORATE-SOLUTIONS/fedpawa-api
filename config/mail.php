<?php

// ============================================================================
// Chargement de mail.env comme source de secours pour les variables SMTP/IMAP.
// Les identifiants définis dans mail.env (ex: MAIL_HOST=mail.privatemail.com)
// ne sont lus par aucun service par défaut : seul ImapMailService les charge,
// et uniquement pour la réception IMAP. Ce bloc les met dans l'environnement
// avant que config/mail.php ne les lise via env(), afin que le mailer sortant
// (Laravel Mail facade) puisse les utiliser pour envoyer de vrais courriels.
// ============================================================================
$__mailEnvPath = base_path('mail.env');
if (file_exists($__mailEnvPath)) {
    $__lines = file($__mailEnvPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($__lines as $__line) {
        $__line = trim($__line);
        if ($__line === '' || strpos($__line, '#') === 0 || strpos($__line, '=') === false) {
            continue;
        }
        [$__key, $__value] = explode('=', $__line, 2);
        $__key = trim($__key);
        $__value = trim($__value);
        if (preg_match('/^["\'](.*)["\']$/', $__value, $__m)) {
            $__value = $__m[1];
        }
        // Ne pas écraser une variable déjà définie dans .env ou l'environnement serveur
        if (!env($__key)) {
            $_ENV[$__key] = $__value;
            $_SERVER[$__key] = $__value;
        }
    }
    unset($__lines, $__line, $__key, $__value, $__m);
}
unset($__mailEnvPath);
// ============================================================================

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Garde-fou e-mails transactionnels (BRIEF-B3)
    |--------------------------------------------------------------------------
    |
    | Free tier Resend : 100 e-mails/jour (jour calendaire UTC). Compteur
    | applicatif côté EmailService ; au-delà, l'e-mail est sauté avec le motif
    | tracé `limite_quotidienne` (l'événement in-app/push reste). Configurable
    | via EMAIL_DAILY_LIMIT (placeholder commenté dans .env, défaut 100).
    |
    */
    'daily_limit' => (int) env('EMAIL_DAILY_LIMIT', 100),

];
