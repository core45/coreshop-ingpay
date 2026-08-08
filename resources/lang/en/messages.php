<?php

declare(strict_types=1);

return [

    'name' => 'ING Pay',
    'remarks' => 'Pay with BLIK, your bank, or a card via ING Pay',

    'transaction_title' => 'Order :order',

    'method' => [
        'blik' => 'BLIK',
        'pbl' => 'Bank transfer (pay-by-link)',
        'card' => 'Card',
        'gpay' => 'Google Pay',
        'applepay' => 'Apple Pay',
        'imoje_paylater' => 'Pay later',
    ],

    'select' => [
        'heading' => 'Choose how to pay',
        'subheading' => 'You will be taken to ING Pay to finish the payment.',
        'blik_code' => 'BLIK code',
        'blik_code_help' => 'Open your banking app and enter the 6-digit code it shows.',
        'continue' => 'Continue',
        'invalid_method' => 'That payment option is not available.',
        'gateway_error' => 'We could not reach ING Pay. Please try again in a moment or choose another payment method.',
    ],

];
