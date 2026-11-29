# Seguridad

JWT RS256, clave privada en Usuarios y su CronJob de mantenimiento en Kubernetes, pública para verificación. Claims obligatorios sub (UUID), role (cliente/admin), iss=api-usuarios, aud=tienda-microservicios, iat y exp (60 minutos). Validar algoritmo explícito, firma, emisor, audiencia y vigencia. Argon2id para contraseñas; registro fuerza cliente, admin por comando interactivo `usuarios:crear-admin`. Rate limiting en login. Nunca registrar tokens, contraseñas o datos sensibles.

Operaciones protegidas: verificar identidad y propiedad en backend, no confiar en guards de Angular. JWT de acceso en memoria del frontend; al recargar se intenta restaurar la sesión mediante una cookie de renovación. No usar datos de tarjeta reales. HTTPS obligatorio fuera de entorno local.

Identidad entre servicios: `X-Service-Token`, secreto aleatorio independiente por par llamador/destino; el receptor compara en tiempo constante y asigna permisos a la identidad del llamador. Pedidos llama a inventario, carrito, envíos y pagos; Pagos y Envíos consultan Pedidos para verificar titularidad usando su propia identidad. No reutilizar el token de cliente como credencial interna. Si una consulta interna requiere conocer al titular, el servicio que recibe al usuario valida su JWT y compara sub con usuario_id devuelto por Pedidos. Nunca enviar secretos al navegador; proxy bloquea rutas internas y elimina encabezados X-Service-Token entrantes. PATCH estado exclusivamente Envíos con token específico, solo pagado -> enviado; repetición enviado sin nuevo efecto. Pedidos actualiza pendiente -> pagado/cancelado localmente. Proxy bloquea iniciar/finalizar/liberar/vaciar de Carrito y PATCH de Pedidos; solo Pedidos puede invocar las operaciones internas de Carrito.

Secrets de Kubernetes no equivalen a cifrado por sí solos: no guardar valores reales en Git ni en imágenes. `.env.example` solo nombres y marcadores. ConfigMap solo datos no sensibles. Bases publicadas solo en loopback en Compose y no publicadas al host por defecto en Kubernetes, credenciales de mínimo privilegio. Validar entradas y consultas parametrizadas. Errores sin stack traces.

## Seguridad de las bases de datos

La infraestructura de desarrollo utiliza usuarios independientes por microservicio, evitando el uso de credenciales administrativas desde las aplicaciones.

PostgreSQL exige autenticación SCRAM-SHA-256 mediante un archivo pg_hba.conf personalizado. No se permiten conexiones mediante el método trust.

Los usuarios PostgreSQL solamente tienen permisos sobre sus respectivas bases de datos y no cuentan con privilegios administrativos globales.

MongoDB utiliza autenticación obligatoria y un usuario con permisos readWrite limitados a db_resenas.

Los puertos publicados de ambos motores se restringen a localhost. La comunicación entre los contenedores se realiza mediante la red red-tienda.

Las contraseñas se generan mediante un generador criptográficamente seguro y se almacenan en archivos de entorno excluidos del control de versiones.

Se realizaron pruebas de autenticación, autorización, aislamiento entre bases de datos y persistencia de información.

Consultar [Infraestructura de bases de datos](infraestructura.md) para conocer las configuraciones y los procedimientos de validación.

## Sesiones persistentes

- Login convencional sigue disponible para clientes API. Angular solicita una sesión persistente mediante `X-Session-Refresh: 1` y origen permitido.
- Cookie `nebula_refresh`: HttpOnly, SameSite Strict, host-only, ruta `/api/usuarios`. Secure se desactiva exclusivamente para HTTP local; activar con HTTPS fuera de este entorno.
- Token opaco de 32 bytes aleatorios; se almacena únicamente su hash SHA-256 en `sesiones_refresh`. Expiración absoluta de siete días, rotación al renovar, revocación de la familia si se reutiliza un token consumido.
- Refresh y logout requieren encabezado y origen autorizados. Las respuestas de autenticación no se almacenan en caché. Angular restaura sesión al iniciar, coordina renovación y logout entre pestañas cuando el navegador admite los mecanismos utilizados, y evita guardar el JWT en almacenamiento persistente.
- Logout revoca la familia de renovación y borra la cookie. El JWT emitido anteriormente puede seguir siendo válido hasta expirar (60 minutos); no hay revocación inmediata distribuida. Navegadores sin Web Locks o una respuesta de renovación perdida pueden causar conflictos de rotación y exigir autenticarse otra vez. Cookies no aisladas por puerto: evitar ejecutar ambos frontends en la misma sesión de navegador.
- Limpieza: `php artisan usuarios:limpiar-sesiones`; CronJob diario a las 03:00 UTC en Kubernetes. Compose no ejecuta un trabajador de planificación dedicado.

## Alcance de seguridad

La auditoría HTTP de Compose superó 39 comprobaciones de autenticación, propiedad, firmas alteradas, roles, CSRF, rutas internas, rate limit y archivos sensibles. No es una certificación de seguridad. En Kubernetes se verificaron sesiones y acceso sin JWT mediante E2E; no se repitió la auditoría completa. No hay TLS interno, NetworkPolicies, cifrado de Secrets en reposo verificado, ni gestión externa de secretos. Los límites por IP y la confianza en proxies requieren ajustes para producción. Las credenciales y RSA se reutilizan entre entornos únicamente para esta práctica local. No se ha realizado un escaneo exhaustivo del historial Git.
