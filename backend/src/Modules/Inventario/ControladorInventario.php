<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Inventario;

use ErpPyme\Core\Peticion;
use ErpPyme\Core\Respuesta;
use ErpPyme\Core\Sesion;

final class ControladorInventario
{
    public function __construct(private readonly ServicioInventario $servicio = new ServicioInventario())
    {
    }

    public function tablero(): void
    {
        Sesion::exigirAutenticacion();
        Respuesta::json($this->servicio->tablero());
    }

    public function reposicion(): void
    {
        Sesion::exigirAutenticacion();
        Respuesta::json($this->servicio->reposicion(Peticion::actual()->entero('limite', 100)));
    }
}
