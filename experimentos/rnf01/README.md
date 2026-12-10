# Variante de laboratorio de RNF01

Los archivos de este directorio identifican la variante aplicada sobre `e4d6beb` el 8 y el 10 de diciembre de 2026. Incluyen el repositorio PHP montado, el conteo transaccional de movimientos, los dos índices de producto y el control de integridad del conteo. El perfil de 50 procesos Apache está en `backend/docker/apache/mpm_prefork_50.conf`.

La imagen de laboratorio `erp-tesis-pt01-api:latest` debe estar disponible en Docker con el identificador `sha256:3190ad7533fedab618d4102b685a245c8d179fb6652c6ead600c1caf4640c06a`. El respaldo técnico incluye el contexto del laboratorio. Con la imagen disponible, desde la raíz de este repositorio ejecute:

```powershell
pwsh -NoProfile -File experimentos/rnf01/repetir.ps1 -Python python -Salida ./resultado-pt01 -Puerto 18820
```

El guion crea una base sintética en un proyecto Docker independiente, verifica la concordancia entre conteo e historial y conserva las muestras de 36 ráfagas medidas. Las consultas de calentamiento se realizan antes de las ráfagas medidas. El criterio exige una media inferior a 200 ms en cada ráfaga de 50 solicitudes y cero errores HTTP. La configuración sigue destinada al laboratorio. La integración y la comprobación en el piloto son actividades posteriores.
