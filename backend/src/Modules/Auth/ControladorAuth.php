<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Auth;

use ErpPyme\Core\Peticion;
use ErpPyme\Core\Respuesta;
use ErpPyme\Core\Sesion;
use ErpPyme\Core\Validador;

final class ControladorAuth
{
    public function __construct(private readonly ServicioAuth $servicio = new ServicioAuth())
    {
    }

    public function ingresar(): void
    {
        $cuerpo = Peticion::actual()->cuerpo();
        $datos = (new Validador($cuerpo))
            ->correo('email', 'El correo')
            ->validar();

        $password = (string) ($cuerpo['password'] ?? '');
        if ($password === '') {
            Respuesta::error(422, 'VALIDACION', 'Revisa los datos del formulario.', [
                'password' => 'La contraseña es obligatoria.',
            ]);

            return;
        }

        Respuesta::json($this->servicio->ingresar($datos['email'], $password));
    }

    public function renovar(): void
    {
        $token = $_COOKIE[Sesion::COOKIE_RENOVACION] ?? null;
        Respuesta::json($this->servicio->renovar(is_string($token) ? $token : null));
    }

    public function salir(): void
    {
        $this->servicio->cerrar();
        Respuesta::sinContenido();
    }

    public function yo(): void
    {
        $usuario = Sesion::exigirAutenticacion();
        Respuesta::json([
            'usuarioId' => $usuario['id'],
            'email' => $usuario['email'],
            'nombre' => $usuario['nombre'],
            'rol' => $usuario['rol'],
        ]);
    }
}
