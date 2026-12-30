<?php

declare(strict_types=1);

// Bcrypt solo considera los primeros 72 bytes de la contraseña (docs/adr/0002).
return [
    'driver' => 'argon2id',

    'argon' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => true,
    ],
];
