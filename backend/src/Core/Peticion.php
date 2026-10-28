<?php

declare(strict_types=1);

namespace ErpPyme\Core;

/**
 * Acceso a los parámetros de la query y al cuerpo JSON.
 */
final class Peticion
{
    private ?array $cuerpo = null;

    public function __construct(private readonly array $consulta = [])
    {
    }

    public static function actual(): self
    {
        return new self($_GET);
    }

    /** @return array<string,mixed> */
    public function cuerpo(): array
    {
        if ($this->cuerpo !== null) {
            return $this->cuerpo;
        }

        $crudo = file_get_contents('php://input');
        if ($crudo === false || trim($crudo) === '') {
            return $this->cuerpo = [];
        }

        $decodificado = json_decode($crudo, true);

        return $this->cuerpo = is_array($decodificado) ? $decodificado : [];
    }

    public function texto(string $clave, string $porDefecto = ''): string
    {
        $valor = $this->consulta[$clave] ?? null;

        return is_scalar($valor) ? trim((string) $valor) : $porDefecto;
    }

    public function entero(string $clave, int $porDefecto): int
    {
        $valor = $this->consulta[$clave] ?? null;

        return is_numeric($valor) ? (int) $valor : $porDefecto;
    }

    public function booleano(string $clave, bool $porDefecto): bool
    {
        $valor = $this->consulta[$clave] ?? null;
        if ($valor === null || $valor === '') {
            return $porDefecto;
        }

        return in_array(strtolower((string) $valor), ['1', 'true', 'si', 'sí', 'on'], true);
    }

    public function pagina(): int
    {
        return max(0, $this->entero('pagina', 0));
    }

    public function porPagina(int $porDefecto = 25, int $maximo = 200): int
    {
        return max(1, min($this->entero('porPagina', $porDefecto), $maximo));
    }
}
