# Documentación técnica — OX3 Gestión

Fecha de revisión: 18 de diciembre de 2026. Documento basado en el código del repositorio y en los resultados de las [pruebas automatizadas](tests/resultados.md) sobre la demostración local; no constituye una verificación del servidor de producción. No contiene credenciales ni datos de las bases locales.

| Documento | Contenido |
| --- | --- |
| [README.md](README.md) | Problema, hipótesis, MVP e incrementos, requisitos RF-01 a RF-16 de la Solemne I, demostración y procesos de prueba. |
| **TECNICO.md** (este) | Arquitectura, datos, módulos, seguridad y la especificación detallada de cada requisito. |
| [INSTALACION.md](INSTALACION.md) | Instalación en el hosting, cron, correo, respaldos y restauración, actualización y solución de problemas. |
| [OWASP.md](OWASP.md) | Revisión de seguridad frente al OWASP Top 10:2025, con evidencia y observaciones. |
| [tests/resultados.md](tests/resultados.md) | Último informe de las 28 pruebas automatizadas. |

## 1. Propósito y alcance

Aplicación web multiempresa de gestión documental, comercial y financiera para OX3 Capacitaciones y Magallanes ROV Marine (MRM). Incluye proyectos y carpetas de documentos, cotizaciones, proformas en español o inglés y en CLP, USD o EUR, órdenes de compra, ingresos y gastos con reparto por centro de costo, rendiciones, presupuestos con control de ejecución, diseño y evaluación económica de cursos, indicadores, usuarios, notificaciones, bitácora y respaldos cifrados. Se puede instalar como app (PWA).

El sistema es un monolito PHP con HTML generado en el servidor, sin framework, sin Composer y sin compilación de frontend. La navegación y las operaciones usan enlaces y formularios sobre `index.php`, y la interfaz no usa JavaScript propio.

## 2. Arquitectura

```mermaid
flowchart TD
    B[Navegador o PWA] --> I[public_html/index.php]
    I --> A[private/app.php]
    A --> S[Sesión, autenticación, empresa y permisos]
    S --> M[Módulos de negocio]
    M --> D[(SQLite de la empresa)]
    M --> U[Documentos privados en uploads]
    M --> AI[CLI Rust · Ollama en localhost]
    AI --> IX[(Índice semántico por empresa)]
    M --> V[Vistas PHP y CSS]
    V --> B
    A --> N[Notificaciones y cola de correo]
    C[cron.php por CLI] --> A
    N --> SMTP[Servidor de correo]
    A --> K[Respaldos cifrados]
```

`public_html/index.php` carga `private/app.php` mediante una ruta relativa al directorio padre. `app.php` prepara cabeceras y sesión, carga la configuración, abre SQLite, crea o adapta tablas, determina la empresa, carga los módulos, procesa la petición y finalmente incluye `view.php`.

Los módulos comparten variables y funciones globales, principalmente `$db`, `$config`, `$user`, `$canEdit`, `$isAdmin` y `$empresaKey`. La función `query()` prepara el SQL y ejecuta sus parámetros con PDO.

## 3. Estructura del repositorio

| Ruta | Responsabilidad |
| --- | --- |
| `public_html/index.php` | Punto de entrada web. |
| `public_html/.htaccess` | Desactiva el listado de directorios, bloquea archivos que empiezan con punto y declara el tipo del manifiesto PWA. |
| `public_html/.user.ini` | Desactiva la barra de progreso de cargas de PHP (mitigación documentada en el propio archivo). |
| `public_html/manifest.webmanifest`, `assets/` | Manifiesto PWA, íconos, logos y hoja de estilos. |
| `private/app.php` | Inicialización, autenticación, empresas, usuarios, documentos y despacho de peticiones. |
| `private/view.php` y `private/*_view.php` | Interfaz principal y vistas de cada módulo. |
| `private/config.example.php` | Plantilla versionada de configuración, sin secretos. |
| `private/security.php` | Claves, TOTP, códigos de recuperación y bitácora encadenada. |
| `private/account.php` | Mi cuenta, segundo factor, bitácora, seguridad y descarga de respaldos. |
| `private/oc.php`, `private/cot.php` | Órdenes de compra y cotizaciones. |
| `private/proforma.php`, `private/intl.php` | Proformas (MRM) y utilidades de idioma, moneda e Incoterms para documentos imprimibles. |
| `private/contable.php` | Centros de costo, ingresos y gastos, comprobantes y rendiciones. |
| `private/presupuesto.php` | Presupuestos, aprobación, ejecución y alertas. |
| `private/cursos.php`, `private/cursos_xlsx.php` | Diseño y evaluación de cursos (OX3) y carga masiva desde Excel. |
| `private/dash.php` | Indicadores, comparación de períodos y gráficos SVG. |
| `private/notify.php` | Notificaciones internas, correo SMTP y tareas diarias. |
| `private/backup.php`, `private/respaldo.php` | Respaldos cifrados y herramienta de consola para verificarlos y restaurarlos. |
| `private/cron.php` | Tareas programadas por consola. |
| `private/office.php`, `private/qr.php` | Vista previa de Word, Excel y PowerPoint; código QR para el enrolamiento TOTP. |
| `private/ai.php`, `private/ai_view.php`, `private/ai/` | Interfaz autenticada y CLI Rust para indexación híbrida y recuperación local con Ollama. |
| `private/.htaccess` | Deniega el acceso HTTP al directorio. |
| `demo/` | Demostración local con datos ficticios (`levantar.sh`, `seed.php`). |
| `tests/` | Pruebas automatizadas (`funcionales.php`, `ejecutar.sh`) y su último informe. |
| `.github/workflows/pruebas.yml` | Integración continua: ejecuta las pruebas en PHP 8.1 y 8.3. |

Los archivos de ejecución `config.php`, `app.key`, `gestion.sqlite`, `audit.anchor`, `uploads/`, `backups/` y `private/empresas/` no se publican en Git.

## 4. Requisitos de ejecución

- PHP 8.1 o superior; recomendado 8.3. La integración continua prueba ambas versiones.
- Extensiones: `pdo_sqlite`, `sqlite3`, `fileinfo`, `zip`, `sodium` y `dom`. Para Turnstile se usa `curl` si está disponible y, si no, streams HTTP.
- Soporte TLS/OpenSSL para correo seguro y HTTPS.
- Permisos de escritura del usuario PHP sobre `private/` y sus subcarpetas de datos, documentos y respaldos.
- Servidor web con la raíz documental en `public_html/`. En Apache se aplican los `.htaccess`; en otros servidores hay que configurar restricciones equivalentes.
- PHP CLI para las tareas programadas y la recuperación de respaldos.

`app.php` se niega a ejecutarse por HTTP si detecta `private/` dentro de `DOCUMENT_ROOT`. Los pasos de instalación están en [INSTALACION.md](INSTALACION.md).

## 5. Empresas y persistencia

`empresas()` en `private/app.php` define las empresas, sus logos, datos iniciales de emisor, directorios y módulos propios (`cursos` en OX3, `proformas` en MRM). Agregar una empresa consiste en declararla ahí; su base se crea con el mismo esquema al primer uso.

