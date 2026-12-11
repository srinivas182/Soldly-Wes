<?php

/*
| Sprint 12.5: just-listed and just-sold campaigns.
*/
return [
    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'graph' => env('META_GRAPH_URL', 'https://graph.facebook.com/v21.0'),
        'dialog' => env('META_DIALOG_URL', 'https://www.facebook.com/v21.0/dialog/oauth'),
        'scopes' => ['pages_show_list', 'pages_manage_posts', 'pages_read_engagement', 'read_insights', 'instagram_basic', 'instagram_content_publish', 'business_management'],
    ],
    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'api' => env('LINKEDIN_API_URL', 'https://api.linkedin.com'),
        'auth' => env('LINKEDIN_AUTH_URL', 'https://www.linkedin.com/oauth/v2'),
        'scopes' => ['w_organization_social', 'r_organization_social', 'rw_organization_admin'],
    ],

    /* Defaults for each moment until the agency changes them (decision 6). */
    'defaults' => [
        'just_listed' => ['approval' => 'agent', 'channels' => ['facebook', 'instagram', 'linkedin', 'email'], 'audience' => ['groups' => ['buyers', 'past_vendors'], 'nearby' => false]],
        'price_update' => ['approval' => 'off', 'channels' => ['facebook', 'instagram'], 'audience' => ['groups' => ['buyers'], 'nearby' => false]],
        'open_home' => ['approval' => 'off', 'channels' => ['facebook', 'instagram'], 'audience' => ['groups' => ['buyers'], 'nearby' => false]],
        'under_offer' => ['approval' => 'off', 'channels' => ['facebook', 'instagram'], 'audience' => ['groups' => ['buyers'], 'nearby' => false]],
        'sold' => ['approval' => 'agent', 'channels' => ['facebook', 'instagram', 'linkedin', 'email'], 'audience' => ['groups' => ['past_vendors', 'appraisals'], 'nearby' => true]],
    ],
    'channels' => ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'email' => 'Email', 'sms' => 'SMS'],
    'groups' => ['buyers' => 'Buyers on your database', 'past_vendors' => 'Past and current vendors', 'appraisals' => 'People who asked for an appraisal'],
    /* SMS is only for these moments (decision 6). */
    'sms_moments' => ['just_listed', 'open_home'],
    /* SoldSolo's fee on letterbox drops, as a share of the partner's price. */
    'letterbox_fee_percent' => 10,
    /* Social results are refreshed for this many days after posting. */
    'metrics_days' => 7,
];
