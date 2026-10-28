<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Catalogo;

use ErpPyme\Core\Peticion;
use ErpPyme\Core\Respuesta;
use ErpPyme\Core\Sesion;

final class ControladorCategorias
{
    public function __construct(private readonly ServicioCategorias $servicio = new ServicioCategorias())
    {
    }

    public function listar(): void
    {
        Sesion::exigirAutenticacion();
        $peticion = Peticion::actual();

        Respuesta::json($this->servicio->listar(
            $peticion->booleano('soloActivas', false),
            $peticion->texto('texto')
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
        Sesion::exigirAdministrador();
        Respuesta::json($this->servicio->crear(Peticion::actual()->cuerpo()), 201);
    }

    /** @param array{id:string} $variables */
    public function actualizar(array $variables): void
    {
        Sesion::exigirAdministrador();
        Respuesta::json($this->servicio->actualizar((int) $variables['id'], Peticion::actual()->cuerpo()));
    }

    /** @param array{id:string} $variables */
    public function eliminar(array $variables): void
    {
        Sesion::exigirAdministrador();
        Respuesta::json($this->servicio->eliminar((int) $variables['id']));
    }
}
