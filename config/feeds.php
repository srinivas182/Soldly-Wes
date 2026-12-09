<?php

/*
| Sprint 13.3: scheduled feeds.
*/
return [
    /* Used until the Reserve Bank's first daily rate has been fetched. */
    'fallback_aud_usd' => (float) env('FEEDS_FALLBACK_AUD_USD', 0.65),
    /* Withdrawn and sold listings stay in a feed this long, then drop out. */
    'tail_days' => 30,
    /* Failures in a row before the agency is emailed. */
    'alert_after' => 3,
];
