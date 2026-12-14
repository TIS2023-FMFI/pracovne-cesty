<?php

return [

    /*
    | The user whose SPP symbols print an EMPTY grantee ("pi" / "grantee") field on the control sheet and the
    | compensation agreement, so that it is filled in by hand: the secretary of the faculty is used as the
    | grantee of such symbols. Any other grantee is printed by name.
    */
    'spp_symbol_without_grantee_user_id' => (int) env('CESTY_SPP_WITHOUT_GRANTEE_USER_ID', 13),

];
