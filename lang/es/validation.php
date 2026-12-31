<?php

declare(strict_types=1);

// Solo las reglas en uso. Añade aquí el mensaje de cada regla nueva.
return [
    'email' => 'Escribe un correo válido.',
    'enum' => 'Elige un valor válido.',
    'integer' => 'Debe ser un número entero.',
    'max' => ['numeric' => 'No puede ser mayor que :max.', 'string' => 'No puede superar :max caracteres.'],
    'min' => ['numeric' => 'No puede ser menor que :min.'],
    'not_regex' => 'Contiene caracteres no admitidos.',
    'required' => 'Este dato es obligatorio.',
    'string' => 'Debe ser un texto.',
];
