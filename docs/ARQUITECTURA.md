# Arquitectura

Corresponde a los Anexos A, B y E del informe.

## Capas (Anexo A)

```
Navegador (Next.js)  --HTTP/JSON-->  API PHP (Apache)  --PDO-->  MySQL
   puerto 3100                         puerto 8100                puerto 3320
```

- **Presentación** (`frontend/`): Next.js, React y TypeScript. Pantallas de
  inicio, productos, categorías y movimientos.
- **Lógica de negocio** (`backend/`): API REST en PHP. `public/index.php`
  define las rutas, `src/Core` tiene las clases comunes (router, base de datos,
  validación, JWT, sesión) y `src/Modules` tiene un módulo por funcionalidad
  (Auth, Catalogo, Movimientos, Inventario), cada uno con controlador, servicio
  y repositorio.
- **Persistencia**: MySQL con motor InnoDB.

El frontend no se conecta a la base de datos; todo pasa por la API.

### Registro de un movimiento

1. El usuario completa el formulario y el frontend hace `POST /api/movimientos`.
2. La API valida el token y los datos.
3. Se abre una transacción y se lee el producto con `SELECT ... FOR UPDATE`.
4. Se calcula el nuevo stock. Si queda negativo se responde con error 422.
5. Se inserta el movimiento y se actualiza el stock del producto.
6. Commit.
7. Se compara el stock con el punto de reorden y la respuesta incluye la
   alerta si corresponde.
8. El frontend muestra la alerta antes de cerrar el formulario.

## Modelo de datos (Anexo B)

Tablas:

- `categoria` (id_categoria, nombre, descripcion, activo)
- `producto` (id_producto, id_categoria, sku, nombre, descripcion,
  unidad_medida, stock_actual, punto_reorden, precio_compra, precio_venta,
  activo)
- `movimiento_stock` (id_movimiento, id_producto, id_usuario, tipo, cantidad,
  stock_anterior, stock_posterior, precio_unitario, motivo, referencia,
  creado_en)
- `usuario` (id_usuario, email, nombre, password_hash, rol, activo)

Relaciones:

- categoria 1 - N producto
- producto 1 - N movimiento_stock
- usuario 1 - N movimiento_stock

Además existe la vista `v_reposicion` con los productos activos cuyo stock es
menor o igual al punto de reorden.

`producto.stock_actual` guarda el stock vigente y `movimiento_stock` guarda el
historial que lo explica, como se plantea en el informe. Para que ambos no se
desalineen, el stock solo se modifica dentro de la transacción que registra el
movimiento.

`stock_anterior` y `stock_posterior` se guardan en cada movimiento para poder
revisar el historial sin recalcularlo.

El esquema está en `backend/database/migrations/001_esquema_inventario.sql`.

## Decisiones

**MySQL relacional.** El inventario tiene una estructura fija y necesita
transacciones y claves foráneas, por eso se eligió un modelo relacional en vez
de NoSQL.

**PHP para la API.** Se eligió por costo y facilidad de despliegue. No se usa
un framework completo, solo FastRoute para las rutas.

**Next.js con TypeScript.** Permite separar la interfaz en componentes y
detectar errores de tipos entre el frontend y la API.

**Tokens de renovación sin tabla.** Los tokens de renovación no se guardan en
la base de datos. Es más simple, pero no se pueden revocar antes de que
expiren (8 horas). Si un usuario se desactiva, deja de poder renovar porque en
cada renovación se vuelve a leer el usuario.

## Escenarios de calidad (Anexo E)

| ID | Atributo | Escenario | Respuesta esperada | Implementación | Riesgo |
|---|---|---|---|---|---|
| S1 | Rendimiento | 50 consultas concurrentes | promedio < 200 ms | índices, paginación, procesos de Apache ajustados. Medido: 82,9 / 108,2 / 102,4 ms | el filtro de reposición compara dos columnas y no usa índice |
| S2 | Seguridad | acceso sin autenticación | rechazo y registro | 401/403 y registro en el log | más controles agregan complejidad |
| S3 | Mantenibilidad | cambiar una pantalla sin tocar la base | cambio solo en el frontend | API como intermediaria, tipos en `lib/api.ts` | hay que mantener los tipos al día |
| S4 | Disponibilidad | caída de la base o la API | recuperar desde respaldo | healthcheck en Docker, `/api/salud`, volumen persistente | no se midieron tiempos de recuperación |
| S5 | Consistencia | dos movimientos sobre el mismo producto | stock correcto | transacción con `SELECT ... FOR UPDATE` | el bloqueo hace esperar a la segunda operación |

## Operación

| Tarea | Cómo |
|---|---|
| Levantar | `docker compose up -d --build` (crea el esquema si no existe) |
| Logs | `docker compose logs -f api` |
| Respaldo | `docker compose exec db mysqldump -u root -p<clave> erp_pyme > respaldo.sql` |
| Restaurar | `docker compose exec -T db mysql -u root -p<clave> erp_pyme < respaldo.sql` |
| Estado | `GET /api/salud` |

Fuera del entorno local hay que definir `ERP_JWT_SECRET`.

## Limitaciones

Las pruebas se hicieron en un entorno local, así que los resultados no
representan un despliegue en producción con muchos usuarios. ISO/IEC 27002 se
usó como referencia para los controles de seguridad, no como certificación.

No se incluye cálculo de EOQ, lectores de código de barras ni facturación
electrónica.
