# Revisión OWASP Top 10 — OX3 Gestión

Revisión de seguridad de la plataforma frente al **OWASP Top 10:2025**, con una columna de equivalencia al Top 10:2021 para quien use esa edición como referencia. Para cada categoría se indica qué controles tiene el código, con qué prueba automatizada se comprobaron y qué queda pendiente.

| | |
| --- | --- |
| **Fecha** | 8 de diciembre de 2026 |
| **Alcance** | Código de este repositorio (`private/`, `public_html/`), ejecutado como la [demostración local](README.md#demostración) con datos ficticios. |
| **Método** | Revisión del código fuente y pruebas automatizadas de caja negra y gris (`tests/funcionales.php`), que se ejecutan en cada cambio con GitHub Actions. |
| **Fuera del alcance** | Configuración del servidor de producción (Hostinger, TLS, cron, correo), pruebas de penetración externas y análisis estático con herramientas comerciales. |
| **Resultado** | Sin hallazgos de severidad alta. 28 de 28 pruebas aprobadas ([resultados](tests/resultados.md)). Se registran 7 observaciones de mejora (sección [Observaciones](#observaciones-y-plan-de-mejora)). |

> [!NOTE]
> Esta revisión la hace el propio autor. No reemplaza una auditoría independiente: es evidencia verificable y repetible de los controles implementados, para la evaluación del proyecto de título.

## Resumen

| 2025 | Categoría | 2021 | Estado | Pruebas |
| --- | --- | --- | :---: | --- |
| A01 | Control de acceso roto (incluye SSRF) | A01, A10 | ✅ Cubierto | PA-05 a PA-17 |
| A02 | Configuración de seguridad incorrecta | A05 | ✅ Cubierto, con observaciones | PA-01, PA-23 |
| A03 | Fallas en la cadena de suministro de software | A06 | ✅ Cubierto, con observaciones | CI (sintaxis en PHP 8.1 y 8.3) |
| A04 | Fallas criptográficas | A02 | ✅ Cubierto | PA-26 |
| A05 | Inyección (SQL, XSS, CSV) | A03 | ✅ Cubierto | PA-27 |
| A06 | Diseño inseguro | A04 | 🟡 Cubierto, con observaciones | PA-15 a PA-20 |
| A07 | Fallas de autenticación | A07 | ✅ Cubierto, con observaciones | PA-02 a PA-04, PA-28 |
| A08 | Fallas de integridad de software o datos | A08 | ✅ Cubierto | PA-25, PA-26 |
| A09 | Fallas de registro y alertas de seguridad | A09 | 🟡 Parcial | PA-24, PA-25, PA-33 |
| A10 | Manejo incorrecto de condiciones excepcionales | — (nueva) | ✅ Cubierto | PA-06, PA-19, PA-20 |

## A01:2025 — Control de acceso roto

Es el riesgo central de una plataforma **multiempresa**: que un usuario de una empresa vea o modifique los datos de la otra.

**Controles implementados**

- **Una base de datos por empresa.** OX3 y MRM tienen bases SQLite, carpetas de documentos, correlativos y bitácoras separadas. Solo se abre la base de la empresa activa (`dataDir()`, `openDb()` en `private/app.php`).
- **Empresa autorizada en el servidor.** La empresa se elige entre las asignadas al usuario en `user_companies` (`userEmpresas()`); los administradores ven todas. Un valor de `emp` no autorizado se ignora.
- **Contexto protegido entre pestañas.** Cada formulario lleva la empresa en que se abrió; si no coincide con la sesión, la operación se descarta sin guardar.
- **Permisos por rol en cada acción.** Cada acción POST exige `$canEdit` (administrador o editor) o `$isAdmin`. La interfaz oculta botones, pero la autorización no depende de eso.
- **Reglas por estado y propietario.** Un gasto de una rendición enviada o aprobada no se modifica; solo el administrador aprueba o rechaza rendiciones y presupuestos.
- **Documentos servidos por PHP.** Los archivos se guardan fuera de la raíz web con nombre aleatorio (`bin2hex(random_bytes(24))`) y solo se descargan con sesión y empresa válidas.
- **Protección CSRF** con token por sesión, comparado con `hash_equals()`, en todos los formularios.
- **SSRF:** la plataforma no pide direcciones al usuario para conectarse a ellas. Las únicas conexiones salientes van a Cloudflare Turnstile (dirección fija) y al servidor SMTP definido en `config.php`.

**Evidencia (pruebas automatizadas)**

| Prueba | Qué comprueba |
| --- | --- |
| PA-05 | Sin sesión no se descarga ningún documento. |
| PA-06 | Un POST sin token CSRF responde 403 y no guarda nada. |
| PA-07 | Un formulario abierto en MRM no se guarda si la sesión está en OX3. |
| PA-09 a PA-11 | Un usuario asignado solo a MRM no ve OX3, no puede elegirla enviando el formulario a mano ni con `?emp=ox3`. |
| PA-12 | **IDOR:** pidiendo documentos por número (`?download=1…n`) desde MRM, ningún archivo entregado coincide (por SHA-256) con un archivo de OX3. |
| PA-13, PA-14 | El lector no crea proyectos; ni el lector ni el editor crean usuarios. |
| PA-15 | El editor no puede aprobar una rendición. |

## A02:2025 — Configuración de seguridad incorrecta

**Controles implementados**

- **Cabeceras en todas las respuestas:** `Content-Security-Policy` con `script-src 'none'` (la plataforma no usa JavaScript propio), `frame-ancestors 'none'`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store`, y `Strict-Transport-Security` bajo HTTPS.
- **Código y datos fuera de la raíz web.** `app.php` se niega a ejecutarse si detecta `private/` dentro de `DOCUMENT_ROOT`. `private/.htaccess` deniega todo y `public_html/.htaccess` bloquea los archivos que empiezan con punto y el listado de directorios.
- **Errores sin detalle al usuario:** `display_errors=0`; las excepciones se registran con `error_log()` y el usuario ve un mensaje genérico.
- **HTTPS obligatorio** en producción (`https_only`), con redirección según `app_url`.
- **Secretos fuera del repositorio:** `config.php`, `app.key`, bases, documentos y respaldos están en `.gitignore`.
- **Permisos restrictivos:** `umask(0077)`; archivos de claves y anclas con `chmod 600`.

**Evidencia:** PA-01 (cabeceras), PA-23 (configuración, claves, bases, ancla de auditoría y respaldos no son accesibles por la web).

**Observaciones:** O-01 (cabeceras complementarias).

## A03:2025 — Fallas en la cadena de suministro de software

**Controles implementados**

- **Cero dependencias de terceros:** sin Composer, sin npm y sin compilación de frontend. El código ejecutado es solo el de este repositorio más PHP y sus extensiones estándar (PDO SQLite, sodium, zip, fileinfo, dom).
- El único recurso externo es el script de Cloudflare Turnstile en la pantalla de ingreso, solo si se configura, y la CSP de esa pantalla lo limita a `challenges.cloudflare.com`.
- **Mitigación documentada** en `public_html/.user.ini` ante CVE de PHP que afectan la barra de progreso de cargas.
- **Integración continua:** cada cambio se revisa en PHP 8.1 (mínimo soportado) y 8.3 (recomendado) antes de integrarse.

**Observaciones:** O-02 (fijar las acciones de GitHub por SHA y registrar la versión de PHP del hosting).

## A04:2025 — Fallas criptográficas

**Controles implementados**

- **Contraseñas** con `password_hash()` (bcrypt), largo de 12 a 72 caracteres.
- **Secreto TOTP cifrado** con `sodium_crypto_secretbox` (XSalsa20-Poly1305) y una subclave derivada de `app.key` (`subKey()` en `private/security.php`).
- **Códigos de recuperación** guardados como HMAC-SHA-256, nunca en claro, y de un solo uso.
- **Respaldos** `.ox3bak`: ZIP cifrado con XChaCha20-Poly1305 (libsodium secretstream) y clave derivada de la frase con **Argon2id**; se exige una frase de al menos 20 caracteres.
- **Transporte:** HTTPS obligatorio, HSTS y cookie `Secure` bajo HTTPS.
- **Aleatoriedad** con `random_bytes()` para tokens, nombres de archivo y códigos.

**Evidencia:** PA-26 crea un respaldo, lo verifica con la frase correcta y comprueba que una frase incorrecta se rechaza.

## A05:2025 — Inyección

**Controles implementados**

- **SQL:** todas las consultas con datos del usuario pasan por `query()`, que usa sentencias preparadas de PDO con parámetros. La revisión del código no encontró consultas armadas con datos de entrada; las únicas partes dinámicas son nombres de tabla fijos del propio código.
- **XSS:** toda salida de datos pasa por `e()` (`htmlspecialchars` con `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8). Como defensa adicional, la CSP con `script-src 'none'` impide ejecutar scripts aunque uno llegara a la página.
- **Inyección de fórmulas en CSV:** las exportaciones (contabilidad, presupuestos, cotizaciones, órdenes de compra, proformas y bitácora) anteponen `'` a las celdas que empiezan con `=`, `+`, `-`, `@`, tabulación o retorno.
- **Sin ejecución de comandos** con datos del usuario: no se usan `eval`, `unserialize`, `system` ni similares en la web (`shell_exec` solo aparece en la herramienta de consola `respaldo.php`, para ocultar la frase al escribirla).
- **Documentos Office:** la vista previa los interpreta con un lector propio (`office.php`) sin ejecutar contenido activo.

**Evidencia:** PA-27 guarda un proyecto y un gasto con `<script>` e `<img onerror>` en el nombre y la descripción, y comprueba en cuatro páginas que aparecen escapados y nunca en crudo.

## A06:2025 — Diseño inseguro

**Controles implementados**

- **Flujo de rendición con estados:** Borrador → Enviada → Aprobada o Rechazada. Lo enviado ya no se edita, el rechazo exige un motivo y solo las rendiciones aprobadas cuentan como gasto.
- **Presupuestos con aprobación y versiones:** al reabrir uno aprobado se conserva la referencia de la primera aprobación.
- **Integridad contable:** cada movimiento y su reparto entre centros de costo se guardan en una sola transacción; un centro con historial no se elimina, se desactiva.
- **Cargas de archivos:** lista de extensiones permitidas validada contra el tipo MIME real (`finfo`), límite de tamaño y de cantidad, cuota de almacenamiento, y rechazo de documentos Office inválidos o con macros (`vbaProject`).
- **Límites de abuso:** bloqueo de ingreso tras 5 intentos por correo y por IP, y Turnstile opcional.

**Evidencia:** PA-15 a PA-17 (flujo de rendición), PA-18 y PA-19 (reparto y validación contable), PA-20 (archivo PHP disfrazado de PDF rechazado), PA-21 (PDF válido aceptado).

**Observaciones:** O-03 (segregación de funciones en las aprobaciones).

## A07:2025 — Fallas de autenticación

**Controles implementados**

- **Segundo factor TOTP** (RFC 6238), obligatorio para los roles definidos en `mfa_roles`, con protección contra la reutilización de un código ya usado (`mfa_last`) y 10 códigos de recuperación de un solo uso.
- **Bloqueo** por 15 minutos tras 5 intentos fallidos, contado por correo y por IP; al quinto intento sobre una cuenta existente se avisa a su dueño.
- **Sin enumeración de usuarios:** el mensaje es el mismo para correo inexistente y contraseña errada, y se verifica un hash de relleno para igualar los tiempos.
- **Sesiones:** cookie `HttpOnly`, `SameSite=Strict` y `Secure` bajo HTTPS; modo estricto; identificador regenerado al ingresar; cierre tras 30 minutos de inactividad; al cambiar la contraseña se invalidan las otras sesiones (`auth_version`).
- **Instalación inicial** protegida con una clave de al menos 32 caracteres; solo procede si no hay usuarios.

**Evidencia:** PA-02 (cookie), PA-03 y PA-04 (ingreso correcto e incorrecto), PA-28 (bloqueo tras 5 intentos, aun con la contraseña correcta).

**Observaciones:** O-04 (contraseñas filtradas) y O-05 (bloqueo por IP compartida).

## A08:2025 — Fallas de integridad de software o datos

**Controles implementados**

- **Bitácora encadenada:** cada registro guarda el HMAC-SHA-256 del anterior; el último eslabón se guarda además en un ancla fuera de la base (`audit.anchor`). La verificación detecta registros modificados, borrados o agregados.
- **Respaldos autenticados:** el cifrado AEAD detecta cualquier modificación o truncamiento del archivo.
- **Sin deserialización insegura:** los datos estructurados se guardan como JSON.
- **Sin actualización automática de código:** los cambios llegan solo por despliegue manual desde este repositorio.

**Evidencia:** PA-25 altera un registro de la bitácora directamente en la base y comprueba que la verificación lo detecta ("El registro #N fue modificado después de registrarse"). PA-26 verifica un respaldo.

## A09:2025 — Fallas de registro y alertas de seguridad

**Controles implementados**

- **Bitácora por empresa** de las acciones relevantes: ingresos, cierres de sesión, cambios de usuarios y permisos, cargas y eliminaciones, aprobaciones y rechazos, cambios de contraseña y del segundo factor. Incluye usuario, fecha UTC e IP, y se puede exportar a CSV.
- **Verificación diaria** de la integridad (`dailyTasks()`, también por `cron.php`), con **alerta a los administradores** si la bitácora aparece alterada.
- **Alertas al usuario:** aviso al dueño de la cuenta al bloquearse por intentos, al usar un código de recuperación y al cambiar su contraseña.
- **Errores técnicos** registrados en el log del servidor con `error_log()`.

**Evidencia:** PA-24 (bitácora íntegra en ambas empresas), PA-25 (alteración detectada).

**Observaciones:** O-06 (registrar intentos denegados y alertar al administrador).

## A10:2025 — Manejo incorrecto de condiciones excepcionales

**Controles implementados**

- **Manejador global** (`set_exception_handler`): registra la excepción y responde 500 con un mensaje genérico, sin traza.
- **Errores de base de datos** (`PDOException`) se muestran como "Error de almacenamiento", sin el SQL.
- **Transacciones con reversión:** las escrituras de varias tablas usan `BEGIN IMMEDIATE` y `ROLLBACK` ante cualquier error; una carga fallida borra el archivo parcial.
- **Falla cerrada:** sin token CSRF válido no se procesa nada; si Turnstile no responde, el ingreso se rechaza en vez de omitir la verificación.
- **Validación previa** de montos, fechas, estados y archivos, con mensajes claros al usuario.

**Evidencia:** PA-06 (falla cerrada sin CSRF), PA-19 (dato inválido rechazado sin guardar), PA-20 (archivo inválido rechazado), y el servidor de pruebas no registra advertencias ni errores PHP durante toda la ejecución (`tests/ejecutar.sh` falla si aparecen).

## Observaciones y plan de mejora

Ninguna observación impide el uso de la plataforma; se proponen como mejoras priorizadas.

| ID | Categoría | Observación | Recomendación | Prioridad |
| --- | --- | --- | --- | :---: |
| O-01 | A02 | HSTS sin `includeSubDomains`; no se envía `Permissions-Policy`. | Agregar `includeSubDomains` si todos los subdominios usan HTTPS, y `Permissions-Policy: camera=(), microphone=(), geolocation=()`. | Baja |
| O-02 | A03 | Las acciones de GitHub se referencian por versión (`@v4`), no por SHA; la versión de PHP del hosting no queda registrada. | Fijar las acciones por SHA y anotar en cada despliegue la versión de PHP de producción. | Baja |
| O-03 | A06 | Un administrador puede aprobar una rendición que él mismo creó, porque solo se exige el rol. | Impedir la autoaprobación cuando haya más de un administrador o, si hay uno solo, marcarla como "autoaprobada" en la bitácora y en el dashboard. | Media |
| O-04 | A07 | No se comprueba si la contraseña elegida aparece en filtraciones conocidas. | Rechazar contraseñas de una lista local de contraseñas comunes (sin enviar datos a terceros). | Baja |
| O-05 | A07 | El bloqueo por IP puede afectar a todos los usuarios de una oficina que salen a internet por la misma IP. | Mantener el bloqueo por cuenta y, para la IP, usar un umbral más alto o activar Turnstile. | Baja |
| O-06 | A09 | Los intentos de ingreso fallidos solo se registran al quinto, y los accesos denegados por rol o por empresa no se registran. La única alerta automática al administrador es la de bitácora alterada. | Registrar los intentos denegados y avisar al administrador ante patrones anómalos (por ejemplo, varios bloqueos en una hora). | Media **Avance 22-12-2026:** los accesos denegados por rol se registran en la bitácora como «Acción denegada» (PA-33); falta la alerta al administrador. |
| O-07 | General | La bitácora, su ancla y la clave HMAC están en el mismo servidor: quien controle el servidor podría reescribir la cadena completa. | Enviar periódicamente el último eslabón a un lugar externo (por ejemplo, por correo al administrador), como advierte `TECNICO.md` (la bitácora detecta inconsistencias, pero no sustituye un registro externo independiente). | Baja |

## Cómo repetir esta revisión

```sh
./tests/ejecutar.sh
```

Reinicia la demostración, revisa la sintaxis de todos los archivos PHP, ejecuta las 28 pruebas y deja el informe en `tests/resultados.md`. GitHub Actions hace lo mismo en cada cambio (`.github/workflows/pruebas.yml`).

## Referencias

- OWASP Foundation. *OWASP Top 10:2025*. https://owasp.org/Top10/2025/
- OWASP Foundation. *OWASP Top 10:2021*. https://owasp.org/Top10/2021/
- OWASP Foundation. *Application Security Verification Standard (ASVS)*. https://owasp.org/www-project-application-security-verification-standard/
