# Nébula | Tienda Microservicios

**Plataforma de comercio electrónico con arquitectura de microservicios multi-stack**

Proyecto académico de integración de ocho APIs REST independientes, una interfaz Angular y almacenamiento por dominio. Se ejecuta localmente mediante Docker Compose o Kubernetes en Docker Desktop.

![Catálogo de Nébula sobre servicios reales](docs/evidencias/01-catalogo.png)

## 1. Descripción del proyecto

Nébula permite explorar productos, consultar existencias y reseñas, crear una cuenta, administrar un carrito, completar compras con pagos simulados y consultar pedidos, comprobantes y guías de envío. Cada dominio tiene su propia API y persistencia; el navegador accede a los servicios por un proxy Nginx de mismo origen.

## 2. Objetivo general

Diseñar, implementar e integrar una tienda electrónica distribuida que demuestre la interoperabilidad de diferentes lenguajes y frameworks mediante contratos REST, autenticación, persistencia, contenedores y orquestación local, evaluando el funcionamiento del flujo de compra y su recuperación ante fallos.

## 3. Características principales

- Registro de clientes, autenticación JWT y restauración de sesión tras recargar el navegador.
- Catálogo con búsqueda, categorías, ordenamiento, detalle y disponibilidad.
- Carrito persistente por usuario y checkout con cotización de envío.
- Pagos simulados aprobados o rechazados, comprobantes e historial de pedidos.
- Rastreo de envíos y publicación autenticada de reseñas.
- Protección de recursos por rol y titularidad, idempotencia y compensación de compras.
- Despliegue reproducible con Docker Compose y Kubernetes; sondas de salud, almacenamiento persistente y mantenimiento programado.

## 4. Tecnologías utilizadas

| Capa | Tecnología | Finalidad |
|---|---|---|
| Interfaz | Angular 21, TypeScript | SPA, vistas, formularios y consumo de APIs |
| Proxy | Nginx 1.29 Alpine | Servir frontend y enrutar solicitudes HTTP |
| Backend PHP | PHP 8.5, Laravel 13 | Usuarios, Productos, Pedidos |
| Backend Python | Python 3.12, FastAPI | Envíos, Reseñas |
| Backend Go | Go 1.26, Gin | Inventario |
| Backend JavaScript | Node.js 24, Express 5 | Carrito |
| Backend Java | Java 21, Spring Boot 3.5 | Pagos |
| Datos | PostgreSQL 17, MongoDB 8.0 | Persistencia relacional y documental |
| Contratos | REST, JSON, OpenAPI 3.0.3 | Integración independiente de lenguaje |
| Infraestructura | Docker, Compose, Kubernetes, kubectl | Construcción, ejecución y orquestación |
| Seguridad | JWT RS256, RSA 3072, Argon2id, SCRAM-SHA-256 | Identidad y protección de credenciales |
| Colaboración | Git, GitHub | Monorepo, ramas y revisión mediante PR |

## 5. Arquitectura del sistema

```mermaid
flowchart TD
    B[Navegador] --> F[Angular y Nginx]
    F --> U[Usuarios]
    F --> P[Productos]
    F --> I[Inventario]
    F --> C[Carrito]
    F --> O[Pedidos]
    F --> E[Envíos]
    F --> A[Pagos]
    F --> R[Reseñas]
    O --> C
    O --> P
    O --> I
    O --> E
    O --> A
    C --> P
    C --> I
    I --> P
    R --> P
    E --> O
    A --> O
    U & P & I & C & O & E & A --> PG[(PostgreSQL: 7 bases independientes)]
    R --> MG[(MongoDB: reseñas)]
```

El navegador usa rutas relativas `/api/...`, sin conocer los nombres internos de los servicios. Nginx publica únicamente las operaciones permitidas. Pedidos coordina el checkout mediante una saga simplificada; las demás APIs mantienen sus responsabilidades y datos propios. Las flechas representan comunicación lógica, no acceso directo a bases de otros dominios.

En Compose se utiliza la red `red-tienda`; en Kubernetes, Services ClusterIP y resolución DNS interna. Consulta [arquitectura detallada](docs/arquitectura.md).

