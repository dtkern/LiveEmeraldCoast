<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| LiveEmeraldCoast
|--------------------------------------------------------------------------
|
| Settings of the guide that are not secrets. Each later section of this
| file is introduced by the task that needs it.
|
*/

return [

    /** Dates are stored in UTC and shown in this zone (all five counties are Central). */
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'America/Chicago'),

];
