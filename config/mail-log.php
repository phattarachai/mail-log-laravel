<?php

declare(strict_types=1);
use Phattarachai\MailLogLaravel\Http\Middleware\Authorize;

return [
    // Parsed with FILTER_VALIDATE_BOOL so MAIL_LOG_ENABLED=1 / "true" / "on" all enable capture.
    'enabled' => filter_var(env('MAIL_LOG_ENABLED', default: true), FILTER_VALIDATE_BOOL),

    // The database connection Mail Log's tables live on. null = the app's default connection.
    // Set it when the default changes at runtime (a database per tenant) and the log should stay in one place.
    'connection' => env('MAIL_LOG_DB_CONNECTION'),

    // false = the package's migrations are not loaded; publish them (mail-log-migrations) and run them your own way,
    // e.g. when `php artisan migrate` runs once per tenant database.
    'migrations' => filter_var(env('MAIL_LOG_MIGRATIONS', default: true), FILTER_VALIDATE_BOOL),

    'tables' => [
        'groups' => env('MAIL_LOG_TABLE_GROUPS', 'mail_log_groups'),
        'events' => env('MAIL_LOG_TABLE_EVENTS', 'mail_logs'),
        'associations' => env('MAIL_LOG_TABLE_ASSOCIATIONS', 'mail_log_associations'),
    ],

    // Prunable retention applied to GROUPS keyed on updated_at — events cascade-delete via FK.
    // null = never prune.
    'retention_days' => env('MAIL_LOG_RETENTION_DAYS', 365),

    // A send that never confirms (MessageSent) stays Pending. Rows still Pending after this
    // many minutes are settled as Failed by `php artisan mail-log:settle-stale` — schedule it.
    'pending_timeout_minutes' => (int) env('MAIL_LOG_PENDING_TIMEOUT_MINUTES', 15),

    // The group stores the FIRST send's body as its preview. Mail without the HasMailLog
    // trait (password reset, email verification, magic links) carries one recipient's
    // secret URL, so the stored html/text body is masked with these patterns before saving.
    // The raw-path body hash applies the same patterns (even when disabled) so groups stay stable.
    'redact' => [
        'enabled' => filter_var(env('MAIL_LOG_REDACT_BODIES', default: true), FILTER_VALIDATE_BOOL),

        // pattern => replacement, applied in order with preg_replace().
        'patterns' => [
            // ?token=… &signature=… &amp;expires=… (query values, raw or HTML-escaped)
            '/([?&;](?:token|signature|expires|_token|code|hash|otp)=)[^&"\'\s<>]+/i' => '$1[redacted]',
            // /password/reset/{token}, /reset-password/{token}
            '#(/(?:password/reset|reset-password)/)[^/?&"\'\s<>]+#i' => '$1[redacted]',
            // /email/verify/{id}/{hash}, /verify-email/{id}/{hash}
            '#(/(?:email/verify|verify-email)/[^/?&"\'\s<>]+/)[^/?&"\'\s<>]+#i' => '$1[redacted]',
        ],
    ],

    'attachments' => [
        'disk' => env('MAIL_LOG_ATTACHMENT_DISK'),
        'collection' => 'attachments',
        'max_bytes_each' => (int) env('MAIL_LOG_ATTACHMENT_MAX_BYTES', 10 * 1024 * 1024),
    ],

    'fingerprint' => [
        // Inputs included in the fingerprint when no per-mailable override is set.
        // Order doesn't matter — Fingerprinter sorts before hashing.
        // Values: 'class' | 'notification_class' | 'model' | 'hints' | 'subject' | 'body' | 'mailer'.
        'default_mode' => ['class', 'model'],

        // Regex patterns applied to body BEFORE hashing — only relevant on the
        // raw-mail fallback path (Mail::raw / Mail::send('view.name', ...) without a class).
        'body_strip_patterns' => [
            '/([?&])(token|signature|expires|_token)=[^&"\'\s<>]+/i',
            '/\/verify-email\/\d+\/[A-Za-z0-9]+/i',
            '/\/password\/reset\/[A-Za-z0-9]+/i',
            '/\b\d{4}-\d{2}-\d{2}[T\s]\d{2}:\d{2}(:\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?\b/',
        ],

        // Cap on recipients stored in a single event row's to/cc/bcc — protects
        // against malformed mailables blowing up the json column.
        'max_recipients_per_event' => (int) env('MAIL_LOG_MAX_RECIPIENTS_PER_EVENT', 200),
    ],

    'ui' => [
        'path' => env('MAIL_LOG_UI_PATH', 'mail-log'),
        'middleware' => ['web', Authorize::class],
        'auth_default' => 'debug-only',
        'page_size' => (int) env('MAIL_LOG_UI_PAGE_SIZE', 25),
        'brand' => env('MAIL_LOG_UI_BRAND', 'Mail Log'),

        // Link back to the host application (rendered top-left of the header).
        //   null / unset → defaults to url('/') (host app home).
        //   false        → hides the link entirely.
        //   string       → uses that URL verbatim.
        'back_link' => [
            'url' => env('MAIL_LOG_UI_BACK_URL'),
            'label' => env('MAIL_LOG_UI_BACK_LABEL', 'Back to app'),
        ],
    ],

    'morph_alias' => env('MAIL_LOG_MORPH_ALIAS', 'mail_log_group'),

    // Resend a logged send from the dashboard or `mail-log:resend`. Only sends of Mailables
    // that opt in with mailLogResendable() can be resent: the Mailable is stored (encrypted,
    // models as identifiers) and rendered fresh, so links and content are current.
    'resend' => [
        'enabled' => filter_var(env('MAIL_LOG_RESEND_ENABLED', default: true), FILTER_VALIDATE_BOOL),

        // Stored Mailables larger than this are skipped (that send can't be resent).
        'max_payload_bytes' => (int) env('MAIL_LOG_RESEND_MAX_PAYLOAD_BYTES', 64 * 1024),
    ],

    // Open and click tracking, off by default: it changes the mail that is sent. Opens come from a 1x1 image
    // (mail apps that load images through a proxy or ahead of time count as opens too); clicks go through a
    // signed redirect, so the route never sends anyone to a link that wasn't in the mail.
    'tracking' => [
        'enabled' => filter_var(env('MAIL_LOG_TRACKING', default: false), FILTER_VALIDATE_BOOL),
        'opens' => filter_var(env('MAIL_LOG_TRACK_OPENS', default: true), FILTER_VALIDATE_BOOL),
        'clicks' => filter_var(env('MAIL_LOG_TRACK_CLICKS', default: true), FILTER_VALIDATE_BOOL),
        'path' => env('MAIL_LOG_TRACKING_PATH', 'mail-log/t'),

        // Base URL of the tracking links, e.g. https://mail.example.com. null = the app's URL when the mail is built.
        'url' => env('MAIL_LOG_TRACKING_URL'),
        'middleware' => ['throttle:120,1'],
    ],

    'test_send' => [
        'enabled' => filter_var(env('MAIL_LOG_TEST_SEND_ENABLED', default: true), FILTER_VALIDATE_BOOL),
    ],
];
