# Validación de integración

Corte de evidencia: 28 de noviembre de 2026. Rama feature/system-integration, base ca2a657, cambios locales de integración aún sin commit al momento de registrar las pruebas. Los resultados corresponden a ejecuciones reportadas durante la integración, no a una auditoría independiente.

| Prueba | Entorno | Resultado |
|---|---|---|
| Servicios desplegados | Compose | 11 saludables |
| E2E real | Compose | 10/10, repetido tras implementar sesiones |
| Seguridad HTTP | Compose | 39/39 comprobaciones |
| Usuarios PHPUnit | PostgreSQL aislado de pruebas | 22 pruebas, 60 aserciones |
| Angular unitarias | Local | 9/9, salida 0 |
| Angular compilación | Local | Salida 0; bundle inicial 368.82 kB, transferencia estimada 99.73 kB |
| OpenAPI | Local | 8 contratos válidos antes de cierre |
| Python E2E sintaxis | Local | py_compile salida 0 |
| Kubernetes dry run | Clúster local | 36/36 recursos estáticos aceptados |
| Kubernetes despliegue | Clúster local | 11 Pods Ready, 9 Deployments, 2 StatefulSets, 11 Services, 12 Secrets, 15 ConfigMaps incluyendo kube-root-ca.crt, 3 PVC Bound |
| Migraciones Laravel | Kubernetes | 9/9 comprobadas en Usuarios, Productos y Pedidos |
| Readiness de APIs | Kubernetes | 8/8 HTTP 200 |
| Sesión y carrito | Kubernetes | 12/12 comprobaciones manuales |
| E2E real | Kubernetes | 10/10, sin fallos |
| Compra desde Angular | Kubernetes | 8/8 comprobaciones manuales |
| Recuperación de Productos | Kubernetes | Pod nuevo, catálogo conservado |
| Escalamiento manual | Kubernetes | 1 → 2 → 1, cinco consultas HTTP 200 durante dos réplicas |
| Persistencia | Kubernetes | Productos, existencias y reseñas conservados; ambos Pods de BD recreados, tres PVC Bound |
| CronJob | Kubernetes | Job manual Complete 1/1, 7 s, cero sesiones expiradas |

No sumar filas como si fueran casos únicos; algunas verificaciones se solapan.

## Escenarios E2E

Preflight, registro/login JWT, catálogo/inventario, reseña autenticada, cotización, carrito con UUID v4, carrito competidor, compra aprobada y reintento idempotente, rechazo por stock insuficiente sin cobro y acceso sin JWT. El escenario de competencia no constituye una prueba exhaustiva de concurrencia simultánea. Rate limit 429 no se ejecuta en el script E2E; sí se comprobó por separado en Compose. La transferencia simulada rechazada se verificó desde Angular en Compose.

## Evidencia de Kubernetes

| Producto | Antes de recrear BD | Después |
|---|---:|---:|
| Audífonos inalámbricos | 50 | 50 |
| Balón de fútbol | 48 | 48 |
| Cuaderno de notas | 49 | 49 |
| Lámpara de escritorio | 50 | 50 |

Los cuatro UUID se conservaron; Compare-Object no mostró diferencias. La respuesta de reseñas fue idéntica tras recrear MongoDB (una reseña, cinco estrellas). PostgreSQL y MongoDB obtuvieron nuevos UID. Productos recuperó automáticamente un Pod con otra IP y el Service siguió siendo accesible. La reducción a una réplica terminó con un endpoint activo. No se comprobó la distribución individual de solicitudes entre réplicas ni disponibilidad durante todo el reinicio.

## Incidencias resueltas

- DNS de Compose tras recreación de red: recreación controlada de contenedores BD sin borrar volúmenes y reinicio de APIs.
- Login persistente HTTP 403 en Kubernetes: corrección de REFRESH_ALLOWED_ORIGINS para el puerto local 4201 y reinicio de Usuarios; login y renovación confirmados después.
- Imágenes de catálogo de demostración: recursos locales de respaldo; logo optimizado. Correcciones menores adicionales de normalización y estado de reseñas compiladas, pendientes de verificar en imagen final al corte.

## Pendientes y límites

Confirmar cuenta, pedidos y comprobantes tras recreación de PostgreSQL desde el navegador. Aplicar APP_URL corregido, reconstruir solo frontend y ejecutar regresión de reseñas e imágenes. No se han completado pruebas exhaustivas de manipulación de precios, concurrencia simultánea, renovación por temporizador, fallos inducidos durante pago ni auditoría HTTP completa en Kubernetes. El Job manual no demuestra ejecución automática futura ni eliminación efectiva de sesiones expiradas. No existe alta disponibilidad multinodo, pasarela real ni transportista real. No se verificó respaldo/restauración ante pérdida de PVC ni escaneo integral del historial Git.

## Validaciones complementarias del 28 de noviembre de 2026

| Validacion | Resultado |
|---|---|
| Bloqueo de operaciones internas y administrativas por Nginx en Kubernetes | 6/6 |
| Proteccion CSRF y ausencia de cookie de renovacion | 3/3 |
| Rechazo de campos monetarios manipulados en Pedidos | 5/5 |
| Persistencia de cuenta, pedido, comprobante y guia | Correcta |
| Visualizacion de caracteres acentuados en navegador | Correcta |
| Pruebas unitarias finales de Angular | 9/9 |
| Compilacion de produccion de Angular | Exitosa |

En conjunto se ejecutaron 53 comprobaciones HTTP de seguridad:
39 en Docker Compose y 14 en Kubernetes, incluyendo escenarios repetidos.

El codigo contiene pruebas especificas de concurrencia, idempotencia,
reservas simultaneas y prevencion de sobreventa en Pedidos e Inventario.
La suite completa de concurrencia no se volvio a ejecutar en Kubernetes.

Estos resultados corresponden al entorno academico local y no equivalen
a una certificacion de seguridad para produccion.

## Regresion final del frontend en Kubernetes

Fecha: 28 de noviembre de 2026.

Imagen desplegada: tienda/frontend-tienda:1.0.0
Identificador: sha256:741eaee7b7ea2e43ab74377fa09620b5614e35635be1bb73b02ed1d7311ff187

| Comprobacion | Resultado |
|---|---|
| Carga del frontend | OK |
| Visualizacion del logotipo | OK |
| Imagenes de los cuatro productos | OK |
| Inicio de sesion | OK |
| Persistencia de sesion despues de F5 | OK |
| Funcionamiento del carrito | OK |
| Persistencia del historial de pedidos | OK |
| Consulta de comprobantes | OK |
| Publicacion de resena | OK |
| Mensaje de publicacion exitosa | OK |
| Rechazo de resena duplicada HTTP 409 | OK |
| Visualizacion exclusiva del mensaje de error | OK |
| Ausencia de errores inesperados en consola | OK |
| Cierre de sesion | OK |

Resultado: 14/14 comprobaciones exitosas.

Estado final del despliegue:
- 11 Pods de aplicacion e infraestructura disponibles.
- 9 Deployments disponibles.
- 2 StatefulSets disponibles.
- 3 PVC en estado Bound.
- Configuracion de Nginx validada.
- Configuracion de Usuarios actualizada.
- Sin reinicios inesperados en los Pods observados.

La implementacion cumple los escenarios funcionales evaluados
para la practica academica.
