<?php

declare(strict_types=1);

namespace App\Http\Errors;

use RuntimeException;

/** Error previsto por el contrato. Los módulos la lanzan y el formato se aplica en un solo lugar. */
final class ApiException extends RuntimeException
{
    /** @param  array<string, mixed>  $details  Visible para quien llama: no incluyas datos internos. */
    public function __construct(
        public readonly ErrorCode $error,
        public readonly array $details = [],
    ) {
        parent::__construct($error->value);
    }
}