- Base principal: `private/gestion.sqlite`, con los usuarios compartidos, intentos de ingreso, asignaciones y los datos de OX3.
- Base de cada empresa adicional: `private/empresas/<clave>/gestion.sqlite`, con sus propios datos (MRM).
- Índice de IA: `private/ai-index.sqlite` por empresa, junto a su base; se puede eliminar y regenerar, y no forma parte de los respaldos.
- La base adicional adjunta la principal con `ATTACH DATABASE ... AS core` solo para leer usuarios y asignaciones.
- `GestionPDO` elimina las referencias `REFERENCES users(id)` al crear tablas en bases adicionales, porque SQLite no permite claves foráneas entre bases. Esas relaciones no tienen la misma garantía referencial que en la base principal.
- Los administradores acceden a todas las empresas; los demás usuarios, solo a las asignadas en `user_companies`.
- La empresa se determina por la sesión, comprobando los accesos permitidos. Los formularios incluyen la empresa para detectar cambios de contexto entre pestañas.
- Las tablas de módulos propios de una empresa (proformas, cursos) se crean en todas las bases, para que una empresa nunca lea las de otra a través de la base principal adjunta; el menú y las acciones solo aparecen donde el módulo está activo.

`openDb()` activa `foreign_keys` y fija `busy_timeout=5000`. Las tablas e índices se crean con `CREATE ... IF NOT EXISTS` y hay modificaciones aditivas con inspección de columnas y `ALTER TABLE`. No hay un sistema de migraciones versionadas.

### Tablas principales

| Área | Tablas |
| --- | --- |
| Identidad | `users`, `attempts`, `user_companies` |
| Documentos | `projects`, `folders`, `files` |
| Auditoría | `audit` |
| Órdenes de compra | `oc_orders`, `oc_suppliers`, `oc_settings` |
| Cotizaciones | `cot_quotes`, `cot_clients`, `cot_settings` |
| Proformas | `pf_invoices`, `pf_settings` (usa los clientes de `cot_clients`) |
| Contabilidad | `cc_centers`, `cc_rendiciones`, `cc_movs`, `cc_splits`, `cc_files`, `cc_settings` |
| Presupuestos | `ps_budgets`, `ps_lines` |
| Cursos | `cu_courses`, `cu_versions`, `cu_fixed`, `cu_settings`, `cu_quotes` |
| Avisos y tareas | `notifications`, `mail_outbox`, `sys_state` |

Un movimiento puede tener varios repartos en `cc_splits` y varios comprobantes en `cc_files`. Una rendición agrupa movimientos. Un presupuesto puede asociarse a un proyecto y a un centro de costo, y contiene partidas en `ps_lines`. Un curso guarda sus versiones en `cu_versions` y las cotizaciones emitidas desde cada versión en `cu_quotes`.

Los importes en pesos se guardan como enteros; las proformas en USD o EUR usan dos decimales. Las fechas de negocio usan `America/Santiago`; los registros de creación y actualización se guardan en UTC con `gmdate('c')`.

### Asistente semántico local

El módulo `private/ai/` compila un ejecutable Rust que la sesión PHP autenticada invoca por `proc_open`; no expone un puerto ni recibe solicitudes directas desde Internet. El proceso abre en solo lectura la SQLite de la empresa activa, extrae texto de TXT, CSV, PDF, DOCX, XLSX y PPTX, y mantiene embeddings en un índice independiente de esa empresa. Los datos se envían únicamente a Ollama en localhost para embeddings y generación. Se excluyen tablas de usuarios, autenticación, auditoría, notificaciones y configuración interna, además de columnas con secretos o credenciales.

La indexación crea fichas naturales para datos comerciales y financieros, además de fragmentos de documentos. La búsqueda combina FTS5/BM25 con vectores mediante Reciprocal Rank Fusion. Listas, conteos y totales de presupuestos, cotizaciones, órdenes de compra, movimientos y cursos permitidos usan consultas SQL fijas sobre la base activa, no SQL generado por el modelo. Las respuestas generativas limitan el contexto a 10.000 caracteres (`num_ctx=4096`, hasta 512 tokens) y limpian citas que no correspondan a fuentes mostradas.

Las propuestas de presupuesto se derivan de un presupuesto existente y solo se convierten en borrador tras la confirmación explícita de un administrador/editor; no crean partidas nuevas ni alteran la base original. El reporte de cobertura compara los registros actuales con los fragmentos, dimensiones de embeddings y entradas FTS5. Los cambios se detectan por hash local y solo requieren re-embeddings para registros modificados. Los roles de lectura pueden consultar; solo administrador/editor puede actualizar o verificar el índice. La aplicación registra la acción sin guardar la pregunta. PDF escaneados e imágenes quedan con metadatos, sin OCR. El índice contiene texto derivado de datos empresariales y debe recibir los mismos permisos restrictivos que la base; regenerarlo tras una restauración.

Compilación y modelos requeridos:

```sh
ollama pull nomic-embed-text
ollama pull qwen2.5:3b
cargo build --manifest-path private/ai/Cargo.toml --release
```

## 6. Módulos funcionales

| Módulo | Archivos | Funciones principales | Requisitos |
| --- | --- | --- | --- |
| Documentos | `app.php`, `view.php`, `office.php` | Proyectos, carpetas, categorías, búsqueda, carga, descarga y vista previa. | RF-01 |
| Cotizaciones | `cot.php`, `cot_view.php`, `intl.php` | Clientes, vigencia, descuentos, IVA, estados, hoja imprimible y CSV. | RF-02, RF-14 |
| Proformas (MRM) | `proforma.php`, `proforma_view.php`, `intl.php` | Servicios en español o inglés, en CLP, USD o EUR, con Incoterm y anticipo; creación desde una cotización. | RF-02 |
| Órdenes de compra | `oc.php`, `oc_view.php` | Proveedores, correlativo, estados, hoja imprimible y CSV. | RF-03, RF-14 |
| Contabilidad | `contable.php`, `contable_view.php` | Ingresos y gastos, reparto entre centros, comprobantes, rendiciones y CSV. | RF-04, RF-05, RF-13, RF-14 |
| Presupuestos | `presupuesto.php`, `presupuesto_view.php` | Partidas, aprobación y versiones, ejecución con semáforo, compromisos de OC y alertas. | RF-06 |
| Indicadores y avisos | `dash.php`, `dash_view.php`, `notify.php`, `cron.php` | Filtros, comparación de períodos, pendientes por rol, avisos y correo. | RF-07 |
| Empresas y usuarios | `app.php`, `view.php` | Selección de empresa, usuarios, roles y asignaciones. | RF-08, RF-09 |
| Cuenta y seguridad | `account.php`, `account_view.php`, `security.php`, `qr.php` | Contraseña, TOTP, códigos de recuperación, bitácora y respaldos. | RF-10 a RF-12 |
| Cursos (OX3) | `cursos.php`, `cursos_view.php`, `cursos_xlsx.php` | Ficha y malla, costos, prorrateo de costos fijos, veredicto de viabilidad, versiones, cotización y carga desde Excel. | RF-15, RF-16 |
| Asistente IA local | `ai.php`, `ai_view.php`, `ai/` | Indexación híbrida incremental, consultas deterministas y recuperación con Ollama por empresa. | — |

Estados definidos en código:

