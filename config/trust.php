<?php

/*
| Scam and fake-buyer protection (Sprint 17.5). Throwaway email services: buyers using them get a
| plain warning for the seller, never a block. Extend the list as new services appear.
*/

return [
    'disposable_domains' => [
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'sharklasers.com', 'grr.la', '10minutemail.com', '10minutemail.net', 'temp-mail.org',
        'tempmail.com', 'tempmail.net', 'tempmailo.com', 'temp-mail.io', 'throwawaymail.com', 'yopmail.com', 'yopmail.net', 'getnada.com', 'nada.email',
        'trashmail.com', 'trashmail.net', 'dispostable.com', 'maildrop.cc', 'mintemail.com', 'mohmal.com', 'fakeinbox.com', 'emailondeck.com',
        'mailnesia.com', 'moakt.com', 'tmail.ws', 'tmpmail.org', 'tmpmail.net', 'burnermail.io', 'spamgourmet.com', 'mytemp.email', 'inboxkitten.com',
        'discard.email', 'mailcatch.com', 'mail.tm', 'linshiyouxiang.net', 'cs.email', 'fakemail.net', 'emailfake.com', 'luxusmail.org',
    ],

    /** Reports from one person in a day, so the button can't be used to harass. */
    'reports_per_day' => 10,
];
