<?php

declare(strict_types=1);

namespace ErpPyme\Core;

use RuntimeException;

/**
 * Error de validación. El router lo responde como 422 con el detalle por campo.
 */
final class ErrorValidacion extends RuntimeException
{
    /** @param array<string,string> $campos */
    public function __construct(
        string $mensaje,
        private readonly array $campos = [],
        private readonly string $codigo = 'VALIDACION'
    ) {
        parent::__construct($mensaje);
    }

    public static function campo(string $campo, string $mensaje): self
    {
        return new self($mensaje, [$campo => $mensaje]);
    }

    /** @return array<string,string> */
    public function campos(): array
    {
        return $this->campos;
    }

    public function codigoNegocio(): string
    {
        return $this->codigo;
    }
}
