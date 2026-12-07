# Perfil de Apache para RNF01

El perfil usa Apache en modo `prefork` con 50 procesos iniciales y un máximo de 50 trabajadores. Se selecciona de forma explícita desde la raíz del repositorio:

```sh
docker compose -f docker-compose.yml -f docker-compose.apache50.yml up -d
```

El perfil desactiva la comprobación de cambios de archivos de OPcache. Reinicie el servicio `api` después de un cambio de código. La configuración de desarrollo sigue en `docker-compose.yml`.

## Repetición del ensayo

Para repetir el ensayo de la tesis, use el entorno dedicado de `estres_cierre/docker/` en `evidencias_erp.zip`. Allí están la imagen de ensayo, los datos, la configuración de Apache y el script de medición. El ensayo fijó el código de `e4d6beb` en la imagen de Linux y usó 5.000 productos, 20.000 movimientos y 50 clientes HTTP sincronizados. El criterio se aplica a la latencia media de cada ráfaga, con un límite de 200 ms y sin errores HTTP.

## Resultados con 50 procesos

| Ensayo en Docker local | Ráfagas bajo 200 ms | Mayor media por ráfaga | Respuestas HTTP exitosas |
| --- | ---: | ---: | ---: |
| Ensayo inicial | 36 de 36 | 187,7 ms | 1.800 de 1.800 |
| Repetición del 7 de diciembre de 2026 | 30 de 36 | 250,7 ms | 1.800 de 1.800 |

En la repetición, cinco ráfagas de catálogo y una del tablero superaron los 200 ms. El criterio se aplica a cada ráfaga. Por ello, RNF01 sigue abierto. El respaldo conserva los datos de ambos ensayos en `estres_cierre/` y `pruebas_piloto/rnf01_local/`.

La instancia de demostración se expuso por un túnel temporal de Cloudflare. Allí se comprobó que la ruta de salud responde y que el catálogo requiere autenticación. La instalación piloto prevista para La Calera requiere su propia medición.
