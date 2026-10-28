<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Auth;

use ErpPyme\Core\Database;
use PDO;

final class RepositorioUsuarios
{
    private PDO $bd;

    public function __construct(?PDO $conexion = null)
    {
        $this->bd = $conexion ?? Database::conexion();
    }

    /** @return array<string,mixed>|null */
    public function porEmail(string $email): ?array
    {
        $sentencia = $this->bd->prepare(
            'SELECT id_usuario, email, nombre, password_hash, rol, activo
               FROM usuario
              WHERE email = :email
              LIMIT 1'
        );
        $sentencia->execute(['email' => mb_strtolower(trim($email))]);
        $fila = $sentencia->fetch();

        return $fila === false ? null : $fila;
    }

    /** @return array<string,mixed>|null */
    public function porId(int $id): ?array
    {
        $sentencia = $this->bd->prepare(
            'SELECT id_usuario, email, nombre, rol, activo
               FROM usuario
              WHERE id_usuario = :id
              LIMIT 1'
        );
        $sentencia->execute(['id' => $id]);
        $fila = $sentencia->fetch();

        return $fila === false ? null : $fila;
    }

    public function registrarIngreso(int $id): void
    {
        $this->bd->prepare('UPDATE usuario SET ultimo_ingreso = NOW() WHERE id_usuario = :id')
            ->execute(['id' => $id]);
    }
}
