<?php

/*
 * How the course material is protected from being taken whole. Each measure
 * and its reason: docs/proteccion-contenido.md.
 */
return [

    // The invisible mark of the reader in every text served (ContentFingerprint).
    'fingerprint' => filter_var(env('CONTENT_FINGERPRINT', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // The key of the mark's check. Without it the application's key is used,
    // and a copy made before APP_KEY changes is read only while the old key
    // is listed in APP_PREVIOUS_KEYS. Set once, never changed.
    'fingerprint_key' => env('CONTENT_FINGERPRINT_KEY'),

    // Requests for course material per student: a person reading never comes
    // near these; a script copying the course does.
    'per_minute' => (int) env('CONTENT_PER_MINUTE', 40),
    'per_hour' => (int) env('CONTENT_PER_HOUR', 400),

    // Distinct pages of material opened in 24 hours above which the owner is
    // told (an audit entry "content.unusual_reading"). Nothing is blocked: a
    // keen student may read a lot in a day.
    'daily_alert' => (int) env('CONTENT_DAILY_ALERT', 120),

];
