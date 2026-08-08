<?php

declare(strict_types=1);

return [

    'name' => 'ING Pay',
    'remarks' => 'Zapłać BLIKiem, przelewem lub kartą przez ING Pay',

    'transaction_title' => 'Zamówienie :order',

    'method' => [
        'blik' => 'BLIK',
        'pbl' => 'Przelew online (pay-by-link)',
        'card' => 'Karta płatnicza',
        'gpay' => 'Google Pay',
        'applepay' => 'Apple Pay',
        'imoje_paylater' => 'Zapłać później',
    ],

    'select' => [
        'heading' => 'Wybierz sposób płatności',
        'subheading' => 'Przekierujemy Cię do ING Pay, aby dokończyć płatność.',
        'blik_code' => 'Kod BLIK',
        'blik_code_help' => 'Otwórz aplikację swojego banku i przepisz 6-cyfrowy kod.',
        'continue' => 'Dalej',
        'invalid_method' => 'Ta metoda płatności jest niedostępna.',
        'gateway_error' => 'Nie udało się połączyć z ING Pay. Spróbuj ponownie za chwilę lub wybierz inną metodę płatności.',
    ],

];
