<?php

return [

    /*
    | The user whose SPP symbols print an EMPTY grantee ("pi" / "grantee") field on the control sheet and the
    | compensation agreement, so that it is filled in by hand: the secretary of the faculty is used as the
    | grantee of such symbols. Any other grantee is printed by name.
    */
    'spp_symbol_without_grantee_user_id' => (int) env('CESTY_SPP_WITHOUT_GRANTEE_USER_ID', 13),

    /*
    | Personal number (users.personal_id in Pritomnost) of the person who approves business trips and work from home
    | there; Pritomnost keeps the same value in $request_validators of its include/config.php. They get the e-mail
    | asking to approve the absences a confirmed trip writes. Default = the value used on the production server.
    */
    // An empty value would match nobody and silently stop the approval e-mails, so it means the default too.
    'absence_approver_personal_id' => (string) (env('CESTY_ABSENCE_APPROVER_PERSONAL_ID') ?: '10700490'),

];
