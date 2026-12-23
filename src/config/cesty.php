<?php

return [

    /*
    | The user whose SPP symbols print an EMPTY grantee ("pi" / "grantee") field on the control sheet and the
    | compensation agreement, so that it is filled in by hand: the secretary of the faculty is used as the
    | grantee of such symbols. Any other grantee is printed by name.
    */
    'spp_symbol_without_grantee_user_id' => (int) env('CESTY_SPP_WITHOUT_GRANTEE_USER_ID', 13),

    /*
    | Proxies whose X-Forwarded-For header (the visitor's address, nothing else: task 1.4.7) is believed.
    | On production the public address /cesty is the main Apache on the same machine, forwarding to this
    | application on localhost:8097 (question O41). Without
    | it every visitor has the proxy's address, and the limits on login attempts lump all people together.
    | Comma-separated addresses or ranges; both loopback addresses, as localhost may resolve to either.
    */
    'trusted_proxies' => array_values(array_filter(
        array_map('trim', explode(',', env('CESTY_TRUSTED_PROXIES') ?: '127.0.0.1,::1'))
    )),

    /*
    | The address people open the application at, without a trailing slash: on production
    | https://kempelen.dai.fmph.uniba.sk/cesty. The main Apache rewrites the application's own address
    | (http://localhost:8097) only in the links and forms of a page, so every link in an e-mail and every
    | address JavaScript reads (uploading and removing files) is built on this one.
    | Empty: links stay as the application builds them (development).
    */
    'public_url' => env('CESTY_PUBLIC_URL'),

    /*
    | Where people with an account in Pritomnost change their password.
    */
    'pritomnost_profile_url' => 'https://pritomnost.dai.fmph.uniba.sk/profile.php',

    /*
    | The deadlines the application counts with, read through App\Support\Deadlines. They apply until the
    | secretariat stores its own on the page "Zoznamy a lehoty".
    |
    | report_due_days: the report on a trip is due this many days after the trip ends, as the
    |   Compensation Agreement states (question O42).
    | report_deadline_reminder_after_days: the traveller is reminded to file the report this many days
    |   after the trip ended; the reminder says how many of the report_due_days are left.
    | domestic_notice_working_days, foreign_notice_working_days: a trip should be planned at least this many
    |   working days before its start, at home and abroad; a later one is stored with a warning.
    | invitation_valid_days: an invitation link to register is valid this many days.
    */
    'deadlines' => [
        'report_due_days' => 10,
        'report_deadline_reminder_after_days' => 7,
        'domestic_notice_working_days' => 4,
        'foreign_notice_working_days' => 11,
        'invitation_valid_days' => 7,
    ],

];
