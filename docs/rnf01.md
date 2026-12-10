# Perfil de Apache para RNF01

El perfil usa Apache en modo `prefork` con 50 procesos iniciales y un máximo de 50 trabajadores. Se selecciona de forma explícita desde la raíz del repositorio:

```sh
docker compose -f docker-compose.yml -f docker-compose.apache50.yml up -d
```

El perfil desactiva la comprobación de cambios de archivos de OPcache. Reinicie el servicio `api` después de un cambio de código. La configuración de desarrollo sigue en `docker-compose.yml`.

El instalador prepara los índices de nombre y del tablero y agrega los contadores del historial. Los disparadores los modifican dentro de la transacción de cada movimiento. Durante el arranque se recalculan bajo bloqueo para incorporar el historial que ya existe. El servicio `db` de Compose habilita la creación de disparadores en la base dedicada. En otro entorno MySQL, la cuenta de instalación requiere permisos de índices, tablas, disparadores y bloqueos, además de autorización para crear disparadores si se usa el registro binario.

## Repetición del ensayo

Para repetir el ensayo de la tesis, use el entorno dedicado de `estres_cierre/docker/` en `evidencias_erp.zip`. Allí están la imagen de ensayo, los datos, la configuración de Apache y el script de medición. El ensayo fijó el código de `e4d6beb` en la imagen de Linux y usó 5.000 productos, 20.000 movimientos y 50 clientes HTTP sincronizados. El criterio se aplica a la latencia media de cada ráfaga, con un límite de 200 ms y sin errores HTTP.

## Resultados con 50 procesos

| Ensayo en Docker local | Ráfagas bajo 200 ms | Mayor media por ráfaga | Respuestas HTTP exitosas |
| --- | ---: | ---: | ---: |
| Ensayo inicial | 36 de 36 | 187,7 ms | 1.800 de 1.800 |
| Repetición del 7 de diciembre de 2026 | 30 de 36 | 250,7 ms | 1.800 de 1.800 |

En la repetición de la configuración base, cinco ráfagas de catálogo y una del tablero superaron los 200 ms. El respaldo conserva los resultados históricos en `estres_cierre/` y `pruebas_piloto/rnf01_local/`.

La variante con índices y conteo transaccional, identificada en el commit `08a96c4`, cumplió 30 de 36 ráfagas el 8 de diciembre. Dos corridas del 10 cumplieron 72 de 72, con una media máxima por ráfaga de 113,53 ms. La réplica desde ese commit cumplió 36 de 36, con una media máxima de 173,21 ms. La causa de las diferencias entre corridas no se aisló. Consulte `verificacion_10dic/` y `replica_commit/` en el respaldo.

La instancia de demostración se expuso por un túnel temporal de Cloudflare. Allí se comprobó que la ruta de salud responde y que el catálogo requiere autenticación. La instalación piloto prevista para La Calera requiere su propia medición.
