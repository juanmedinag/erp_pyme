# Perfil de Apache para RNF01

El perfil usa Apache en modo `prefork` con 50 procesos iniciales y un máximo de 50 trabajadores. Se selecciona de forma explícita desde la raíz del repositorio:

```sh
docker compose -f docker-compose.yml -f docker-compose.apache50.yml up -d
```

El perfil desactiva la comprobación de cambios de archivos de OPcache. Reinicie el servicio `api` después de un cambio de código. La configuración de desarrollo sigue en `docker-compose.yml`.

## Repetición del ensayo

Para repetir el ensayo de la tesis, use el entorno dedicado de `estres_cierre/docker/` en `evidencias_erp.zip`. Allí están la imagen de ensayo, los datos, la configuración de Apache y el script de medición. El ensayo fijó el código de `e4d6beb` en la imagen de Linux y usó 5.000 productos, 20.000 movimientos y 50 clientes HTTP sincronizados. El criterio se aplica a la latencia media de cada ráfaga, con un límite de 200 ms y sin errores HTTP.

En ese entorno, las 36 ráfagas con 50 procesos cumplieron el criterio. La mayor media fue de 187,7 ms y las 1.800 solicitudes tuvieron respuesta satisfactoria. El perfil facilita volver a utilizar los parámetros de Apache. El servidor del piloto requiere su propia medición.
