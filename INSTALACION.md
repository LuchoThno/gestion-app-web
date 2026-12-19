# Instalación y operación — OX3 Gestión

Guía para instalar la plataforma en un hosting compartido (como Hostinger), dejarla funcionando con correo, tareas programadas y respaldos, restaurarla desde un respaldo y actualizarla. Los mensajes de error de la plataforma remiten a esta guía.

Para probarla en un computador sin instalar nada, usar la [demostración](README.md#demostración). La arquitectura y los parámetros están en [TECNICO.md](TECNICO.md).

## Contenido

- [Requisitos](#requisitos)
- [1. Subir los archivos](#1-subir-los-archivos)
- [2. Permisos](#2-permisos)
- [3. Configuración](#3-configuración)
- [4. Primer ingreso](#4-primer-ingreso)
- [5. Correo de avisos](#5-correo-de-avisos)
- [6. Tareas programadas (cron)](#6-tareas-programadas-cron)
- [Respaldos](#respaldos)
- [Restaurar un respaldo](#restaurar-un-respaldo)
- [Actualizar a una versión nueva](#actualizar-a-una-versión-nueva)
- [Solución de problemas](#solución-de-problemas)

## Requisitos

- PHP 8.1 o superior (recomendado 8.3) con las extensiones `pdo_sqlite`, `sqlite3`, `fileinfo`, `zip`, `sodium` y `dom`. En Hostinger: **hPanel → Avanzado → Configuración de PHP → Extensiones de PHP**.
- Un dominio o subdominio con **HTTPS** (por ejemplo `gestion.ox3.cl`) cuya carpeta raíz pueda apuntar a `public_html/`.
- Acceso a **Cron Jobs** y, para los avisos, una casilla de correo del dominio.
- En la configuración de PHP, `upload_max_filesize` y `post_max_size` iguales o mayores que `max_upload_mb` (20 MB por defecto).

## 1. Subir los archivos

La plataforma tiene dos carpetas que deben quedar **una al lado de la otra**, y solo `public_html/` debe ser visible desde la web:

```
/home/USUARIO/domains/ox3.cl/
├── public_html/   ← raíz del sitio: index.php, .htaccess, .user.ini, manifest.webmanifest, assets/
└── private/       ← código, configuración, bases, documentos y respaldos (nunca dentro de public_html)
```

1. Descargar la versión a instalar desde GitHub (botón **Code → Download ZIP**) y descomprimirla en el computador.
2. Con el Administrador de archivos de hPanel o por SFTP, subir el contenido de `public_html/` a la carpeta raíz del dominio o subdominio, incluidos los archivos ocultos `.htaccess` y `.user.ini`.
3. Subir la carpeta `private/` al nivel superior, junto a esa raíz.

Si `private/` debe llamarse distinto o quedar en otra ruta (por ejemplo `ox3-private`), cambiar solo esta línea de `public_html/index.php`:

```php
$private = dirname(__DIR__) . '/private';
```

> [!WARNING]
> Si `private/` queda dentro de la raíz pública, la plataforma no arranca y muestra *"Instala la carpeta private fuera de la raíz pública"*. Es una protección: ahí viven la configuración, las claves y las bases.

## 2. Permisos

PHP debe poder escribir en `private/` para crear las bases, la clave interna, los documentos y los respaldos.

| Elemento | Permiso |
| --- | --- |
| Carpeta `private/` y sus subcarpetas | `700` (o `755` si el hosting lo exige) |
| Archivos de `private/` | `600` (o `644` si el hosting lo exige) |
| `public_html/` | Los permisos por defecto del hosting (`755` carpetas, `644` archivos) |

No usar `777`. La plataforma crea sus archivos nuevos con permisos restringidos.

## 3. Configuración

1. En `private/`, copiar `config.example.php` como `config.php`.
2. Editar `config.php` y completar como mínimo:

| Parámetro | Qué poner |
| --- | --- |
| `setup_key` | Una clave aleatoria de **32 caracteres o más**, solo para crear el primer administrador. |
| `app_url` | La dirección pública con barra final, por ejemplo `https://gestion.ox3.cl/`. Se usa para los enlaces de los correos y para redirigir a HTTPS. |
| `https_only` | `true` en el hosting. |
| `backup_key` | Una frase de **20 caracteres o más** para cifrar los respaldos. Ver [Respaldos](#respaldos). |

Para generar claves aleatorias, en cualquier computador con PHP:

```sh
php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'
```

Los demás parámetros (correo, Turnstile, segundo factor, cuota, retención de respaldos) se explican en [TECNICO.md, sección 9](TECNICO.md#9-configuración) y en los comentarios del propio `config.example.php`.

## 4. Primer ingreso

1. Abrir la dirección de la plataforma. Como todavía no hay usuarios, aparece la pantalla de instalación.
2. Escribir la `setup_key`, el nombre, el correo y una contraseña de 12 a 72 caracteres del administrador.
3. Ingresar con ese correo y contraseña.
4. Si el rol está en `mfa_roles` (por defecto administrador y editor), la plataforma exige activar la **verificación en dos pasos**: escanear el código QR con una app como Google Authenticator, Microsoft Authenticator o 1Password, escribir el código de 6 dígitos y **guardar los 10 códigos de recuperación** fuera del computador.
5. Elegir la empresa y, en **Usuarios**, crear las cuentas del equipo con su rol (editor o lector) y las empresas a las que tendrán acceso.

La `setup_key` ya no sirve una vez que existe un usuario, pero conviene reemplazarla en `config.php` por otra clave aleatoria.

## 5. Correo de avisos

Sin correo, los avisos se ven solo en **Pendientes** y en la campana. Para enviarlos también por correo:

1. En hPanel → **Correos**, crear una casilla, por ejemplo `notificaciones@ox3.cl`.
2. En `config.php`:

```php
'smtp_host' => 'smtp.hostinger.com',
'smtp_port' => 465,
'smtp_secure' => 'ssl',
'smtp_user' => 'notificaciones@ox3.cl',
'smtp_pass' => 'la contraseña de esa casilla',
```

3. Como administrador, en **Seguridad**, la sección *Correo* indica si el envío quedó configurado. Los correos que fallan quedan en cola y se reintentan.

## 6. Tareas programadas (cron)

En hPanel → **Avanzado → Cron Jobs**, crear una tarea **cada hora** con el comando (ajustando la ruta):

```sh
/usr/bin/php /home/USUARIO/domains/ox3.cl/private/cron.php
```

Cada ejecución envía el correo pendiente, el recordatorio diario de rendiciones por aprobar, verifica la bitácora de cada empresa (y avisa a los administradores si está alterada) y crea el respaldo automático cuando corresponde. Sin cron, esas tareas se ejecutan igual cuando alguien usa la plataforma, pero dependen de que haya visitas.

## Respaldos

Cada respaldo es un archivo `ox3-respaldo-AAAAMMDD-HHMMSS.ox3bak` que contiene, **cifrados**, las bases de todas las empresas, los documentos y comprobantes, las anclas de la bitácora, `config.php` y `app.key`.

**Configurar**

- `backup_key`: frase de 20 caracteres o más. **Guardarla también fuera del hosting** (por ejemplo, en el gestor de contraseñas de la empresa): sin ella ningún respaldo se puede abrir, y no se puede recuperar.
- `backup_auto_hours`: cada cuántas horas se crea uno automático (24 por defecto; `0` = solo manual).
- `backup_keep`: cuántos se conservan en el servidor (7 por defecto); los más antiguos se borran solos.

**Crear y descargar**

- Desde la plataforma, como administrador: **Seguridad → Respaldos cifrados → Crear respaldo ahora**, y luego descargarlo desde la lista.
- Por consola: `php private/cron.php respaldo`.

Los respaldos quedan en `private/backups/`. **Descargar uno periódicamente y guardarlo fuera del hosting** (un disco o la nube de la empresa): si se pierde el hosting, los respaldos que estaban en él se pierden también.

**Verificar** (en el servidor o en cualquier computador con PHP 8.1, `sodium` y `zip`):

```sh
php private/respaldo.php verificar ox3-respaldo-AAAAMMDD-HHMMSS.ox3bak
```

Pide la frase por teclado (o la toma de la variable `OX3_BACKUP_KEY`) y muestra la fecha, las empresas, la cantidad de documentos y de usuarios. `php private/cron.php verificar` revisa además la bitácora y el último respaldo del servidor.

## Restaurar un respaldo

Hacerlo con calma, primero en una carpeta aparte, y solo después reemplazar los datos en uso.

1. **Verificar** el respaldo como se indica arriba.
2. **Restaurar en una carpeta nueva o vacía** (nunca directamente sobre `private/`):

   ```sh
   php private/respaldo.php restaurar ox3-respaldo-AAAAMMDD-HHMMSS.ox3bak /home/USUARIO/restauracion
   ```

   La carpeta queda con `gestion.sqlite`, `app.key`, `audit.anchor`, `config.php`, `uploads/` y, si hay empresas adicionales, `empresas/`.
3. **Detener el uso** de la plataforma: avisar a los usuarios y desactivar temporalmente el cron.
4. **Guardar una copia de los datos actuales** de `private/` (las bases, `app.key`, `audit.anchor`, `config.php`, `uploads/` y `empresas/`) en otra carpeta, por si hay que volver atrás.
5. **Copiar** el contenido de la carpeta restaurada dentro de `private/`, reemplazando esos mismos archivos y carpetas. Los archivos de código (`*.php`) no vienen en el respaldo y no se tocan.
6. Revisar los [permisos](#2-permisos) y ejecutar `php private/cron.php verificar`: la bitácora de cada empresa debe aparecer íntegra.
7. **Comprobar** antes de reabrir: ingresar con un administrador (con su segundo factor), cambiar de empresa, abrir un documento y un comprobante.
8. Reactivar el cron, avisar a los usuarios y **borrar la carpeta de restauración**, que contiene los datos y las claves sin cifrar.

> [!IMPORTANT]
> `app.key` debe venir del mismo respaldo que las bases: con otra clave, los segundos factores y la bitácora no se pueden verificar.

Para revisar el contenido sin restaurarlo: `php private/respaldo.php descifrar respaldo.ox3bak salida.zip` (el ZIP resultante contiene secretos: borrarlo al terminar).

## Actualizar a una versión nueva

1. Confirmar que las [pruebas automatizadas](README.md#pruebas-automatizadas) de esa versión están en verde en GitHub (o ejecutar `./tests/ejecutar.sh`).
2. **Crear, descargar y verificar un respaldo.**
3. Subir los archivos `*.php` y `.htaccess` nuevos de `private/`, y el contenido nuevo de `public_html/`, reemplazando los anteriores.
4. **No reemplazar ni borrar** `config.php`, `app.key`, `audit.anchor`, `*.sqlite`, `uploads/`, `empresas/` ni `backups/`. Si `config.example.php` trae parámetros nuevos, agregarlos a mano a `config.php`.
5. Abrir la plataforma: las tablas y columnas nuevas se crean solas en el primer acceso a cada empresa.
6. Probar con un usuario de cada rol la parte modificada y revisar el registro de errores de PHP del hosting.

## Solución de problemas

| Mensaje o síntoma | Causa y solución |
| --- | --- |
| *Configuración pendiente: copia private/config.example.php a private/config.php…* | Falta `config.php`. Ver [Configuración](#3-configuración). |
| *Instala la carpeta private fuera de la raíz pública…* | `private/` está dentro de la carpeta pública. Moverla junto a ella y, si cambió la ruta, ajustar `public_html/index.php`. Ver [Subir los archivos](#1-subir-los-archivos). |
| *Habilita pdo_sqlite, sqlite3, fileinfo, zip y sodium en PHP…* | Falta alguna extensión. Activarla en hPanel → Configuración de PHP → Extensiones. |
| *PHP no puede escribir en la carpeta private…* o *…en private/empresas/mrm* | Permisos insuficientes. Ver [Permisos](#2-permisos). |
| *Define app_url en private/config.php…* | `https_only` es `true` pero `app_url` está vacío. Completar `app_url`. |
| La página redirige sin parar | El sitio llega por HTTP aunque el navegador use HTTPS (por ejemplo, Cloudflare en modo SSL *Flexible*). Usar el modo *Full* o *Full (strict)*. |
| *Clave de instalación inválida* | La `setup_key` escrita no coincide con la de `config.php` o tiene menos de 32 caracteres. |
| *Demasiados intentos. Intenta nuevamente en 15 minutos.* | Bloqueo tras 5 intentos fallidos con ese correo o desde esa IP. Esperar 15 minutos. |
| Un usuario perdió el teléfono del segundo factor | Puede ingresar con un código de recuperación. Si tampoco los tiene, un administrador lo restablece en **Usuarios**; el usuario vuelve a enrolarse en el siguiente ingreso. |
| El administrador perdió su segundo factor y sus códigos | Otro administrador puede restablecerlo en **Usuarios**. Si es el único administrador, el operador del hosting debe hacerlo en la base, con un respaldo previo: `UPDATE users SET mfa_on=0, mfa_secret='', mfa_recovery='', mfa_last=0 WHERE email='correo@dominio';`. |
| Un archivo no se carga por su tamaño | Subir `upload_max_filesize` y `post_max_size` en la configuración de PHP, y `max_upload_mb` en `config.php`. |
| *Cuota de almacenamiento completa* | Se alcanzó `quota_mb` de esa empresa. Aumentarla en `config.php` o eliminar documentos que ya no se necesitan. |
| No llegan los correos | Revisar los datos SMTP (sección [Correo](#5-correo-de-avisos)), que el usuario tenga activados los avisos por correo en **Mi cuenta** y que el cron esté corriendo. |
| *Define backup_key (al menos 20 caracteres)…* | Los respaldos están desactivados. Definir `backup_key`. |
| *No fue posible completar la operación. Revisa el registro de errores del hosting.* | Error inesperado. El detalle queda en el registro de errores de PHP (hPanel → Avanzado → Registro de errores). |