## 6. Microservicios y responsabilidades

| Servicio | Responsabilidad |
|---|---|
| Usuarios | Registro, login, perfiles, emisión JWT y renovación de sesiones |
| Productos | Catálogo, filtros, detalle y alta administrativa |
| Envíos | Cotización, generación de guía, tránsito simulado y notificación a Pedidos |
| Inventario | Existencias, reservas, confirmación, liberación y reabastecimiento |
| Carrito | Artículos por usuario, snapshot versionado y finalización del checkout |
| Pedidos | Coordinación de compras, cálculo de importes, historial y recuperación |
| Pagos | Procesamiento simulado idempotente y consulta de comprobantes |
| Reseñas | Calificaciones y comentarios asociados a productos y usuarios |

### Puertos predeterminados en Docker Compose

| Puerto | Servicio | Tecnología | BD |
|---|---|---|---|
| 8001 | api-usuarios | PHP 8.5 / Laravel 13 | PostgreSQL |
| 8002 | api-productos | PHP 8.5 / Laravel 13 | PostgreSQL |
| 8003 | api-envios | Python 3.12 / FastAPI | PostgreSQL |
| 8004 | api-inventario | Go 1.26 / Gin | PostgreSQL |
| 8005 | api-carrito | Node 24 / Express 5 | PostgreSQL |
| 8006 | api-pedidos | PHP 8.5 / Laravel 13 | PostgreSQL |
| 8007 | api-pagos | Java 21 / Spring Boot 3.5 | PostgreSQL |
| 8008 | api-resenas | Python 3.12 / FastAPI | MongoDB |
| 4200 | frontend-tienda | Angular 21 / Nginx | Ninguna |
| 15432 | postgres | PostgreSQL 17 | - |
| 27017 | mongodb | MongoDB 8.0 | - |

## 7. Endpoints de las APIs

Las rutas de esta tabla describen los contratos de las APIs, no todas están publicadas por Nginx. Las operaciones internas y administrativas restringidas deben invocarse únicamente desde clientes autorizados en el entorno de diagnóstico. Cada API dispone además de `GET /health` y `GET /ready`.

| Servicio | Método | Ruta | Acceso | Función |
|---|---|---|---|---|
| usuarios | POST | /api/usuarios/registro | Público | Registrar cliente |
| usuarios | POST | /api/usuarios/login | Público | Iniciar sesión |
| usuarios | POST | /api/usuarios/refresh | Cookie de renovación y protección de origen | Renovar sesión y rotar cookie |
| usuarios | POST | /api/usuarios/logout | Cookie de renovación y protección de origen | Revocar sesión y retirar cookie |
| usuarios | GET | /api/usuarios/{id} | JWT del titular o admin | Consultar perfil |
| productos | GET | /api/productos | Público | Listar catálogo |
| productos | GET | /api/productos/{id} | Público | Consultar producto |
| productos | POST | /api/productos | JWT admin | Crear producto |
| envios | POST | /api/envios/cotizar | JWT o identidad interna autorizada | Cotizar envío |
| envios | POST | /api/envios/generar | Identidad interna autorizada | Generar guía |
| envios | GET | /api/envios/rastreo/{guia} | Titular/admin o identidad interna autorizada | Rastrear envío |
| inventario | GET | /api/inventario/{producto_id} | Público | Consultar existencias |
| inventario | POST | /api/inventario/reservar | Identidad interna autorizada | Reservar existencias |
| inventario | POST | /api/inventario/reabastecer | JWT admin | Reabastecer |
| inventario | POST | /api/inventario/confirmar | Identidad interna autorizada | Confirmar reserva |
| inventario | POST | /api/inventario/liberar | Identidad interna autorizada | Liberar reserva |
| carrito | GET | /api/carrito/{usuario_id} | Titular/admin o identidad interna autorizada | Consultar carrito |
| carrito | POST | /api/carrito/{usuario_id}/agregar | JWT del titular o admin | Agregar artículo |
| carrito | DELETE | /api/carrito/{usuario_id}/vaciar | Solo Pedidos, sin checkout activo | Vaciar carrito |
| carrito | POST | /api/carrito/{usuario_id}/iniciar | Solo Pedidos | Capturar snapshot versionado |
| carrito | POST | /api/carrito/{usuario_id}/finalizar | Solo Pedidos | Retirar cantidades compradas |
| carrito | POST | /api/carrito/{usuario_id}/liberar | Solo Pedidos | Cerrar snapshot sin retirar artículos |
| pedidos | POST | /api/pedidos | JWT cliente o admin | Crear pedido y coordinar compra |
| pedidos | GET | /api/pedidos/usuario/{usuario_id} | JWT del titular o admin | Historial de pedidos |
| pedidos | PATCH | /api/pedidos/{id}/estado | Solo Envíos | Actualizar pagado a enviado |
| pedidos | GET | /api/pedidos/{id} | Titular/admin o identidad interna autorizada | Consultar pedido |
| pagos | POST | /api/pagos/procesar | Identidad interna autorizada | Procesar pago simulado |
| pagos | GET | /api/pagos/pedido/{pedido_id} | Titular/admin o identidad interna autorizada | Consultar comprobante |
| resenas | GET | /api/resenas/producto/{producto_id} | Público | Consultar reseñas |
| resenas | POST | /api/resenas | JWT cliente o admin | Crear reseña |

