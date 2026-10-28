<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Catalogo;

use ErpPyme\Core\Peticion;
use ErpPyme\Core\Respuesta;
use ErpPyme\Core\Sesion;

final class ControladorProductos
{
    public function __construct(private readonly ServicioProductos $servicio = new ServicioProductos())
    {
    }

    public function listar(): void
    {
        Sesion::exigirAutenticacion();
        $peticion = Peticion::actual();
        $categoria = $peticion->entero('categoria', 0);

        Respuesta::json($this->servicio->listar(
            $peticion->texto('texto'),
            $categoria > 0 ? $categoria : null,
            $peticion->booleano('soloActivos', false),
            $peticion->booleano('bajoReorden', false),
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
        $usuario = Sesion::exigirAdministrador();
        Respuesta::json($this->servicio->crear(Peticion::actual()->cuerpo(), $usuario['id']), 201);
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