- Órdenes de compra: Borrador, Emitida, Aceptada, Recibida, Pagada y Anulada.
- Cotizaciones: Borrador, Enviada, Aceptada, Rechazada y Anulada. El vencimiento se evalúa por fecha.
- Proformas: Borrador, Emitida, Pagada y Anulada.
- Rendiciones: Borrador, Enviada, Aprobada y Rechazada.
- Presupuestos: Borrador, Por aprobar, Aprobado y Cerrado.
- Cursos: En diseño, Activo y Archivado; veredicto: Incompleto, No viable, Viable con ajustes y Viable.

Estas listas describen estados disponibles, no una garantía de que todas las transiciones sean válidas. Los controladores aplican permisos y restricciones adicionales.

En contabilidad, `CC_COUNTED` considera para resultados los movimientos sin rendición o con rendición aprobada. La exportación CSV genera una fila por movimiento y centro de costo: un movimiento repartido puede producir varias filas. Para sumar, usar el monto del centro y no el total del movimiento repetido.

## 7. Peticiones e interfaz

La aplicación usa parámetros GET para elegir vistas y recursos, y POST con un campo `action` para modificar datos. No hay una API REST.

```text
index.php?tab=dash
index.php?tab=cc_movs
index.php?tab=cc_rends
index.php?tab=ps
index.php?rend=123
index.php?download=123
index.php?cc_csv=1
```

Los identificadores son ilustrativos. Las rutas requieren sesión y los permisos correspondientes. `go()` construye redirecciones HTTP 303 con parámetros permitidos después de cada operación.

Los documentos se sirven a través de PHP desde el almacenamiento privado. Hay vista previa para PDF, imágenes, texto, CSV y formatos Office modernos; la interpretación Office es propia y no ejecuta contenido activo. Las hojas imprimibles (cotizaciones, proformas, órdenes, rendiciones, presupuestos y fichas de curso) se guardan como PDF con la impresión del navegador; cotizaciones y proformas se imprimen en español o inglés.

La plataforma es una PWA instalable: manifiesto e íconos, sin service worker ni JavaScript propio, de modo que mantiene la CSP estricta y requiere conexión.

## 8. Autenticación y seguridad implementada

- Roles: `admin`, `editor` y `viewer`. `$canEdit` habilita la edición a administradores y editores; cada módulo puede imponer condiciones de propietario o de estado.
- Instalación inicial con `setup_key` de al menos 32 caracteres; solo procede cuando no existen usuarios.
- Contraseñas de 12 a 72 caracteres, guardadas con `password_hash()`.
- Sesión con cookies `HttpOnly`, `SameSite=Strict` y `Secure` bajo HTTPS; cierre tras 30 minutos de inactividad; identificador regenerado al ingresar; las demás sesiones se invalidan al cambiar la contraseña.
- Token CSRF en todos los formularios y validación del contexto de empresa.
- Bloqueo tras 5 intentos fallidos por correo y por IP durante 15 minutos; segundo factor TOTP con códigos de recuperación de un solo uso.
- `mfa_roles` define los roles obligados a enrolarse en TOTP.
- `app.key` contiene la clave interna; `security.php` deriva subclaves y cifra secretos. Hay que conservarla al migrar o restaurar.
- Bitácora encadenada con HMAC y ancla local, verificada por las tareas periódicas. Detecta inconsistencias; no sustituye un registro externo independiente.
- Cabeceras CSP (`script-src 'none'`), `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store` y HSTS bajo HTTPS. La pantalla de ingreso amplía la CSP solo para Turnstile.
- Turnstile se activa únicamente cuando están configuradas ambas claves.

El detalle por categoría, la evidencia de las pruebas y las observaciones de mejora están en [OWASP.md](OWASP.md).

## 9. Configuración

La instalación paso a paso está en [INSTALACION.md](INSTALACION.md). Parámetros de `private/config.php`:

| Parámetros | Uso |
| --- | --- |
| `setup_key` | Autoriza la instalación inicial (32 caracteres o más). |
| `https_only` | Exige HTTPS redirigiendo al dominio de `app_url`. Usar `false` solo en una copia local. |
| `max_upload_mb`, `quota_mb` | Límite por archivo y cuota total de almacenamiento por empresa; la plantilla trae 20 y 1024 MB. |
| `turnstile_site_key`, `turnstile_secret_key` | Verificación del ingreso con Cloudflare (opcional). |
| `app_url` | Dirección pública: se usa en los enlaces de los correos y en la redirección a HTTPS. |
| `smtp_host`, `smtp_port`, `smtp_secure`, `smtp_user`, `smtp_pass` | Transporte SMTP. Con `smtp_host` vacío, los avisos quedan solo dentro de la plataforma. |
| `mail_from`, `mail_from_name` | Remitente de las notificaciones. |
| `mfa_roles` | Roles obligados a usar segundo factor (la plantilla: `admin` y `editor`). |
| `backup_key`, `backup_keep`, `backup_auto_hours` | Frase de cifrado (20 caracteres o más), cantidad de respaldos que se conservan e intervalo de los automáticos. |

La redirección a HTTPS usa el dominio declarado en `app_url`, de modo que cada instalación va a su propia dirección. Para una copia local se usa `https_only => false` y `app_url => 'http://127.0.0.1:8080/'`.

## 10. Tareas programadas y correo

`cron.php` solo se ejecuta por consola. Recorre las empresas con base existente, envía el recordatorio diario de rendiciones que llevan más de un día por aprobar, verifica la bitácora (y avisa a los administradores si la encuentra alterada), envía el correo pendiente y crea el respaldo automático cuando corresponde.

```sh
php private/cron.php            # tareas normales (cada hora)
php private/cron.php respaldo   # fuerza un respaldo ahora
php private/cron.php verificar  # verifica la bitácora de cada empresa y el último respaldo
```

`mail_outbox` conserva la cola, los intentos y los errores de envío. Sin cron, `afterResponse()` ejecuta las tareas al terminar las peticiones web, por lo que dependen del uso de la plataforma; con cron se procesan sin tráfico.

## 11. Respaldos y recuperación

Los archivos `.ox3bak` son un ZIP cifrado con XChaCha20-Poly1305 (libsodium secretstream) y clave derivada de `backup_key` con Argon2id. Incluyen las bases de todas las empresas, documentos, comprobantes, anclas de auditoría, `config.php` y `app.key`. Se crean con instantáneas SQLite, bloqueo para evitar respaldos simultáneos y retención según `backup_keep`, en `private/backups/`.

```sh
php private/respaldo.php verificar /ruta/respaldo.ox3bak
php private/respaldo.php restaurar /ruta/respaldo.ox3bak /ruta/recuperacion-vacia
php private/respaldo.php descifrar /ruta/respaldo.ox3bak /ruta/salida.zip
```

