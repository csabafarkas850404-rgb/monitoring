<?php

return [
    // A kivételek rögzítése (reported_errors) - lásd
    // App\Providers\ErrorReportingServiceProvider és
    // App\Support\ErrorReporting\ExceptionRecorder.
    'enabled' => env('ERROR_REPORTER_ENABLED', true),

    // A 10 percenkénti összefoglaló parancsok (error-reporter:send-summary,
    // error-reporter:send-sub-summary) ütemezése, lásd routes/console.php. A
    // címzett a többi üzemeltetési riasztással közös MAIL_ERROR_ADDRESSES
    // (config('mail.error_addresses')). Alapból BE van kapcsolva (az infra
    // nem állít be ilyen env-et, éles környezetben ezért korábban sosem futott):
    // MAIL_ERROR_ADDRESSES nélkül a parancsok nem küldenek semmit.
    'commands_enabled' => env('ERROR_REPORTER_COMMANDS_ENABLED', true),

    // Az összefoglaló parancsok futási intervalluma percben (1-60; az ütemezés cron-
    // kifejezése és az első futás ablaka is ebből jön, lásd App\Support\ErrorReporting\
    // SummaryWindow) - a 60 osztóit érdemes választani (5, 10, 15, 20, 30, 60).
    'summary_interval_minutes' => (int) env('ERROR_REPORTER_SUMMARY_INTERVAL_MINUTES', 10),

    // Kimaradt futások (deploy, átfedés, régióváltás) után legfeljebb ennyi percet néz
    // vissza az összefoglaló (alapból 1 nap); az ennél régebbi sorok nem kerülnek bele.
    'summary_max_lookback_minutes' => (int) env('ERROR_REPORTER_SUMMARY_MAX_LOOKBACK_MINUTES', 1440),

    // Queue jobnál az újrapróbálandó (visszatett) kivétel csak ettől a próbálkozástól
    // kerül a reported_errors-ba, addig csak a naplókba - lásd ExceptionRecorder.
    'job_retry_record_after_attempts' => (int) env('ERROR_REPORTER_JOB_RETRY_RECORD_AFTER_ATTEMPTS', 5),

    // A napi model:prune ennyi nap után törli a lezárt hibákat (reported_errors, a
    // feliratkozásaikkal együtt) és naplózott eseményeket (logged_events), valamint a
    // ennyi ideje nem látott figyelmeztetés-szintű eseményeket, amelyeket senki nem zár le.
    // A nyitott hibák (error+) sosem törlődnek. Lásd ReportedError/LoggedEvent::prunable().
    'prune_after_days' => (int) env('ERROR_REPORTER_PRUNE_AFTER_DAYS', 90),
];
