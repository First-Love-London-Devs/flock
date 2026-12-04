<?php

return [

    /*
     * Bank accounts shown on the BENMP form when "Bank" is picked, keyed by the
     * host the form is pinned to (Benmp::domain). Each region pays into its own
     * accounts, so a form that isn't listed here shows none.
     *
     * 'copy' => false marks a line that tells people what to write themselves.
     */
    'bank_accounts' => [
        'fl-eurozone.church-stack.com' => [
            'France' => [
                ['label' => 'Account name', 'value' => 'Healing Jesus Campaign France'],
                ['label' => 'IBAN', 'value' => 'FR60 3000 2076 3300 0023 0515 J68'],
            ],
            'Rest of Europe' => [
                ['label' => 'Account name', 'value' => 'Lighthouse Chapel Int.'],
                ['label' => 'IBAN', 'value' => 'CH20 0900 0000 8995 9621 6'],
                ['label' => 'Address', 'value' => 'Birgistrasse 7, 8304 Wallisellen'],
                ['label' => 'Reference', 'value' => 'Denomination and city', 'copy' => false],
            ],
        ],
    ],

];
