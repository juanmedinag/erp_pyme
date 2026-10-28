<?php

declare(strict_types=1);

namespace ErpPyme\Core;

use FastRoute;
use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use Throwable;

/**
 * Enrutador de la API sobre FastRoute. Convierte ErrorValidacion en 422 y
 * cualquier otra excepción en 500 (el detalle queda en el log).
 */
final class Router
{
    public function __construct(private readonly string $prefijo = '/api')
    {
    }

    public function despachar(callable $definicionRutas): void
    {
        $despachador = FastRoute\simpleDispatcher(
            static fn (RouteCollector $r) => $definicionRutas($r)
        );

        $metodo = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        if (false !== $posicion = strpos($uri, '?')) {
            $uri = substr($uri, 0, $posicion);
        }
        $uri = rawurldecode(rtrim($uri, '/'));
        if ($uri === '') {
            $uri = '/';
        }

        // Preflight de CORS
        if ($metodo === 'OPTIONS') {
            http_response_code(204);

            return;
        }

        $resultado = $despachador->dispatch($metodo, $uri);

        try {
            switch ($resultado[0]) {
                case Dispatcher::NOT_FOUND:
                    Respuesta::noEncontrado('La ruta ' . $uri . ' no existe en esta API.');
                    break;

                case Dispatcher::METHOD_NOT_ALLOWED:
                    Respuesta::error(405, 'METODO_NO_PERMITIDO', 'El método ' . $metodo . ' no aplica a esta ruta.');
                    break;

                case Dispatcher::FOUND:
                    $this->ejecutar($resultado[1], $resultado[2]);
                    break;
            }
        } catch (ErrorValidacion $e) {
            Respuesta::error(422, $e->codigoNegocio(), $e->getMessage(), $e->campos());
        } catch (Throwable $e) {
            error_log(sprintf(
                'ERP Pyme: error en %s %s: %s (%s:%d)',
                $metodo,
                $uri,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));
            Respuesta::error(500, 'ERROR_INTERNO', 'No pudimos completar la operación.');
        }
    }

    /** @param array{0:class-string,1:string}|callable $manejador */
    private function ejecutar(mixed $manejador, array $variables): void
    {
        if (is_array($manejador) && count($manejador) === 2) {
            [$clase, $metodo] = $manejador;
            (new $clase())->{$metodo}($variables);

            return;
        }

        if (is_callable($manejador)) {
            $manejador($variables);

            return;
        }

        throw new \RuntimeException('Manejador de ruta no ejecutable.');
    }

    /**
     * Cabeceras CORS solo para los orígenes configurados. No se usa "*" porque
     * las peticiones llevan credenciales (cookie de renovación).
     */
    public static function aplicarCors(): void
    {
        $origen = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origen === '' || !in_array($origen, Config::origenesPermitidos(), true)) {
            return;
        }

        header('Access-Control-Allow-Origin: ' . $origen);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Vary: Origin');
    }
}