## 8. Flujo de compra

```mermaid
flowchart TD
    A[Carrito y dirección] --> B[Pedidos: snapshot y recálculo de precios]
    B --> C{Reserva de inventario}
    C -->|Insuficiente| D[Cancelar sin cobro y liberar checkout]
    C -->|Correcta| E{Pago simulado}
    E -->|Rechazado| F[Liberar reserva y conservar carrito]
    E -->|Aprobado| G[Confirmar inventario y marcar pagado]
    G --> H[Generar guía y finalizar snapshot]
    H --> I[Historial, comprobante y rastreo]
    E -->|Resultado incierto| J[Recuperación durable con la misma clave]
```

Pedidos obtiene precios y costos desde las APIs, no del navegador. Una clave `Idempotency-Key` UUID v4 permite reintentar operaciones sin duplicar sus efectos. La finalización retira solamente el snapshot comprado. Un resultado incierto no se trata como rechazo definitivo. Envíos notifica a Pedidos cuando ocurre el despacho simulado. `tarjeta_simulada` aprueba y `transferencia_simulada` rechaza en el simulador actual.

Detalles: [flujo de compra](docs/flujo-compra.md).

## 9. Bases de datos y persistencia

PostgreSQL comparte un motor físico con siete bases y siete usuarios de aplicación independientes. MongoDB utiliza `db_resenas` con el usuario `usr_resenas` de permisos limitados. Los dominios intercambian datos mediante APIs, no mediante conexiones cruzadas a sus bases. Los volúmenes de Compose y los PVC de Kubernetes son independientes: cambiar de entorno no migra los datos.

### Migraciones por servicio

| Servicio | Base de datos | Usuario DB | Comando migración | Comportamiento |
|---|---|---|---|---|
| Usuarios | db_usuarios | usr_usuarios | `docker compose run --rm --no-deps api-usuarios php artisan migrate --force` | Automático al iniciar; comando manual de referencia |
| Productos | db_productos | usr_productos | `docker compose run --rm --no-deps api-productos php artisan migrate --force` | Automático al iniciar; comando manual de referencia |
| Carrito | db_carrito | usr_carrito | `docker compose run --rm --no-deps api-carrito node src/migrate.js` | Automático al iniciar; comando manual de referencia |
| Pedidos | db_pedidos | usr_pedidos | `docker compose run --rm --no-deps api-pedidos php artisan migrate --force` | Automático al iniciar; comando manual de referencia |
| Inventario | db_inventario | usr_inventario | `migrate()` en arranque | Automático al iniciar |
| Envíos | db_envios | usr_envios | `migrate()` en arranque | Automático al iniciar |
| Pagos | db_pagos | usr_pagos | Flyway al arranque | Automático al iniciar |
| Reseñas | db_resenas | usr_resenas | `ensure_review_indexes()` al arranque | Crea índices únicos; `/ready` responde 503 mientras los índices no estén listos |

