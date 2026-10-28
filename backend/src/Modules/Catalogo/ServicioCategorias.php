<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Catalogo;

use ErpPyme\Core\ErrorValidacion;
use ErpPyme\Core\Validador;

/**
 * Categorías (RF01).
 */
final class ServicioCategorias
{
    public function __construct(
        private readonly RepositorioCategorias $repositorio = new RepositorioCategorias()
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function listar(bool $soloActivas, string $texto): array
    {
        return $this->repositorio->listar($soloActivas, $texto);
    }

    /** @return array<string,mixed> */
    public function obtener(int $id): array
    {
        $categoria = $this->repositorio->porId($id);
        if ($categoria === null) {
            throw new ErrorValidacion('La categoría no existe.', [], 'NO_ENCONTRADO');
        }

        return $categoria;
    }

    /** @param array<string,mixed> $cuerpo */
    public function crear(array $cuerpo): array
    {
        $datos = $this->validar($cuerpo);
        if ($this->repositorio->existeNombre($datos['nombre'])) {
            throw ErrorValidacion::campo('nombre', 'Ya existe una categoría con ese nombre.');
        }

        return $this->repositorio->porId($this->repositorio->crear($datos));
    }

    /** @param array<string,mixed> $cuerpo */
    public function actualizar(int $id, array $cuerpo): array
    {
        $this->obtener($id);
        $datos = $this->validar($cuerpo);
        if ($this->repositorio->existeNombre($datos['nombre'], $id)) {
            throw ErrorValidacion::campo('nombre', 'Ya existe otra categoría con ese nombre.');
        }

        $this->repositorio->actualizar($id, $datos);

        return $this->repositorio->porId($id);
    }

    /**
     * Si la categoría tiene productos solo se desactiva.
     */
    public function eliminar(int $id): array
    {
        $categoria = $this->obtener($id);

        if ($this->repositorio->totalProductos($id) > 0) {
            $this->repositorio->actualizar($id, [
                'nombre' => $categoria['nombre'],
                'descripcion' => $categoria['descripcion'],
                'activo' => false,
            ]);

            return [
                'accion' => 'DESACTIVADA',
                'mensaje' => 'Categoría desactivada: tiene productos asociados.',
                'categoria' => $this->repositorio->porId($id),
            ];
        }

        $this->repositorio->eliminar($id);

        return ['accion' => 'ELIMINADA', 'mensaje' => 'Categoría eliminada.', 'categoria' => null];
    }

    /** @param array<string,mixed> $cuerpo */
    private function validar(array $cuerpo): array
    {
        return (new Validador($cuerpo))
            ->textoObligatorio('nombre', 120, 'El nombre')
            ->textoOpcional('descripcion', 400, 'La descripción')
            ->booleano('activo', true)
            ->validar();
    }
}
