<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Areas where permissions decide access
    |--------------------------------------------------------------------------
    |
    | Empty: role names decide, as they always have, and any case where the
    | permission would answer differently is written to storage/logs/access.
    | An area listed here (for example "literature") goes by permissions; take
    | it out again to go back. See App\Services\AccessRules.
    |
    */

    'by_permission' => array_values(array_filter(array_map('trim', explode(',', (string) env('ACCESS_BY_PERMISSION', ''))))),

];
