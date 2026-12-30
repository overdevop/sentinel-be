<?php

declare(strict_types=1);

// El frontend y la API comparten origen (docs/adr/0002). Sin rutas, Laravel no añade ningún encabezado CORS;
// su configuración predeterminada permite leer la API desde cualquier sitio.
return [
    'paths' => [],
];