El checkout de Pedidos tiene un límite propio de **5 solicitudes por minuto** (`RATE_LIMIT_CHECKOUT_POR_MIN` en Compose), además de los límites generales.

## 10. Seguridad y autenticación

- JWT RS256: clave privada en Usuarios (también en su Job de mantenimiento), clave pública para verificación; emisor `api-usuarios`, audiencia `tienda-microservicios`, `sub` UUID, roles `cliente` y `admin`, vigencia de 60 minutos.
- Contraseñas con Argon2id; registro público fuerza el rol cliente, alta administrativa mediante comando controlado.
- El access token se mantiene en memoria de Angular. Para el navegador, login con `X-Session-Refresh: 1` y origen autorizado emite una cookie `nebula_refresh` HttpOnly, SameSite Strict, con vigencia absoluta de siete días. El token opaco se almacena en PostgreSQL como hash SHA-256 y se rota al renovar. Reutilizar un token consumido revoca su familia.
- Al recargar, Angular solicita renovación mediante `/api/usuarios/refresh`; logout revoca la familia y retira la cookie. Los JWT ya emitidos pueden seguir siendo válidos hasta expirar.
- Renovación y logout requieren encabezado de protección y origen permitido. La cookie Secure se desactiva únicamente para HTTP local; HTTPS es necesario fuera de este entorno.
- Autorización de titularidad y roles en backend; los guards de Angular no sustituyen estas validaciones.
- `X-Service-Token` independiente por par de servicios; Nginx elimina ese encabezado entrante y bloquea rutas internas. Los endpoints administrativos directos son para diagnóstico local.
- CORS restrictivo, validación de entradas, consultas parametrizadas, importes calculados en backend y límites de solicitudes. Los límites varían por servicio (p. ej. checkout 5/min); no son globales entre réplicas.
- PostgreSQL exige SCRAM-SHA-256 y MongoDB autenticación. `.env`, claves y Secrets reales no deben almacenarse en Git.

Consulta [seguridad](docs/seguridad.md) y [decisiones técnicas](docs/decisiones-tecnicas.md).

## 11. Estructura del repositorio

```text
tienda-microservicios/
├── api-usuarios/       # Laravel
├── api-productos/      # Laravel
├── api-envios/         # FastAPI
├── api-inventario/     # Go / Gin
├── api-carrito/        # Express
├── api-pedidos/        # Laravel
├── api-pagos/          # Spring Boot
├── api-resenas/        # FastAPI
├── frontend-tienda/   # Angular y Nginx
├── infra/             # Inicialización de bases de datos
├── scripts/           # Generación local de credenciales y claves
├── k8s/               # Manifiestos, configuración y guía
├── e2e/               # Pruebas de integración HTTP
├── docs/              # Documentación, OpenAPI y evidencias
├── docker-compose.yml
├── .env.example
└── README.md
```

## 12. Instalación y ejecución

Clonar el repositorio y ejecutar los comandos desde su raíz.

```bash
git clone https://github.com/P4quiton/tienda-microservicios.git
cd tienda-microservicios
```

En una instalación existente, conservar `.env`, las claves RSA y los volúmenes. Los pasos de generación son solo para una instalación nueva.

### Requisitos previos

- Docker Engine y Docker Compose compatibles con los manifiestos (entorno validado: Engine 29.9.3, Compose 5.7.1)
- OpenSSL (para generar claves JWT)
- PowerShell (Windows; probado con PowerShell 7.4 y entorno de integración Windows PowerShell 5.1) o bash (Linux)

## 13. Despliegue con Docker Compose

### Pasos de inicialización

#### En Linux

