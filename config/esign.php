<?php

/*
| Sprint 8.4: electronic signing. Finished documents are sealed with SoldSolo's document-signing
| certificate. In production this is a certificate from a CA on the Adobe Approved Trust List, so
| Adobe shows the seal as valid (Sprint 8 decision 4). Without one (development and tests), a
| self-signed certificate is made and kept in storage: the seal still shows any change, but
| Adobe marks the signer as unknown.
*/

return [
    /* PEM text (or base64 of it) for the certificate, its private key and any intermediate certificates. */
    'certificate' => env('ESIGN_CERTIFICATE'),
    'private_key' => env('ESIGN_PRIVATE_KEY'),
    'key_password' => env('ESIGN_KEY_PASSWORD'),
    'chain' => env('ESIGN_CHAIN'),

    /* The words each signer agrees to before signing. Changing them changes what new signers see; signed records keep the words used. */
    'consent' => 'I agree to sign this document electronically. My electronic signature identifies me and shows I intend to be bound by this document, in the same way as a handwritten signature.',

    /* Reminders to signers who haven't signed: after this many hours, at most this many times. */
    'remind_after_hours' => 48,
    'max_reminders' => 3,
];
