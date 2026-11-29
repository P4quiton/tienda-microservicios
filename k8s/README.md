# Kubernetes local (Docker Desktop)

## Requisitos y preparación

Docker Desktop con Kubernetes habilitado (contexto `docker-desktop`), kubectl, PowerShell, `.env` y claves RSA generadas según el README principal. Las imágenes de los nueve componentes deben existir localmente con las etiquetas del Compose; también `postgres:17-alpine` y `mongo:8.0`. Construir únicamente las imágenes ausentes o desactualizadas. No usar prune indiscriminado ni borrar volúmenes.

```powershell
kubectl config current-context
kubectl get nodes
docker compose config --quiet
docker compose images
powershell -NoProfile -ExecutionPolicy Bypass -File .\k8s\scripts\preparar.ps1
```

El script crea el namespace y 12 Secrets, prepara ConfigMaps de inicialización de BD y adapta el resolver y destinos Nginx al DNS del clúster. Lee Compose resuelto en memoria y no imprime credenciales ni sobrescribe Secrets diferentes. Reutiliza las claves y credenciales de Compose exclusivamente para la práctica local. No es una migración de datos: los PVC son independientes.

## Despliegue

```powershell
kubectl apply --dry-run=server -f k8s/configmaps -f k8s/services -f k8s/storage -f k8s/databases -f k8s/deployments -f k8s/cronjobs
docker compose stop
kubectl apply -f k8s/configmaps -f k8s/services -f k8s/storage
kubectl apply -f k8s/databases
kubectl -n tienda rollout status statefulset/postgres --timeout=300s
kubectl -n tienda rollout status statefulset/mongodb --timeout=300s
kubectl apply -f k8s/deployments
kubectl -n tienda wait --for=condition=Ready pod --all --timeout=300s
kubectl -n tienda get deployments,statefulsets,svc,pvc
kubectl -n tienda get pods -o wide
```

Los entrypoints aplican migraciones; no hay Jobs independientes de migración. El comando de espera debe ejecutarse antes de crear el CronJob (los Pods completados de Jobs no son Ready). Si falla, revisar el Pod específico, sus eventos y logs, sin imprimir secretos.

## Inicialización de catálogo e inventario

```powershell
kubectl -n tienda exec deployment/api-productos -- php artisan db:seed --force
kubectl -n tienda exec -it deployment/api-usuarios -- php artisan usuarios:crear-admin
kubectl -n tienda exec deployment/frontend-tienda -- nginx -t
```

Crear administrador solo si no existe. En otra terminal mantener:

```powershell
kubectl -n tienda port-forward --address 127.0.0.1 svc/frontend-tienda 4201:4200
```

Abrir http://localhost:4201. ConfigMap de Usuarios autoriza `http://localhost:4201` y `http://127.0.0.1:4201`; cookie Secure desactivada para HTTP local. Si se modifica el origen, ajustar APP_URL y REFRESH_ALLOWED_ORIGINS y reiniciar Usuarios. Usar ventana privada independiente de Compose (cookies no aisladas por puerto).

En otra terminal abrir temporalmente el acceso administrativo a Inventario:

```powershell
kubectl -n tienda port-forward --address 127.0.0.1 svc/api-inventario 8004:8004
```

Desde la terminal principal (sin compras simultáneas):

```powershell
$base = 'http://localhost:4201'
$cred = Get-Credential -Message 'Administrador del entorno Kubernetes'
$login = Invoke-RestMethod "$base/api/usuarios/login" -Method Post -ContentType application/json -Body (@{correo=$cred.UserName;contrasena=$cred.GetNetworkCredential().Password} | ConvertTo-Json)
if ($login.data.usuario.role -ne 'admin') { throw 'Se requiere administrador' }
$productos = (Invoke-RestMethod "$base/api/productos").data.items
foreach ($p in $productos) {
    $stock = Invoke-RestMethod "$base/api/inventario/$($p.id)"
    $cantidad = 50 - [int]$stock.data.disponibles
    if ($cantidad -gt 0) {
        Invoke-RestMethod 'http://127.0.0.1:8004/api/inventario/reabastecer' -Method Post -ContentType application/json -Headers @{Authorization="Bearer $($login.data.access_token)";'Idempotency-Key'=[guid]::NewGuid().ToString()} -Body (@{producto_id=$p.id;cantidad=$cantidad}|ConvertTo-Json) -ErrorAction Stop | Out-Null
    }
}
Remove-Variable cred,login
```

