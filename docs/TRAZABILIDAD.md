# Trazabilidad de requerimientos

Relación entre los requerimientos del informe (Tabla VIII.1), el código y las
pruebas.

## RF01 - Catálogo de productos

| | |
|---|---|
| Lógica | `backend/src/Modules/Catalogo/ServicioCategorias.php`, `ServicioProductos.php` |
| Datos | `RepositorioCategorias.php`, `RepositorioProductos.php` |
| API | `/api/categorias`, `/api/productos` (GET, POST, PUT, DELETE) |
| Pantallas | `frontend/src/app/(panel)/categorias`, `productos` |

Filtros disponibles: texto (nombre o SKU), categoría, solo activos y bajo
punto de reorden.

Notas:

- El stock no se puede editar desde el formulario del producto. Solo cambia al
  registrar un movimiento, así cada cambio queda en el historial.
- Al crear un producto con stock inicial se registra una ENTRADA por esa
  cantidad.
- Si se elimina un producto con movimientos o una categoría con productos, en
  vez de borrarse se desactivan.

## RF02 - Movimientos de stock

| | |
|---|---|
| Lógica | `backend/src/Modules/Movimientos/ServicioMovimientos.php` |
| Cálculo del stock | `ReglaPuntoReorden::stockPosterior()` |
| Datos | `RepositorioMovimientos.php` |
| API | `/api/movimientos` (GET, POST), `/api/movimientos/{id}` |
| Pantalla | `frontend/src/app/(panel)/movimientos`, `components/FormularioMovimiento.tsx` |

| Tipo | Efecto | Ejemplo |
|---|---|---|
| ENTRADA | suma | compra de disfraces |
| SALIDA | resta | arriendo a un cliente |
| DEVOLUCION | suma | el cliente devuelve el disfraz |

La cantidad siempre se guarda positiva y el tipo define si suma o resta. Cada
movimiento guarda el stock anterior y el posterior. Las salidas requieren
motivo y no pueden dejar el stock en negativo.

## RF03 - Alerta por punto de reorden

| | |
|---|---|
| Regla | `ReglaPuntoReorden::evaluar()` |
| Consulta | vista `v_reposicion` |
| API | respuesta de `POST /api/movimientos`, `/api/inventario/tablero`, `/api/inventario/reposicion` |
| Pantallas | aviso después de registrar el movimiento, lista "Por reponer" en Inicio, filtro en Productos |

La alerta se genera cuando `stock_actual <= punto_reorden`. Un punto de reorden
en 0 significa que el producto no tiene alerta. Las alertas no se guardan en
una tabla, se calculan a partir del stock actual.

## RNF01 - Rendimiento

Criterio: promedio menor a 200 ms con 50 consultas concurrentes.

Se agregaron índices en `producto (activo, nombre)`, `producto (id_categoria)` y
en `movimiento_stock` por producto, fecha y tipo. Los listados están paginados
con un máximo de 200 filas.

La prueba se hace con `backend/scripts/pt01_rendimiento.php`, que lanza 50
procesos al mismo tiempo contra `/api/productos` y hace una ronda previa de
calentamiento que no se cuenta.

Resultados del 22-09-2026, con 5.001 productos y 20.004 movimientos:

| Ejecución | Promedio | Percentil 95 | Máximo | Resultado |
|---|---:|---:|---:|---|
| 1 | 82,9 ms | 119,4 ms | 134,5 ms | Cumple |
| 2 | 108,2 ms | 161,8 ms | 167,3 ms | Cumple |
| 3 | 102,4 ms | 150,2 ms | 186,7 ms | Cumple |

Durante las pruebas hubo que ajustar dos cosas:

- La configuración por defecto de Apache parte con 5 procesos y no alcanzaba a
  atender 50 peticiones a la vez. Se aumentó en
  `backend/docker/apache/mpm_prefork.conf`.
- La primera versión del script usaba `curl_multi` en un solo proceso y
  entregaba tiempos de más de un segundo que no correspondían al servidor
  (medido con 50 `curl` independientes daba unos 20 ms). Se cambió a procesos
  separados.

Las mediciones se hicieron en Docker sobre Windows, por lo que los tiempos
pueden variar en otro equipo.

## RNF02 - Consistencia de datos

- Claves foráneas: `fk_producto_categoria`, `fk_movimiento_producto`,
  `fk_movimiento_usuario`.
- Restricciones CHECK: stock no negativo, cantidad mayor a 0, precios no
  negativos.
- El registro de un movimiento y la actualización del stock se hacen en una
  transacción (`ServicioMovimientos::registrar()`). Si algo falla se hace
  rollback de ambos.
- Antes de modificar el stock se lee el producto con `SELECT ... FOR UPDATE`,
  para que dos movimientos simultáneos sobre el mismo producto no usen el mismo
  valor de stock (escenario S5).

## RNF03 - Seguridad

- Contraseñas guardadas con bcrypt (`password_hash`, costo 12).
- Login con JWT firmado con HS256. El token de acceso dura 30 minutos y se
  guarda en memoria; el de renovación dura 8 horas y va en una cookie HttpOnly.
- Las rutas exigen sesión (`Sesion::exigirAutenticacion()`) y las de creación
  y edición del catálogo exigen rol administrador.
- Los intentos de acceso fallidos se registran en el log con el prefijo
  `[seguridad]`.
- Todas las consultas usan sentencias preparadas.
- CORS limitado al origen del frontend.

## RNF04 - Mantenibilidad

El backend está separado en controladores, servicios y repositorios por
módulo. El frontend usa TypeScript en modo estricto y los tipos de la API
están en `frontend/src/lib/api.ts`.

## Pruebas automatizadas

| Archivo | Qué prueba |
|---|---|
| `tests/ReglaPuntoReordenTest.php` | alerta bajo, igual y sobre el punto de reorden; punto de reorden en 0; efecto de cada tipo de movimiento; redondeo |
| `tests/ValidadorTest.php` | cantidades negativas o en 0, tipos no válidos, largo de textos, correos, varios errores a la vez |
| `tests/JwtTest.php` | token vencido, modificado, firmado con otra clave y con `alg: none` |

Total: 27 pruebas.

No hay una prueba automatizada para dos movimientos simultáneos sobre el mismo
producto (S5), porque requiere dos conexiones a MySQL en paralelo.
