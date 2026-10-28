<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Movimientos;

use ErpPyme\Core\Peticion;
use ErpPyme\Core\Respuesta;
use ErpPyme\Core\Sesion;

final class ControladorMovimientos
{
    public function __construct(private readonly ServicioMovimientos $servicio = new ServicioMovimientos())
    {
    }

    public function listar(): void
    {
        Sesion::exigirAutenticacion();
        $peticion = Peticion::actual();
        $producto = $peticion->entero('producto', 0);

        Respuesta::json($this->servicio->listar(
            $producto > 0 ? $producto : null,
            $peticion->texto('tipo'),
            $peticion->texto('desde'),
            $peticion->texto('hasta'),
            $peticion->texto('texto'),
            $peticion->pagina(),
            $peticion->porPagina()
        ));
    }

    /** @param array{id:string} $variables */
    public function obtener(array $variables): void
    {
        Sesion::exigirAutenticacion();
        Respuesta::json($this->servicio->obtener((int) $variables['id']));
    }

    public function crear(): void
    {
        $usuario = Sesion::exigirAutenticacion();
        Respuesta::json($this->servicio->registrar(Peticion::actual()->cuerpo(), $usuario['id']), 201);
    }
}
