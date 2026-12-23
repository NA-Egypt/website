<?php

return [

    /*
    | Where operational alerts go: the hourly error digest, the daily
    | failed-jobs report and WhatsApp line outages. Leave empty to turn all off.
    */
    'alert_email' => env('OPS_ALERT_EMAIL'),

    /*
    | Most distinct errors listed in one digest email (the rest are counted).
    */
    'digest_max_items' => 25,

];
