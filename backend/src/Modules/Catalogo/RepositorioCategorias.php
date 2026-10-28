<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Catalogo;

use ErpPyme\Core\Database;
use PDO;

final class RepositorioCategorias
{
    private PDO $bd;

    public function __construct(?PDO $conexion = null)
    {
        $this->bd = $conexion ?? Database::conexion();
    }

    /** @return list<array<string,mixed>> */
    public function listar(bool $soloActivas, string $texto): array
    {
        $condiciones = [];
        $parametros = [];

        if ($soloActivas) {
            $condiciones[] = 'c.activo = 1';
        }
        if ($texto !== '') {
            $condiciones[] = '(c.nombre LIKE :texto_nombre OR c.descripcion LIKE :texto_descripcion)';
            $parametros['texto_nombre'] = '%' . $texto . '%';
            $parametros['texto_descripcion'] = '%' . $texto . '%';
        }

        $donde = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);

        $sentencia = $this->bd->prepare(
            'SELECT c.id_categoria, c.nombre, c.descripcion, c.activo, c.creado_en,
                    (SELECT COUNT(*) FROM producto p WHERE p.id_categoria = c.id_categoria) AS total_productos
               FROM categoria c'
            . $donde .
            ' ORDER BY c.nombre'
        );
        $sentencia->execute($parametros);

        return array_map([$this, 'mapear'], $sentencia->fetchAll());
    }

    /** @return array<string,mixed>|null */
    public function porId(int $id): ?array
    {
        $sentencia = $this->bd->prepare(
            'SELECT c.id_categoria, c.nombre, c.descripcion, c.activo, c.creado_en,
                    (SELECT COUNT(*) FROM producto p WHERE p.id_categoria = c.id_categoria) AS total_productos
               FROM categoria c
              WHERE c.id_categoria = :id'
        );
        $sentencia->execute(['id' => $id]);
        $fila = $sentencia->fetch();

        return $fila === false ? null : $this->mapear($fila);
    }

    public function existeNombre(string $nombre, ?int $exceptoId = null): bool
    {
        $sql = 'SELECT 1 FROM categoria WHERE nombre = :nombre';
        $parametros = ['nombre' => $nombre];
        if ($exceptoId !== null) {
            $sql .= ' AND id_categoria <> :id';
            $parametros['id'] = $exceptoId;
        }

        $sentencia = $this->bd->prepare($sql . ' LIMIT 1');
        $sentencia->execute($parametros);

        return $sentencia->fetchColumn() !== false;
    }

    /** @param array<string,mixed> $datos */
    public function crear(array $datos): int
    {
        $sentencia = $this->bd->prepare(
            'INSERT INTO categoria (nombre, descripcion, activo)
             VALUES (:nombre, :descripcion, :activo)'
        );
        $sentencia->execute([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'activo' => $datos['activo'] ? 1 : 0,
        ]);

        return (int) $this->bd->lastInsertId();
    }

    /** @param array<string,mixed> $datos */
    public function actualizar(int $id, array $datos): void
    {
        $sentencia = $this->bd->prepare(
            'UPDATE categoria
                SET nombre = :nombre, descripcion = :descripcion, activo = :activo
              WHERE id_categoria = :id'
        );
        $sentencia->execute([
            'id' => $id,
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'activo' => $datos['activo'] ? 1 : 0,
        ]);
    }

    public function totalProductos(int $id): int
    {
        $sentencia = $this->bd->prepare('SELECT COUNT(*) FROM producto WHERE id_categoria = :id');
        $sentencia->execute(['id' => $id]);

        return (int) $sentencia->fetchColumn();
    }

    public function eliminar(int $id): void
    {
        $this->bd->prepare('DELETE FROM categoria WHERE id_categoria = :id')->execute(['id' => $id]);
    }

    /** @param array<string,mixed> $fila */
    private function mapear(array $fila): array
    {
        return [
            'id' => (int) $fila['id_categoria'],
            'nombre' => (string) $fila['nombre'],
            'descripcion' => $fila['descripcion'] === null ? null : (string) $fila['descripcion'],
            'activo' => (bool) $fila['activo'],
            'totalProductos' => (int) $fila['total_productos'],
            'creadoEn' => (string) $fila['creado_en'],
        ];
    }
}
