# Resultados de las pruebas automatizadas

- Fecha: 2026-12-22 23:57 (America/Santiago)
- Entorno: demostración local con datos ficticios, PHP 8.3.6
- Resultado: **36 de 36 aprobadas**

| ID | Requisito / referencia | Prueba | Resultado | Detalle | ms |
| --- | --- | --- | :---: | --- | ---: |
| PA-01 | RNF seguridad · OWASP A02 | Cabeceras de seguridad en todas las respuestas | ✅ |  | 19 |
| PA-02 | RF-10 · OWASP A07 | Cookie de sesión HttpOnly y SameSite=Strict | ✅ |  | 24 |
| PA-03 | RF-08, RF-10 · P-01 | Ingreso del administrador muestra el selector con OX3 y MRM | ✅ |  | 128 |
| PA-04 | RF-10 · OWASP A07 | Una contraseña incorrecta no concede acceso | ✅ |  | 103 |
| PA-05 | RF-09 · OWASP A01 | Sin sesión no se descargan documentos | ✅ | HTTP 403 | 25 |
| PA-06 | RNF-03 · OWASP A01 | Un POST sin token CSRF se rechaza (403) y no guarda nada | ✅ | HTTP 403 | 191 |
| PA-07 | RF-08 · contexto protegido | Un formulario abierto en MRM no se guarda si la sesión está en OX3 | ✅ |  | 197 |
| PA-08 | RF-09 · P-13 | El administrador crea un usuario con acceso solo a MRM | ✅ | empresas: mrm | 1 |
| PA-09 | RF-08 · OWASP A01 | El usuario de MRM entra directo a MRM, sin selector ni datos de OX3 | ✅ |  | 23 |
| PA-10 | RF-08 · OWASP A01 | Elegir OX3 enviando el formulario a mano se rechaza | ✅ |  | 23 |
| PA-11 | RF-08 · OWASP A01 | Cambiar a OX3 por la dirección (?emp=ox3) no muestra OX3 | ✅ |  | 16 |
| PA-12 | RF-08 · OWASP A01 (IDOR) | Pedir documentos por número desde MRM nunca entrega archivos de OX3 | ✅ | 4 archivos de OX3 comparados, ids 1–7 | 131 |
| PA-13 | RF-09 · P-04 | El lector no puede crear proyectos | ✅ |  | 172 |
| PA-14 | RF-09 · OWASP A01 | Ni el lector ni el editor pueden crear usuarios | ✅ |  | 222 |
| PA-15 | RF-05 · OWASP A01 | El editor no puede aprobar una rendición | ✅ | rendición 2 | 87 |
| PA-16 | RF-05 | Rechazar una rendición sin indicar motivo no se permite | ✅ |  | 84 |
| PA-17 | RF-05, RF-11 · P-10 | El administrador aprueba la rendición y queda en la bitácora | ✅ | estado Aprobada | 94 |
| PA-18 | RF-04, RF-13 · P-09 | Un gasto repartido 50/50 entre dos centros guarda ambas mitades | ✅ | repartos: {"1":50000,"2":50000} | 94 |
| PA-19 | RF-04 · validación | Un gasto con IVA mayor o igual al total se rechaza | ✅ |  | 84 |
| PA-20 | RF-01 · OWASP A06 | Un archivo con extensión .pdf pero contenido PHP se rechaza | ✅ |  | 98 |
| PA-21 | RF-01 · P-06 | Un PDF válido se carga y se puede descargar | ✅ | id 5 | 95 |
| PA-22 | Verificación general | Todas las pestañas de OX3 y MRM responden 200 sin errores PHP | ✅ | 30 pestañas | 332 |
| PA-23 | RNF-01 · OWASP A02 | Configuración, claves y bases no son accesibles por la web | ✅ |  | 3 |
| PA-24 | RF-11 · OWASP A09 | La bitácora encadenada de cada empresa está íntegra | ✅ | [OX3] Bitácora: íntegra, 27 registros · [MRM] Bitácora: íntegra, 5 registros · Sin respaldos. | 60 |
| PA-25 | RF-11 · OWASP A08 | Alterar un registro de la bitácora se detecta | ✅ | [OX3] Bitácora: El registro #27 fue modificado después de registrarse. | 47 |
| PA-26 | RF-12 · OWASP A04 | Se crea un respaldo cifrado y se verifica con su frase | ✅ | frase correcta: verifica; frase incorrecta: rechazada | 336 |
| PA-27 | RF-01, RF-04 · OWASP A05 (XSS) | Texto con código HTML/JS se muestra escapado, no se ejecuta | ✅ | proyecto 4 y gasto 16: 16 apariciones escapadas, 0 sin escapar | 114 |
| PA-29 | RF-04 · H-01 | Un gasto sin categoría o sin medio de pago se rechaza y no se guarda | ✅ | rechazos: categoría sí, medio sí; guardados 1 de 3 intentos (control positivo: el completo sí se guarda) | 91 |
| PA-30 | RF-04 · H-01 | Ningún movimiento nuevo queda sin categoría ni medio de pago | ✅ | 0 movimientos de prueba incompletos | 1 |
| PA-31 | RF-05 · H-07 | Único administrador: no aprueba su propia rendición sin justificación; con ella queda como autoaprobación | ✅ | sin justificación: Enviada; con justificación: Aprobada; registros de autoaprobación: 1 | 125 |
| PA-32 | RF-05 · H-07 | Con otro administrador activo, nadie aprueba su propia rendición; el otro sí puede | ✅ | intento propio: Enviada; aprobación del otro administrador: Aprobada | 289 |
| PA-33 | RF-11 · H-08 · OWASP A09 | Una acción no permitida para el rol se rechaza y queda en la bitácora | ✅ | 2 registros de acción denegada; 0 datos guardados | 178 |
| PA-34 | RNF-08 · correlativos | Ocho rendiciones creadas en paralelo reciben números distintos y sin saltos | ✅ | 8 creadas, 8 números distintos, 0 saltos, 39 ms | 719 |
| PA-35 | RF-11 · H-13 | Un tramo inicial sin sello se acepta solo contiguo desde el #1 y queda fijado en audit.legacy | ✅ | [OX3] Bitácora: íntegra, 59 registros sellados y 5 históricos sin sello · audit.legacy: 5 18c137c19d90… | 191 |
| PA-36 | RF-11 · H-13 · OWASP A08 | Con el tramo fijado, editar un histórico, vaciar el sello de un registro posterior o vaciar todo y borrar el ancla se detecta | ✅ | [OX3] Bitácora: Cambió algún registro del tramo histórico sin sello (#1 a #5) desde que se fijó. \| [OX3] Bitácora: El registro #6 fue modificado después de registrarse. \| [OX3] Bitácora: El registro #6 fue modificado después de registrarse. · restaurada: [OX3] Bitácora: íntegra, 64 registros | 680 |
| PA-28 | RF-10 · P-03 · OWASP A07 | Tras 5 intentos fallidos se bloquea el ingreso, aun con la clave correcta | ✅ |  | 370 |