El catálogo se inicializa con cuatro productos. Los UUID varían por instalación. Cerrar el port-forward administrativo con Ctrl+C al terminar o conservarlo solo durante las pruebas E2E.

## Pruebas E2E

Con Compose detenido y sin otros procesos ocupando 8001–8008, abrir un port-forward por API (omitir Inventario si ya está abierto). Ejemplo: `kubectl -n tienda port-forward --address 127.0.0.1 svc/api-usuarios 8001:8001`. Repetir para Productos 8002, Envíos 8003, Inventario 8004, Carrito 8005, Pedidos 8006, Pagos 8007 y Reseñas 8008. Comprobar `/ready` en todos los puertos antes de ejecutar.

```powershell
$env:E2E_ENTORNO = 'Kubernetes'
$env:E2E_EMAIL = "e2e-k8s-$([guid]::NewGuid().ToString('N').Substring(0,12))@example.test"
$env:E2E_PASSWORD = "E2e!$([guid]::NewGuid().ToString('N'))"
$env:E2E_PRODUCT_ID = ((Invoke-RestMethod 'http://localhost:4201/api/productos').data.items | Where-Object nombre -eq 'Cuaderno de notas').id
$env:E2E_NOMBRE = 'Prueba E2E Kubernetes'
$env:E2E_CODIGO_POSTAL = '38000'
python e2e/tests/real_e2e.py
Remove-Item Env:E2E_PASSWORD
```

La prueba modifica datos reales de demostración (crea usuarios, reseñas, carritos y pedidos, y consume una unidad). Usar exclusivamente un entorno de pruebas con stock suficiente. Cerrar los port-forward de API antes de recrear Pods.

## Mantenimiento y recuperación

```powershell
kubectl apply -f k8s/cronjobs
$job = "limpieza-prueba-$(Get-Date -Format yyyyMMddHHmmss)"
kubectl -n tienda create job --from=cronjob/limpiar-sesiones $job
kubectl -n tienda wait --for=condition=Complete "job/$job" --timeout=180s
kubectl -n tienda logs "job/$job"
```

CronJob diario 03:00 UTC, concurrencyPolicy Forbid. Reutiliza entrypoint y secretos de Usuarios; ejecuta migraciones pendientes y después limpia sesiones expiradas. La ejecución manual terminó en 7 segundos, eliminando cero sesiones. No se observó aún ejecución automática ni eliminación real de registros expirados.

Para demostrar recuperación, eliminar únicamente el Pod de Productos identificado por `kubectl -n tienda get pods -l app=api-productos`, esperar el reemplazo Ready y consultar el catálogo. Para escalamiento manual:

```powershell
kubectl -n tienda scale deployment/api-productos --replicas=2
kubectl -n tienda rollout status deployment/api-productos --timeout=180s
kubectl -n tienda get pods -l app=api-productos -o wide
kubectl -n tienda get endpointslices -l kubernetes.io/service-name=api-productos
kubectl -n tienda scale deployment/api-productos --replicas=1
```

La prueba de persistencia recreó `postgres-0` y `mongodb-0`, uno a la vez, esperando Ready y comparando datos antes y después. No eliminar StatefulSets, PVC, PV ni namespace para esta prueba. Los tres PVC hostpath tienen política Delete; su eliminación puede destruir datos. No son respaldos.

## Límites del entorno

Un nodo, una réplica inicial, estrategia Recreate (interrupciones posibles), sin Ingress, HPA, NetworkPolicies ni TLS. Los recursos tienen requests pero no límites individuales. TRUSTED_PROXIES se limita a loopback en varios servicios; los límites por IP pueden agrupar tráfico del proxy. Las imágenes se cargan localmente con imagePullPolicy Never; al actualizar una imagen hay que recrear el Deployment correspondiente y reabrir su port-forward. Los ConfigMaps montados con subPath requieren recrear Pods para incorporar cambios. Para regresar a Compose, detener el acceso y reducir las cargas de Kubernetes de forma controlada si se necesitan recursos; no borrar datos. Consultar [resultados de integración](../docs/validacion-integracion.md).
