<?php

/*
| Defaults for platform settings. The super admin can override these in the back office
| (stored in platform_settings). Never put secrets here.
*/

return [

    'savings' => [
        /** Typical agent commission used by the savings calculator (2.5%). */
        'commission_rate' => 0.025,
        /** Seller package the calculator compares against. */
        'compare_package' => 'plus',
        /** Starting sale price on the slider, in dollars. */
        'default_price' => 850000,
    ],

    'agencies' => [
        /** Real partner agencies are shown on the home page once at least this many are active. */
        'min_to_show' => 3,
    ],

];
