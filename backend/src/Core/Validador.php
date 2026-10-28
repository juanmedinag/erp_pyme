<?php

declare(strict_types=1);

namespace ErpPyme\Core;

/**
 * Validación de datos de entrada. Acumula los errores por campo y los lanza
 * juntos en validar().
 */
final class Validador
{
    /** @var array<string,string> */
    private array $errores = [];

    /** @var array<string,mixed> */
    private array $limpios = [];

    /** @param array<string,mixed> $datos */
    public function __construct(private readonly array $datos)
    {
    }

    public function textoObligatorio(string $campo, int $maximo, string $etiqueta): self
    {
        $valor = trim((string) ($this->datos[$campo] ?? ''));
        if ($valor === '') {
            return $this->fallar($campo, self::falta($etiqueta));
        }
        if (mb_strlen($valor) > $maximo) {
            return $this->fallar($campo, "{$etiqueta} no puede superar {$maximo} caracteres.");
        }

        $this->limpios[$campo] = $valor;

        return $this;
    }

    public function textoOpcional(string $campo, int $maximo, string $etiqueta): self
    {
        $bruto = $this->datos[$campo] ?? null;
        if ($bruto === null || trim((string) $bruto) === '') {
            $this->limpios[$campo] = null;

            return $this;
        }

        $valor = trim((string) $bruto);
        if (mb_strlen($valor) > $maximo) {
            return $this->fallar($campo, "{$etiqueta} no puede superar {$maximo} caracteres.");
        }

        $this->limpios[$campo] = $valor;

        return $this;
    }

    public function correo(string $campo, string $etiqueta): self
    {
        $valor = trim((string) ($this->datos[$campo] ?? ''));
        if ($valor === '') {
            return $this->fallar($campo, self::falta($etiqueta));
        }
        if (filter_var($valor, FILTER_VALIDATE_EMAIL) === false) {
            return $this->fallar($campo, "{$etiqueta} no tiene un formato válido.");
        }

        $this->limpios[$campo] = mb_strtolower($valor);

        return $this;
    }

    public function enteroPositivo(string $campo, string $etiqueta): self
    {
        $valor = $this->datos[$campo] ?? null;
        if (!is_numeric($valor) || (int) $valor <= 0) {
            return $this->fallar($campo, "{$etiqueta} debe ser un identificador válido.");
        }

        $this->limpios[$campo] = (int) $valor;

        return $this;
    }

    /** Redondea a la escala de la columna (3 decimales por defecto). */
    public function decimalNoNegativo(string $campo, string $etiqueta, int $escala = 3): self
    {
        $valor = $this->datos[$campo] ?? null;
        if (!is_numeric($valor)) {
            return $this->fallar($campo, "{$etiqueta} debe ser un número.");
        }
        $numero = round((float) $valor, $escala);
        if ($numero < 0) {
            return $this->fallar($campo, "{$etiqueta} no puede ser un valor negativo.");
        }
        if ($numero > 99999999999.0) {
            return $this->fallar($campo, "{$etiqueta} excede el valor máximo admitido.");
        }

        $this->limpios[$campo] = $numero;

        return $this;
    }

    public function decimalMayorQueCero(string $campo, string $etiqueta, int $escala = 3): self
    {
        $this->decimalNoNegativo($campo, $etiqueta, $escala);
        if (isset($this->errores[$campo])) {
            return $this;
        }
        if ((float) $this->limpios[$campo] <= 0) {
            return $this->fallar($campo, "{$etiqueta} debe ser mayor que cero.");
        }

        return $this;
    }

    /** @param list<string> $permitidos */
    public function opcion(string $campo, array $permitidos, string $etiqueta): self
    {
        $valor = strtoupper(trim((string) ($this->datos[$campo] ?? '')));
        if (!in_array($valor, $permitidos, true)) {
            return $this->fallar($campo, "{$etiqueta} debe ser uno de: " . implode(', ', $permitidos) . '.');
        }

        $this->limpios[$campo] = $valor;

        return $this;
    }

    public function booleano(string $campo, bool $porDefecto = true): self
    {
        $valor = $this->datos[$campo] ?? $porDefecto;
        $this->limpios[$campo] = filter_var($valor, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $porDefecto;

        return $this;
    }

    /** "La cantidad" -> "Completa la cantidad." */
    private static function falta(string $etiqueta): string
    {
        return 'Completa ' . mb_strtolower(mb_substr($etiqueta, 0, 1)) . mb_substr($etiqueta, 1) . '.';
    }

    private function fallar(string $campo, string $mensaje): self
    {
        $this->errores[$campo] ??= $mensaje;

        return $this;
    }

    /**
     * @return array<string,mixed>
     * @throws ErrorValidacion
     */
    public function validar(): array
    {
        if ($this->errores !== []) {
            throw new ErrorValidacion(
                'Revisa los datos del formulario.',
                $this->errores
            );
        }

        return $this->limpios;
    }
}
