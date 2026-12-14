<?php

return [

    /*
    | The user whose SPP symbols print an EMPTY grantee ("pi" / "grantee") field on the control sheet and the
    | compensation agreement, so that it is filled in by hand: the secretary of the faculty is used as the
    | grantee of such symbols. Any other grantee is printed by name.
    */
    'spp_symbol_without_grantee_user_id' => (int) env('CESTY_SPP_WITHOUT_GRANTEE_USER_ID', 13),

    /*
    | Proxies whose X-Forwarded-* headers are believed. On production the public address /cesty is the main
    | Apache on the same machine, forwarding to this application on localhost:8097 (question O41). Without
    | it every visitor has the proxy's address, and the limits on login attempts lump all people together.
    | Comma-separated addresses or ranges; both loopback addresses, as localhost may resolve to either.
    */
    'trusted_proxies' => array_values(array_filter(
        array_map('trim', explode(',', env('CESTY_TRUSTED_PROXIES') ?: '127.0.0.1,::1'))
    )),

    /*
    | Personal number (users.personal_id in Pritomnost) of the person who approves business trips and work from home
    | there; Pritomnost keeps the same value in $request_validators of its include/config.php. They get the e-mail
    | asking to approve the absences a confirmed trip writes. Default = the value used on the production server.
    */
    // An empty value would match nobody and silently stop the approval e-mails, so it means the default too.
    'absence_approver_personal_id' => (string) (env('CESTY_ABSENCE_APPROVER_PERSONAL_ID') ?: '10700490'),

];