```bash
# 1. No hay un script Linux equivalente a scripts/init-env.ps1.
# Crear .env desde la plantilla y generar credenciales aleatorias localmente.
set -euo pipefail
test ! -e .env || { echo '.env ya existe; consérvalo y no lo sobrescribas.' >&2; exit 1; }
umask 077
cp .env.example .env
for name in POSTGRES_PASSWORD POSTGRES_USUARIOS_PASSWORD POSTGRES_PRODUCTOS_PASSWORD POSTGRES_ENVIOS_PASSWORD POSTGRES_INVENTARIO_PASSWORD POSTGRES_CARRITO_PASSWORD POSTGRES_PEDIDOS_PASSWORD POSTGRES_PAGOS_PASSWORD MONGO_INITDB_ROOT_PASSWORD MONGO_RESENAS_PASSWORD SERVICE_TOKEN_PEDIDOS_CARRITO SERVICE_TOKEN_PEDIDOS_INVENTARIO SERVICE_TOKEN_PEDIDOS_ENVIOS SERVICE_TOKEN_PEDIDOS_PAGOS SERVICE_TOKEN_ENVIOS_PEDIDOS SERVICE_TOKEN_PAGOS_PEDIDOS; do
  value=$(openssl rand -hex 32)
  sed -i "s|^${name}=.*|${name}=${value}|" .env
done
for name in USUARIOS_APP_KEY PRODUCTOS_APP_KEY PEDIDOS_APP_KEY; do
  value="base64:$(openssl rand -base64 32)"
  sed -i "s|^${name}=.*|${name}=${value}|" .env
done

# 2. Generar claves JWT RSA de 3072 bits (la privada solo para api-usuarios).
mkdir -p api-usuarios/storage/keys
test ! -e api-usuarios/storage/keys/jwt-private.pem && test ! -e api-usuarios/storage/keys/jwt-public.pem || { echo "Ya existen claves; no sobrescribir." >&2; exit 1; }
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out api-usuarios/storage/keys/jwt-private.pem
openssl pkey -in api-usuarios/storage/keys/jwt-private.pem -pubout -out api-usuarios/storage/keys/jwt-public.pem

# 3. Construir imágenes de aplicación.
docker compose --parallel 2 build

# 4. Levantar servicios base de datos
docker compose up -d --no-build --wait --wait-timeout 180 postgres mongodb

# 5. Esperar a que las bases estén healthy
docker compose ps

# 6. Levantar APIs y frontend
docker compose up -d --no-build --wait --wait-timeout 180
```

#### En Windows (PowerShell)

```powershell
# 1. Generar .env con variables y credenciales aleatorias
.\scripts\init-env.ps1
.\scripts\init-jwt.ps1

# 2. Construir imágenes de aplicación
docker compose --parallel 2 build

# 3. Levantar servicios base de datos
docker compose up -d --no-build --wait --wait-timeout 180 postgres mongodb

# 4. Esperar a que las bases estén healthy
docker compose ps

# 5. Levantar APIs y frontend
docker compose up -d --no-build --wait --wait-timeout 180
```

> **Nota:** Los siete servicios PostgreSQL ejecutan sus migraciones al arrancar; Reseñas prepara sus índices. No se requieren Jobs de migración separados en este entorno. Los datos iniciales del catálogo se cargan explícitamente.

### Verificación del arranque

```bash
# Verificar health endpoints (liveness) y ready endpoints (readiness)
curl http://localhost:8001/health
curl http://localhost:8001/ready
curl http://localhost:8002/health
curl http://localhost:8006/ready
curl http://localhost:8005/ready

# Verificar frontend
curl http://localhost:4200/

# Verificar bases de datos
docker compose exec postgres sh -c 'PGPASSWORD="$POSTGRES_PASSWORD" psql -h 127.0.0.1 -U "$POSTGRES_USER" -d postgres -tAc "SELECT 1"'
docker compose ps mongodb # healthcheck autenticado definido en Compose
```

### Inicializar datos y acceder

```powershell
docker compose exec api-productos php artisan db:seed --force
docker compose exec api-usuarios php artisan usuarios:crear-admin # solo si no existe
```

