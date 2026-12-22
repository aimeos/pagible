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
];
