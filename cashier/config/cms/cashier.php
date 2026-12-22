<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


return [
    // Days after which purchase history entries are deleted by the scheduled "model:prune"
    // command, NULL or less than one keeps them. Entries of deleted users are removed
    // with the user, payments received afterwards are kept as ignored entries.
    'retention' => env( 'CMS_CASHIER_RETENTION' ),

    // Calculates taxes in the checkout (Stripe only, requires Stripe Tax)
    'tax' => (bool) env( 'CMS_CASHIER_TAX', false ),

    // Creates invoices for one-time payments, subscriptions always get invoices (Stripe only, NULL
    // creates them if taxes are calculated because businesses need them for the reverse charge)
    'invoices' => env( 'CMS_CASHIER_INVOICES' ),

    // Translation key or text of the required checkbox for accepting your terms in the checkout,
    // e.g. with the waiver of the EU right of withdrawal for digital content, empty for no checkbox
    // (Stripe only, requires the terms URL in the public details of the Stripe account)
    'terms' => env( 'CMS_CASHIER_TERMS', '' ),
];