Abrir [http://localhost:4200](http://localhost:4200). Para las sesiones persistentes en HTTP local, comprobar que `.env` contiene `REFRESH_COOKIE_SECURE=false` y que `REFRESH_ALLOWED_ORIGINS` incluye el origen utilizado. El catálogo inicial contiene cuatro productos sin existencias. Autenticar al administrador mediante `POST /api/usuarios/login` y reabastecer por la API directa de Inventario (8004) con JWT admin, `Idempotency-Key` UUID v4 y body `producto_id`, `cantidad`. Consultar los UUID del entorno actual en `GET /api/productos`; no reutilizar identificadores de otra instalación. No publicar credenciales ni tokens.

## 14. Despliegue con Kubernetes

El entorno validado utiliza Docker Desktop con un nodo, contexto `docker-desktop`, imágenes locales y namespace `tienda`. Requisitos adicionales: kubectl, Kubernetes habilitado y PowerShell. Primero generar credenciales y construir imágenes según los pasos anteriores (no reconstruir si ya están actualizadas). Las bases deben tener sus imágenes disponibles localmente: `postgres:17-alpine` y `mongo:8.0`.

```powershell
kubectl config current-context
kubectl get nodes
docker compose pull postgres mongodb
powershell -NoProfile -ExecutionPolicy Bypass -File .\k8s\scripts\preparar.ps1
kubectl apply --dry-run=server -f k8s/configmaps -f k8s/services -f k8s/storage -f k8s/databases -f k8s/deployments -f k8s/cronjobs
docker compose stop
kubectl apply -f k8s/configmaps -f k8s/services -f k8s/storage
kubectl apply -f k8s/databases
kubectl -n tienda rollout status statefulset/postgres --timeout=300s
kubectl -n tienda rollout status statefulset/mongodb --timeout=300s
kubectl apply -f k8s/deployments
kubectl -n tienda get deployments,statefulsets,svc,pvc
```

Esperar a que los once Pods estén Ready antes de inicializar catálogo, administrador y existencias según la [guía completa de Kubernetes](k8s/README.md). En una terminal independiente:

```powershell
kubectl -n tienda port-forward --address 127.0.0.1 service/frontend-tienda 4201:4200
```

Acceso: [http://localhost:4201](http://localhost:4201). Los orígenes autorizados de Usuarios corresponden al puerto 4201. No utilizar simultáneamente sesiones de Compose y Kubernetes en el mismo perfil del navegador: las cookies no se aíslan por puerto.

| Recurso | Estado comprobado |
|---|---|
| Deployments | 9 disponibles (8 APIs y frontend) |
| StatefulSets | 2 disponibles (PostgreSQL y MongoDB) |
| Services ClusterIP | 11 |
| Secrets | 12 generados localmente |
| ConfigMaps | 15 observados, incluido kube-root-ca.crt |
| PVC hostpath | 3 Bound: PostgreSQL 1 GiB, MongoDB 1 GiB y configuración 128 MiB |
| CronJob | `limpiar-sesiones`, diario 03:00 UTC, ejecución manual exitosa |

Las sondas `/health` y `/ready` controlan liveness y readiness de las APIs. Se comprobó reemplazo automático de Pods, escalamiento manual de Productos de una a dos réplicas y retorno a una, y persistencia después de recrear los Pods de bases de datos. El CronJob se aplica con `kubectl apply -f k8s/cronjobs` una vez validado Usuarios. No borrar PVC, PV ni namespace para detener el sistema.

## 15. Pruebas y resultados

Resultados observados durante la integración del 27–28 de noviembre de 2026:

| Validación | Resultado |
|---|---|
| E2E HTTP Docker Compose | 10/10 escenarios |
| E2E HTTP Kubernetes | 10/10 escenarios |
| Comprobaciones HTTP de seguridad Compose | 39/39 |
| Comprobaciones HTTP de seguridad Kubernetes | 14/14, incluidas 5 de manipulación de importes |
| Pruebas PHP Usuarios | 22/22, 60 aserciones |
| Pruebas Angular | 9/9 |
| Contratos OpenAPI | 8/8 válidos |
| Manifiestos estáticos (server dry run) | 36/36 |
| Sesión y carrito en Kubernetes | 12/12 |
| Compra desde Angular en Kubernetes | 8/8 |
| Regresión final del frontend en Kubernetes | 14/14 |
| Recuperación y persistencia | Catálogo, inventario, cuenta, pedidos, comprobantes y reseñas conservados |
| Escalamiento de Productos | 1 → 2 → 1; cinco consultas HTTP 200 con dos réplicas |
| CronJob | Job manual Complete en 7 s, 0 sesiones expiradas eliminadas |

Las 53 comprobaciones HTTP de seguridad incluyen escenarios repetidos en distintos entornos. Las pruebas de concurrencia existen en el código, pero no se volvió a ejecutar toda esa suite en Kubernetes. La ejecución automática del CronJob y el borrado efectivo de registros expirados no se observaron en el clúster.

Para reproducir las pruebas E2E, usar un usuario nuevo y un UUID de producto del entorno actual con existencias suficientes. El arnés modifica datos de demostración. Consultar [validación de integración](docs/validacion-integracion.md) y [guía Kubernetes](k8s/README.md).

## 16. Evidencias del funcionamiento

Capturas de la integración real sobre Docker Compose, tomadas el 27 de noviembre de 2026. Son evidencias de esa versión, anteriores a las últimas mejoras de sesión e imágenes.

| Vista | Evidencia |
|---|---|
| Catálogo | [Ver captura](docs/evidencias/01-catalogo.png) |
| Detalle y reseñas | [Ver captura](docs/evidencias/02-detalle.png) |
| Checkout | [Ver captura](docs/evidencias/03-checkout.png) |
| Confirmación | [Ver captura](docs/evidencias/04-confirmacion.png) |
| Mis pedidos | [Ver captura](docs/evidencias/05-mis-pedidos.png) |

![Confirmación de compra con pago simulado](docs/evidencias/04-confirmacion.png)

Más información: [registro de evidencias](docs/evidencias/README.md).

## 17. Limitaciones del sistema

- Proyecto académico: no existe pasarela de pagos, transportista real ni reembolsos reales.
- Un único nodo y una instancia de cada motor de datos: recuperación de Pods no equivale a alta disponibilidad. No se implementaron HPA, Ingress, NetworkPolicies ni TLS. Los Deployments usan Recreate; las actualizaciones pueden interrumpir el servicio.
- Los recursos de aplicación tienen requests, sin límites individuales. No se realizó un benchmark de carga ni se verificó el reparto de solicitudes entre réplicas.
- Las credenciales de Compose se reutilizan en Kubernetes solo para la demostración. No se verificó cifrado de Secrets en reposo. Las políticas de proxy y rate limiting son locales y pueden agrupar tráfico.
- Las sesiones persistentes tienen limitaciones de concurrencia entre navegadores y los JWT emitidos no se revocan inmediatamente. En Compose no se configuró un proceso permanente de limpieza de sesiones.
- No se realizó una auditoría exhaustiva de seguridad, concurrencia o historial Git. Los PVC y volúmenes no sustituyen respaldos; la política Delete de hostpath puede destruir datos al eliminar los PVC.

## 18. Documentación adicional

| Documento | Contenido |
|---|---|
| [Arquitectura](docs/arquitectura.md) | Componentes y red |
| [Contratos API](docs/contratos-api.md) | Endpoints, permisos y convenciones |
| [OpenAPI](docs/api/) | Ocho especificaciones YAML |
| [Flujo de compra](docs/flujo-compra.md) | Saga y compensaciones |
| [Seguridad](docs/seguridad.md) | Identidad y protección de recursos |
| [Infraestructura](docs/infraestructura.md) | Datos, usuarios y volúmenes |
| [Decisiones técnicas](docs/decisiones-tecnicas.md) | Acuerdos de implementación |
| [Contribución](docs/contribucion.md) | Ramas, revisiones y colaboración |
| [Validación](docs/validacion-integracion.md) | Resultados y alcance de pruebas |
| [Kubernetes](k8s/README.md) | Despliegue, datos iniciales, E2E y mantenimiento |

## 19. Integrantes y responsabilidades

| Integrante | Responsabilidades principales |
|---|---|
| P4quiton | Coordinación, arquitectura, Usuarios, Docker Compose, infraestructura, Kubernetes, contratos e integración final |
| Jesús Elguera | Productos, Inventario y Reseñas |
| Andrés Monjaras | Carrito, Pedidos, Pagos, Envíos y pruebas E2E |
| Omar Bolaños | Frontend Angular y experiencia de usuario |

Las responsabilidades se asignaron por dominio; las correcciones y validaciones de integración fueron colaborativas.