La herramienta pide la frase por teclado o la toma de `OX3_BACKUP_KEY`, funciona en cualquier computador con PHP 8.1 y las extensiones `sodium` y `zip`, y la restauración exige un destino nuevo o vacío. El procedimiento completo de restauración está en [INSTALACION.md](INSTALACION.md#restaurar-un-respaldo).

## 12. Pruebas y verificación

`tests/ejecutar.sh` revisa la sintaxis de todos los archivos PHP, reinicia la demostración, ejecuta 28 pruebas funcionales y de seguridad (`tests/funcionales.php`), escribe el informe en `tests/resultados.md` y falla si el servidor registra advertencias PHP. GitHub Actions lo ejecuta en PHP 8.1 y 8.3 en cada cambio a `main` y en cada pull request.

```sh
./tests/ejecutar.sh
```

Las pruebas comprueban el efecto real en las bases de la demo: separación entre empresas (incluido el acceso por número de documento), roles, CSRF, rendiciones, reparto contable, validación de cargas, XSS, bitácora, respaldos y bloqueo por intentos. La correspondencia con cada requisito está en la [sección 15.10](#1510-trazabilidad-y-plan-de-aceptación). Las pruebas manuales P-01 a P-18 del README completan la verificación de lo que depende de la interfaz.

Antes de desplegar una modificación en producción:

1. Ejecutar `./tests/ejecutar.sh` (o confirmar que GitHub Actions está en verde).
2. Crear y verificar un respaldo en el hosting.
3. Probar la operación modificada con los tres roles y sus casos de acceso denegado.
4. Revisar el registro de errores PHP y la cola de correo después del despliegue.

## 13. Control de versiones y puntos de atención

- `.gitignore` excluye configuración, claves, bases SQLite, documentos, respaldos y la copia de la demo. Publicar código y plantillas, nunca datos de operación.
- `.gitignore` no elimina un archivo ya versionado: comprobar `git ls-files -ci --exclude-standard` antes de publicar.
- La configuración de empresas y algunos datos de presentación (razón social, RUT, dominio en pies de página y correos) están en el código, no en `config.php`.
- El acoplamiento mediante variables globales y las modificaciones de esquema durante el arranque obligan a revisar los efectos entre módulos; las pruebas automatizadas reducen ese riesgo pero no lo eliminan.
- La separación por empresa combina bases distintas con usuarios comunes: toda consulta o descarga nueva debe probarse con un usuario de otra empresa (como PA-12).
- GitHub conserva el código, pero no es un respaldo de los datos operativos.

## 14. Referencias de implementación

- [Punto de entrada](public_html/index.php) y [configuración de ejemplo](private/config.example.php)
- [Inicialización, empresas y documentos](private/app.php)
- [Contabilidad](private/contable.php), [presupuestos](private/presupuesto.php) y [cursos](private/cursos.php)
- [Cotizaciones](private/cot.php), [proformas](private/proforma.php) y [órdenes de compra](private/oc.php)
- [Seguridad](private/security.php) y [notificaciones](private/notify.php)
- [Respaldos](private/backup.php), [herramienta de recuperación](private/respaldo.php) y [cron](private/cron.php)
- [Pruebas automatizadas](tests/funcionales.php) e [integración continua](.github/workflows/pruebas.yml)

## 15. Ingeniería de requerimientos

### 15.1. Propósito, fuentes y estado de la especificación

Esta sección establece la base de requisitos para mantener, validar y evolucionar la aplicación. Sigue la numeración de requisitos de la Solemne I (RF-01 a RF-16) y detalla cada uno a partir del código; no reemplaza la validación con los responsables del negocio.

Convenciones:

- **Observado:** existe evidencia en el código; no significa que el requisito haya superado una prueba de ejecución.
- **Propuesto:** objetivo o control recomendado, pendiente de aprobación e implementación o medición.
- **Pendiente de validación:** decisión de negocio que no puede resolverse únicamente leyendo el código.
- **P1:** esencial para integridad, acceso o continuidad. **P2:** necesario para la operación habitual. **P3:** mejora. Las prioridades son propuestas para revisión, no compromisos aprobados.

Los identificadores `OBJ`, `RF`, `RNF`, `RN`, `CU` y `PV` permiten vincular objetivos, requisitos funcionales, requisitos no funcionales, reglas, casos de uso y decisiones pendientes. Los criterios se comprueban en la demostración local con datos ficticios, con pruebas automatizadas (PA-xx) y manuales (P-xx).

### 15.2. Problema y objetivos de negocio

Problema inferido: centralizar documentos y operaciones de varias empresas, reducir la dispersión de información y relacionar los gastos con su aprobación, centro de costo y presupuesto. La magnitud del problema y los beneficios deben confirmarse con los usuarios.

| ID | Objetivo | Evidencia esperada para aceptación de negocio |
| --- | --- | --- |
| OBJ-01 | Mantener separados los datos operativos de cada empresa y compartir la administración de usuarios. | Un usuario asignado a una empresa no obtiene datos de otra al cambiar parámetros o identificadores. |
| OBJ-02 | Centralizar documentos y operaciones comerciales consultables. | Un usuario autorizado encuentra y descarga un documento de un proyecto y consulta sus órdenes o cotizaciones. |
| OBJ-03 | Controlar ingresos, gastos y rendiciones con trazabilidad. | Una rendición enviada se revisa y sus gastos afectan resultados únicamente conforme a su aprobación. |
| OBJ-04 | Comparar presupuesto y ejecución. | Un presupuesto vinculado a un centro permite explicar los importes ejecutados con sus movimientos de origen. |
| OBJ-05 | Preservar acceso seguro y capacidad de recuperación. | Se comprueban permisos, MFA, auditoría y restauración de un respaldo en un entorno separado. |
| OBJ-06 | Evaluar la viabilidad económica de cada curso antes de cotizarlo. | Un curso evaluado muestra costo, margen y veredicto, y su cotización queda vinculada a la versión evaluada. |

### 15.3. Interesados y actores

| Actor o interesado | Responsabilidad o necesidad | Acceso previsto |
| --- | --- | --- |
| Responsable del negocio | Aprobar alcance, prioridades, reglas y aceptación final. | No representa un rol técnico adicional. |
| Administrador | Gestionar usuarios, empresas asignadas, configuración y revisiones. | Rol `admin`; acceso a todas las empresas definidas. |
| Editor | Registrar documentos y operaciones, preparar rendiciones y presupuestos. | Rol `editor`; empresas asignadas y restricciones por operación. |
| Lector | Consultar información autorizada sin modificar operaciones de negocio. | Rol `viewer`; empresas asignadas. Puede gestionar las opciones permitidas de su propia cuenta. |
| Responsable de rendición | Preparar y corregir gastos enviados a revisión. | Función de negocio ejercida por un usuario con permisos de edición; no es un rol independiente. |
| Operador técnico | Configurar hosting, cron, claves y recuperación. | Acceso administrativo al entorno; no implica un nuevo rol web. |
| Servicio de correo | Transportar avisos de la cola. | Integración configurada con el servidor de correo. |
| Cloudflare Turnstile | Verificar el desafío del ingreso cuando está habilitado. | Integración externa opcional. |
| Programador de tareas | Invocar mantenimiento sin tráfico web. | Ejecución CLI de `cron.php`. |

La autorización se debe comprobar en el servidor. Ocultar un botón no constituye un control de acceso.

### 15.4. Alcance y límites

**Incluido en la base actual:** autenticación y MFA, acceso por empresa, usuarios, documentos, proyectos, carpetas, órdenes, cotizaciones, proformas bilingües y multimoneda, contabilidad de gestión, rendiciones, presupuestos, diseño y evaluación de cursos, indicadores, notificaciones, auditoría, respaldo/recuperación e instalación como PWA.

**No evidenciado como capacidad actual:** emisión tributaria electrónica ante el SII, conciliación bancaria automática, pagos bancarios, contabilidad formal de partida doble, firma electrónica, API pública, aplicación móvil nativa y sincronización con un ERP. Su incorporación requiere requisitos nuevos; no debe suponerse a partir del nombre «contabilidad».

**Restricciones:** ejecución PHP y SQLite, persistencia local privada, configuración de empresas en código y dependencia del hosting para TLS, correo y cron. El repositorio de código no almacena los datos operativos ni sustituye sus respaldos.

### 15.5. Catálogo de requisitos funcionales

La numeración es la de la **Solemne I** (RF-01 a RF-16, en el [README](README.md#requerimientos-y-código)). Cada requisito se detalla aquí en uno o más requisitos verificables (RF-xx.y), con su criterio de aceptación, la evidencia en el código y la prueba automatizada que lo comprueba (ver [tests/resultados.md](tests/resultados.md)). La correspondencia con la numeración de versiones anteriores de este documento está en la [sección 15.13](#1513-correspondencia-con-la-numeración-anterior).

Todos los requisitos tienen estado **Observado** (hay evidencia en el código). Los marcados con una prueba automatizada además se comprobaron en ejecución; el resto se verifica con las pruebas manuales P-01 a P-18 del README.

#### RF-01 — Gestionar proyectos, carpetas y documentos con categorías, búsqueda y vista previa · Incremento 2

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-01.1 | Organizar documentos mediante proyectos y carpetas. | Editor y administrador / P2 | Un documento ubicado en una carpeta aparece en esa ubicación y se puede recuperar con su identificador autorizado. | `app.php`, `projects`, `folders`, `files`. | PA-21 |
| RF-01.2 | Cargar documentos aplicando validación de formato, tamaño y cuota, y servir descargas mediante la aplicación. | Usuarios según operación / P1 | Un archivo permitido dentro del límite se guarda; uno inválido o superior al límite se rechaza con un mensaje; sin sesión no se descarga. | Carga y descarga en `app.php`. | PA-05, PA-20, PA-21 |
| RF-01.3 | Ofrecer vista previa para los formatos soportados y descarga cuando no hay vista compatible. | Todos / P2 | PDF e imágenes se visualizan; un documento Office de prueba se interpreta sin ejecutar contenido activo. | `previewKind()`, `office.php`, `view.php`. | — |

#### RF-02 — Emitir cotizaciones con correlativo por empresa, estado, vencimiento e impresión · Incremento 2

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-02.1 | Crear y gestionar cotizaciones con cliente, vigencia, importes, estado y hoja imprimible. | Editor y administrador / P2 | Una cotización enviada con fecha de vencimiento anterior al día actual se identifica como vencida. | `cot.php`, `cotVencida()`. | — |
| RF-02.2 | Emitir proformas en español o inglés y en CLP, USD o EUR, con correlativo, estado, Incoterm y anticipo, o a partir de una cotización. Incorporado después de la Solemne I; solo en MRM. | Editor y administrador / P2 | Una proforma en inglés y USD imprime los textos en inglés y los montos con dos decimales; crearla desde una cotización copia cliente y partidas. | `proforma.php`, `proforma_view.php`, `intl.php`. | — |

#### RF-03 — Emitir órdenes de compra con correlativo por empresa, estados e impresión · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-03.1 | Crear y gestionar órdenes de compra con proveedor, numeración, importes, estado y hoja imprimible. | Editor y administrador / P2 | Una orden guardada conserva sus partidas y totales, y puede consultarse e imprimirse. | `oc.php`, `oc_view.php`. | — |

#### RF-04 — Registrar ingresos y gastos con comprobante y reparto entre centros de costo · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-04.1 | Registrar ingresos y gastos y distribuir su importe entre centros de costo. | Editor y administrador / P1 | La suma de las distribuciones coincide con el importe; datos inválidos no dejan un movimiento parcialmente actualizado. | `ccValidateMov()`, `ccSplitsFromPost()`, `ccPost()`. | PA-18, PA-19 |
| RF-04.2 | Adjuntar y consultar comprobantes de movimientos aplicando restricciones de edición. | Usuarios según operación / P1 | No se agrega ni retira un comprobante de una rendición enviada o aprobada sin cambiar antes su estado mediante una operación autorizada. | `ccSaveFiles()`, acciones de comprobantes. | — |

#### RF-05 — Rendir fondos con flujo de envío, aprobación o rechazo con motivo · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-05.1 | Crear, corregir y enviar rendiciones con al menos un gasto. | Editor propietario y administrador / P1 | Una rendición vacía no se envía; una enviada bloquea la modificación de sus gastos. | `ccRendEditable()`, `cc_rend_send`. | — |
| RF-05.2 | Permitir al administrador aprobar, rechazar con motivo o reabrir rendiciones. | Administrador / P1 | Solo se revisa una rendición enviada; un rechazo sin motivo falla; la aprobación habilita sus gastos en resultados. | `cc_rend_review`, `cc_rend_reopen`, `CC_COUNTED`. | PA-15, PA-16, PA-17 |

#### RF-06 — Elaborar presupuestos por curso u operación, aprobarlos y controlar su ejecución con alertas · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-06.1 | Crear presupuestos con partidas, periodo y asociación a proyecto o centro. | Editor y administrador / P1 | Se rechaza un periodo invertido; un borrador válido conserva sus partidas; no se envía sin partida de gasto. | `ps_save`, `ps_send`. | — |
| RF-06.2 | Aprobar, devolver, reabrir y cerrar presupuestos conservando la referencia de la primera aprobación. | Administrador / P1 | Reabrir un aprobado incrementa la versión; una nueva aprobación mantiene los totales originales de comparación; solo se cierra un aprobado. | `ps_review`, `ps_reopen`, `ps_close`. | — |
| RF-06.3 | Calcular la ejecución de cada presupuesto aprobado frente a los movimientos y órdenes de compra vinculados, con semáforo y alerta según el umbral definido. | Todos / P1 | Un conjunto conocido de movimientos produce los importes esperados para el centro y período, respetando el estado de las rendiciones; superar el umbral (80 % por defecto) cambia el nivel de alerta. | `psExec()`, `psCheckAlerts()`. | — |

#### RF-07 — Consultar indicadores, pendientes por rol y recibir avisos por correo · Incremento 2

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-07.1 | Consultar indicadores de ingresos, costos y resultado con filtros por centro y período, y los pendientes de cada rol. | Todos / P2 | Filtrar por centro o período cambia ingresos, costos y resultado según los movimientos que cuentan; cada rol ve solo sus pendientes. | `dash.php`, `dash_view.php`. | PA-22 |
| RF-07.2 | Generar avisos internos y procesar correos según configuración y preferencias aplicables. | Sistema / P2 | Un evento de revisión genera el aviso correspondiente; un fallo de transporte queda registrado en la cola para su tratamiento. | `notify()`, `wfEvent()`, `mailFlush()`. | — |
| RF-07.3 | Ejecutar tareas periódicas mediante CLI y limitar el acceso web a las herramientas de consola. | Operador / P2 | Cron procesa las empresas existentes; una petición HTTP a las herramientas CLI no ejecuta la operación. | `cron.php`, `respaldo.php`. | PA-24 |

#### RF-08 — Elegir empresa al ingresar y operar solo en las autorizadas · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-08.1 | Seleccionar la empresa únicamente entre las autorizadas y utilizar su almacenamiento. | Todos / P1 | Un cambio de `emp` no autorizado no muestra ni modifica datos de la empresa solicitada. | `userEmpresas()`, `dataDir()`, selección de empresa. | PA-07, PA-09 a PA-12 |

#### RF-09 — Administrar usuarios, roles y acceso a cada empresa · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-09.1 | Administrar usuarios y asignarles acceso a empresas conforme al rol administrador. | Administrador / P1 | Un administrador asigna una empresa; un editor que envía la misma operación directamente no modifica permisos. | `app.php`, `user_companies`. | PA-08, PA-13, PA-14 |

#### RF-10 — Ingresar con contraseña y verificación en dos pasos · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-10.1 | Permitir crear el administrador inicial solo cuando no existen usuarios y se presenta la clave de instalación válida. | Operador / P1 | Una clave incorrecta no crea usuarios; tras la instalación no se puede repetir el alta inicial. | `app.php`, acción `setup`. | — |
| RF-10.2 | Autenticar usuarios activos y terminar el acceso ante sesión expirada o credenciales inválidas. | Todos / P1 | Credenciales correctas permiten ingresar; credenciales incorrectas o usuario inactivo no conceden acceso. | `app.php`, autenticación y sesión. | PA-02 a PA-04, PA-28 |
| RF-10.3 | Permitir enrolamiento TOTP y uso de códigos de recuperación, aplicando la obligatoriedad por rol. | Todos / P1 | Un rol obligado sin MFA no opera módulos antes de enrolarse; un código de recuperación usado no se acepta de nuevo. | `security.php`, `account.php`. | — |

#### RF-11 — Registrar las acciones en una bitácora y verificar su integridad · Incremento 2

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-11.1 | Registrar eventos auditables y verificar la integridad de la bitácora. | Sistema y administrador / P1 | Una alteración controlada en una copia de prueba es detectada por `auditVerify()`. | `security.php`, `dailyTasks()`. | PA-17, PA-24, PA-25 |

#### RF-12 — Crear, verificar y restaurar respaldos cifrados · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-12.1 | Crear respaldos cifrados de las empresas y verificar y restaurar su contenido. | Administrador y operador / P1 | Un respaldo válido se restaura en un directorio vacío; clave incorrecta o respaldo truncado impiden la recuperación válida. | `backup.php`, `respaldo.php`. | PA-26 |

#### RF-13 — Administrar centros de costo sin perder su historial · Incremento MVP

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-13.1 | Administrar centros de costo y conservar sus referencias cuando están en uso. | Administrador / P1 | No se elimina un centro referenciado por movimientos, rendiciones o presupuestos; se puede desactivar. | Acciones `cc_center_*`. | PA-18 |

#### RF-14 — Exportar listados a CSV · Incremento 3

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-14.1 | Consultar y exportar movimientos con filtros y distribución por centro. | Todos / P2 | Un movimiento de 10000 repartido en 6000 y 4000 genera dos filas CSV cuyo monto de centro suma 10000. | `ccMovFilter()`, `ccGetRequests()`. | — |

#### RF-15 — Diseñar y evaluar económicamente cursos y cotizarlos desde la evaluación · Incremento 3

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-15.1 | Diseñar cursos (ficha, malla y costos directos), prorratear los costos fijos de la empresa, evaluar su viabilidad con un veredicto, conservar sus versiones y cotizarlos desde la evaluación. Solo en OX3. | Editor y administrador / P2 | Cambiar los participantes recalcula costo, margen y veredicto; cotizar crea una cotización vinculada a la versión del curso. | `cursos.php`, `cursos_view.php`, tablas `cu_*`. | — |

#### RF-16 — Cargar cursos desde una planilla Excel con revisión de errores · Incremento 3

| ID | Requisito verificable | Actor / prioridad | Criterio de aceptación | Evidencia | Prueba |
| --- | --- | --- | --- | --- | --- |
| RF-16.1 | Cargar cursos desde una plantilla Excel con vista previa, revisión de errores por fila y confirmación antes de guardar. | Editor y administrador / P3 | Una planilla con errores muestra la revisión y no guarda nada hasta confirmar; cancelar no guarda; se aceptan hasta 100 cursos por archivo. | `cursos_xlsx.php`. | — |

### 15.6. Reglas de negocio

| ID | Regla observada | Requisitos relacionados |
| --- | --- | --- |
| RN-01 | El administrador accede a todas las empresas; los demás usuarios solo a las asignadas. | RF-08, RF-09 |
| RN-02 | Editar requiere rol administrador o editor, además de las restricciones particulares de cada operación. | RF-01 a RF-06, RF-13 a RF-16 |
| RN-03 | Una rendición es editable en Borrador o Rechazada por su propietario con permiso de edición o por un administrador. | RF-04.2, RF-05.1 |
| RN-04 | Enviar una rendición requiere al menos un gasto; no se observa obligatoriedad general de adjuntar un comprobante por cada gasto. | RF-05.1, PV-02 |
| RN-05 | Solo el administrador revisa rendiciones enviadas; rechazar exige motivo. Puede reabrirlas a Borrador. | RF-05.2 |
| RN-06 | Los movimientos sin rendición y los de rendiciones aprobadas cuentan en resultados; los demás no. Reabrir una aprobada cambia esa inclusión. | RF-05.2, RF-06.3, RF-07.1 |
| RN-07 | No se elimina un centro con referencias; se desactiva para conservar su historial. | RF-13.1 |
| RN-08 | El CSV tiene granularidad movimiento-centro; repetir el total del movimiento no convierte cada fila en un movimiento independiente. | RF-14.1 |
| RN-09 | Los presupuestos se editan en Borrador. Enviarlos requiere al menos una partida de gasto. | RF-06.1 |
| RN-10 | El administrador puede aprobar un presupuesto desde Borrador o Por aprobar. Devolver uno Por aprobar requiere motivo y lo deja en Borrador. | RF-06.2 |
| RN-11 | Reabrir un presupuesto Aprobado o Cerrado incrementa su versión; se conservan los totales de la primera aprobación, no una copia completa de cada versión. | RF-06.2 |
| RN-12 | Eliminar un presupuesto no modifica los movimientos contables. El editor propietario solo puede eliminarlo si es borrador y nunca fue aprobado. | RF-06.1, RF-06.2 |
| RN-13 | Las tasas y categorías configurables no equivalen a actualización tributaria automática. Su vigencia debe ser revisada por el responsable del negocio. | RF-04.1, RF-06.1, PV-06 |

### 15.7. Requisitos no funcionales y restricciones de calidad

| ID | Atributo / prioridad | Requisito y medida de aceptación | Estado / evidencia |
| --- | --- | --- | --- |
| RNF-01 | Confidencialidad / P1 | Servir documentos solo tras los controles de acceso; impedir acceso HTTP directo a configuración, claves y bases. Probar rutas directas y solicitudes sin sesión. | Observado en diseño; comprobar además la configuración real del servidor. |
| RNF-02 | Seguridad de sesión / P1 | Usar cookies protegidas, regenerar sesión al ingresar y caducar tras más de 1800 segundos de inactividad. Verificar cabeceras y expiración. | Observado: `app.php`. |
| RNF-03 | Protección de modificaciones / P1 | Rechazar formularios sin CSRF válido o con contexto de empresa discordante, sin persistir cambios. | Observado: `app.php`, `csrf()`. |
| RNF-04 | Integridad contable / P1 | Guardar movimiento y distribuciones en una transacción; ante fallo SQL revertir ambas modificaciones. La carga de adjuntos posterior debe informar fallos sin ocultar que el movimiento fue guardado. | Observado: `ccPost()`. |
| RNF-05 | Recuperabilidad / P1 | Un respaldo de prueba debe recuperar bases, documentos y claves compatibles, y superar comprobaciones de integridad. | Observado: herramientas disponibles; recuperación operativa no probada. |
| RNF-06 | Rendimiento / P2 | Establecer un límite de latencia percentil 95 para consultas y guardados con volumen y concurrencia definidos; ejecutar ensayo reproducible. No fijar un umbral sin acordar la carga. | Propuesto; depende de PV-04. |
| RNF-07 | Disponibilidad / P1 | Definir ventana de servicio, porcentaje de disponibilidad, RPO y RTO; validar mediante monitoreo y simulacro de recuperación. El intervalo de respaldo por sí solo no garantiza un RPO. | Propuesto; depende de PV-03. |
| RNF-08 | Usabilidad y accesibilidad / P2 | Completar ingreso, carga y rendición con teclado; comprobar etiquetas, foco, errores y contraste con el estándar que se acuerde. | Propuesto; no hay auditoría de accesibilidad ejecutada. |
| RNF-09 | Compatibilidad / P2 | Validar las operaciones principales y la impresión en los navegadores y versiones PHP aprobados para soporte. | Propuesto; matriz pendiente en PV-05. |
| RNF-10 | Mantenibilidad / P2 | Todo cambio de una regla debe actualizar su requisito y prueba asociada; mantener secretos y datos fuera del repositorio. | Propuesto como proceso; exclusiones Git observadas. |
| RNF-11 | Observabilidad / P2 | Registrar fallos técnicos en el servidor sin mostrarlos íntegramente al usuario; permitir revisar errores de correo y de respaldos. | Observado: manejador de excepciones, `mail_outbox`, estado de respaldos. |
| RNF-12 | Privacidad y retención / P1 | Establecer responsables, plazos de conservación y eliminación de documentos, auditoría y respaldos; comprobar la aplicación de la política aprobada. | Propuesto; la retención configurable de respaldos no cubre todos los datos. |

### 15.8. Casos de uso críticos

#### CU-01 — Ingresar y seleccionar empresa

**Actor:** usuario activo. **Precondición:** instalación completada y acceso asignado. **Requisitos:** RF-08 a RF-10.

1. El usuario introduce sus credenciales.
2. El sistema valida credenciales y aplica el segundo factor cuando corresponde.
3. El usuario selecciona una empresa autorizada, o el sistema utiliza su única empresa disponible.
4. El sistema presenta la información del contexto elegido.

**Alternativas:** credenciales inválidas, bloqueo por intentos, MFA pendiente o empresa no autorizada impiden completar el acceso operativo. **Postcondición:** la sesión identifica al usuario y la empresa permitida sin habilitar otras empresas por parámetros manipulados.

#### CU-02 — Rendir gastos y resolver su revisión

**Actores:** editor propietario y administrador. **Precondición:** empresa seleccionada y usuario autorizado. **Requisitos:** RF-04, RF-05, RF-07.2, RF-11, RF-14.

1. El editor crea la rendición con motivo, responsable, fecha y fondo.
2. Registra gastos, distribuciones y, cuando corresponda, comprobantes.
3. Envía la rendición; el sistema exige al menos un gasto y bloquea la edición.
4. El administrador revisa y aprueba o rechaza con motivo.
5. El sistema registra la decisión y actualiza avisos y tratamiento de los gastos en resultados.

**Alternativas:** sin gastos no se envía; sin motivo no se rechaza; un rechazo permite corregir y reenviar. **Postcondición:** la rendición conserva su estado de revisión y sus gastos cuentan en resultados únicamente si está aprobada. La reapertura administrativa constituye una operación explícita adicional.

#### CU-03 — Aprobar y controlar un presupuesto

**Actores:** editor y administrador. **Precondición:** empresa seleccionada. **Requisitos:** RF-06, RF-07.1.

1. El editor registra un borrador con partidas y vinculación a centro o proyecto.
2. Envía a aprobación cuando existe al menos una partida de gasto.
3. El administrador aprueba o devuelve con motivo; también puede aprobar directamente un borrador válido.
4. El sistema compara la planificación con los movimientos aplicables al centro y periodo.
5. El administrador puede cerrar el presupuesto o reabrirlo para reformulación.

**Alternativa:** reabrir un aprobado o cerrado incrementa su versión y mantiene los totales originales como referencia. **Postcondición:** el presupuesto presenta estado, versión y ejecución coherentes, sin implicar un historial completo de todas sus versiones.

#### CU-04 — Recuperar la operación desde un respaldo

**Actor:** operador técnico. **Precondición:** respaldo disponible, frase de recuperación y entorno PHP compatible. **Requisitos:** RF-12, RNF-05.

1. El operador verifica el respaldo.
2. Restaura su contenido en un directorio nuevo o vacío.
3. Comprueba bases, documentos y disponibilidad de claves.
4. En una intervención planificada, detiene escrituras y sustituye los datos operativos.
5. Comprueba ingreso, MFA, acceso por empresa y documentos antes de reabrir el servicio.

**Alternativas:** clave incorrecta, archivo incompleto o destino no vacío detienen la recuperación correspondiente. **Postcondición:** datos recuperados y comprobados. Los pasos de puesta en servicio son un procedimiento operativo propuesto, no una restauración automática realizada por la interfaz web.

### 15.9. Datos, interfaces y dependencias

| Elemento | Requisito de tratamiento | Relación |
| --- | --- | --- |
| Identidad y credenciales | Compartir usuarios entre empresas; proteger contraseñas, secretos MFA y códigos de recuperación. | RF-08 a RF-10, RNF-01 |
| Documentos y comprobantes | Conservar asociación entre registro y archivo físico, tamaño, nombre, propietario y empresa. | RF-01.1, RF-01.2, RF-04.2 |
| Importes y distribuciones | Usar importes enteros en pesos donde lo define el modelo; verificar sumas y redondeos con ejemplos acordados. | RF-04.1, RF-06.3, RF-14.1 |
| Estados y revisiones | Conservar estado, responsable de revisión y fechas donde lo contempla el esquema. | RF-05.2, RF-06.2 |
| Correo | Configurar transporte y credenciales fuera de Git; el envío depende del proveedor y de la ejecución de tareas. | RF-07.2, RF-07.3 |
| Turnstile | Validar con el servicio externo cuando están configuradas ambas claves; comprobar el tratamiento de indisponibilidad. | RF-10.2, RNF-09 |
| Respaldo | Conservar datos y claves compatibles; proteger también las copias descifradas y la frase de recuperación. | RF-12.1, RNF-05 |

Los valores de volumen, retención y concurrencia siguen pendientes; no se han deducido capacidades máximas a partir del tamaño actual del repositorio.

### 15.10. Trazabilidad y plan de aceptación

| Objetivo | Requisitos | Casos o comprobaciones mínimas | Pruebas automatizadas |
| --- | --- | --- | --- |
| OBJ-01 | RF-08, RF-09; RNF-01, RNF-03 | CU-01; intentos de cambio de empresa por URL, POST y descarga con identificadores de otra empresa. | PA-07 a PA-14, PA-23 |
| OBJ-02 | RF-01 a RF-03 | Crear proyecto/carpeta, cargar y recuperar archivo; rechazar formato o tamaño inválido; imprimir orden, cotización y proforma. | PA-05, PA-20, PA-21, PA-27 |
| OBJ-03 | RF-04, RF-05, RF-11, RF-13, RF-14; RNF-04 | CU-02; rechazo y reenvío, edición prohibida, reparto y conciliación del CSV, intento de eliminación de centro usado. | PA-15 a PA-19 |
| OBJ-04 | RF-06, RF-07.1 | CU-03; período inválido, versión reabierta, totales originales y ejecución contra movimientos conocidos. | PA-22 (recorrido) |
| OBJ-05 | RF-07.2, RF-07.3, RF-10 a RF-12; RNF-02, RNF-05, RNF-07 | CU-04; clave inválida, MFA, expiración, respaldo truncado, error de correo y ejecución de cron. | PA-01 a PA-04, PA-06, PA-24 a PA-26, PA-28 |
| OBJ-06 | RF-15, RF-16 | Evaluar un curso, cambiar sus participantes, cotizarlo y cargar una planilla con errores. | — (prueba manual P-17) |

Para cada prueba se registra: identificador del requisito, versión del código, entorno, rol, empresa, datos ficticios, pasos, resultado esperado, resultado obtenido y evidencia. Las pruebas automatizadas lo hacen en [tests/resultados.md](tests/resultados.md) en cada ejecución; las manuales (P-01 a P-18 del README) se registran al aplicarlas.

**Estado al 08-12-2026:** las 28 pruebas automatizadas aprobadas en PHP 8.1 y 8.3. Quedan sin prueba automatizada RF-01.3, RF-02, RF-03, RF-04.2, RF-05.1, RF-06, RF-07.2, RF-10.1, RF-10.3, RF-14 a RF-16, que se verifican con las pruebas manuales.

Criterio de cierre: todos los requisitos P1 deben contar con aceptación comprobada; los defectos que permitan acceso indebido, pérdida de datos o importes incorrectos impiden aceptar la entrega. Las excepciones P2/P3 se documentan y aprueba el responsable del negocio.

### 15.11. Decisiones pendientes y riesgos

| ID | Decisión pendiente | Responsable sugerido | Impacto |
| --- | --- | --- | --- |
| PV-01 | Confirmar si quien prepara una operación puede aprobarla con rol administrador o si se requiere separación de funciones. | Responsable del negocio | RF-05.2 y RF-06.2 no deben interpretarse como control de doble intervención independiente. Ver observación O-03 en [OWASP.md](OWASP.md). |
| PV-02 | Definir cuándo un gasto exige comprobante, qué excepciones existen y quién las autoriza. | Responsable contable | Completar reglas de envío de rendiciones y evidencia documental. |
| PV-03 | Acordar disponibilidad, frecuencia de copias externas, RPO y RTO. | Negocio y operador | Dimensionar continuidad y simulacros de recuperación. |
| PV-04 | Acordar número de usuarios concurrentes, documentos, movimientos y tiempos de respuesta. | Negocio y equipo técnico | Evaluar SQLite, almacenamiento y rendimiento con carga representativa. |
| PV-05 | Acordar navegadores, dispositivos, versiones PHP y objetivo de accesibilidad. | Usuarios y equipo técnico | Delimitar pruebas de compatibilidad y usabilidad. |
| PV-06 | Confirmar tasas, redondeos, periodos, clasificación contable y alcance tributario esperado. | Responsable contable | Evitar tratar parámetros actuales como reglas fiscales universales. |
| PV-07 | Aprobar plazos de conservación, eliminación y acceso a datos personales y documentos. | Responsable de datos y negocio | Completar RNF-12 y procedimientos operativos. |
| PV-08 | Decidir si se exige historial íntegro de versiones presupuestarias y una auditoría externa. | Negocio y equipo técnico | La versión numérica y el ancla local no satisfacen por sí solas esos objetivos adicionales. |

Riesgos derivados: indisponibilidad de servicios externos, permisos incorrectos del hosting, falta de copias fuera del servidor y cambios de esquema sin ensayos de recuperación. Su tratamiento se vincula a los requisitos de mantenibilidad, compatibilidad y continuidad; no se presupone que hayan ocurrido incidentes.

### 15.12. Gestión de cambios y validación de requisitos

1. Registrar cada solicitud con motivo, actor afectado y objetivo de negocio.
2. Vincularla a los identificadores existentes o crear uno nuevo, sin reutilizar identificadores retirados.
3. Analizar impacto en permisos, empresas, datos, estados, informes, respaldos y compatibilidad.
4. Acordar prioridad, criterio de aceptación y decisiones pendientes antes de comprometer la entrega.
5. Implementar y verificar en un entorno separado; conservar evidencias y actualizar trazabilidad.
6. Obtener la aceptación del responsable del negocio y registrar versión, fecha y excepciones.

**Estado de esta sección:** especificación alineada con la Solemne I y verificada con pruebas automatizadas y manuales sobre la demostración. Las decisiones PV-01 a PV-08 siguen pendientes de validación con los responsables del negocio.

### 15.13. Correspondencia con la numeración anterior

Hasta el 24-10-2026 este documento numeraba los requisitos de RF-01 a RF-23 según el orden del código. Desde esta revisión se usa la numeración de la Solemne I:

| Anterior | Actual | | Anterior | Actual |
| --- | --- | --- | --- | --- |
| RF-01 | RF-10.1 | | RF-13 | RF-04.2 |
| RF-02 | RF-10.2 | | RF-14 | RF-05.1 |
| RF-03 | RF-10.3 | | RF-15 | RF-05.2 |
| RF-04 | RF-09.1 | | RF-16 | RF-14.1 |
| RF-05 | RF-08.1 | | RF-17 | RF-06.1 |
| RF-06 | RF-01.1 | | RF-18 | RF-06.2 |
| RF-07 | RF-01.2 | | RF-19 | RF-06.3 y RF-07.1 |
| RF-08 | RF-01.3 | | RF-20 | RF-07.2 |
| RF-09 | RF-03.1 | | RF-21 | RF-11.1 |
| RF-10 | RF-02.1 | | RF-22 | RF-12.1 |
| RF-11 | RF-13.1 | | RF-23 | RF-07.3 |
| RF-12 | RF-04.1 | |  | |

RF-02.2 (proformas), RF-15.1 y RF-16.1 (cursos) no tenían equivalente en la numeración anterior.
