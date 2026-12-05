<?php

declare(strict_types=1);

return [
    /*
     * The assignment lock (ADR 0055): a position opened for a placement locks
     * again on its own when no employee was placed on it within this many days.
     * 0 keeps an opening until it is used or closed by hand.
     */
    'unlock_expiry_days' => (int) env('POSITION_UNLOCK_EXPIRY_DAYS', 7),
];
