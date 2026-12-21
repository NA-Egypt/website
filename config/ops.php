<?php

return [

    /*
    | Where operational alerts go: the hourly error digest and the daily
    | failed-jobs report. Leave empty to turn both off.
    */
    'alert_email' => env('OPS_ALERT_EMAIL'),

    /*
    | Most distinct errors listed in one digest email (the rest are counted).
    */
    'digest_max_items' => 25,

];
