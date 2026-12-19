# Resultados de las pruebas automatizadas

- Fecha: 2026-12-19 00:38 (America/Santiago)
- Entorno: demostración local con datos ficticios, PHP 8.3.6
- Resultado: **28 de 28 aprobadas**

| ID | Requisito / referencia | Prueba | Resultado | Detalle | ms |
| --- | --- | --- | :---: | --- | ---: |
| PA-01 | RNF seguridad · OWASP A02 | Cabeceras de seguridad en todas las respuestas | ✅ |  | 14 |
| PA-02 | RF-10 · OWASP A07 | Cookie de sesión HttpOnly y SameSite=Strict | ✅ |  | 13 |
| PA-03 | RF-08, RF-10 · P-01 | Ingreso del administrador muestra el selector con OX3 y MRM | ✅ |  | 88 |
| PA-04 | RF-10 · OWASP A07 | Una contraseña incorrecta no concede acceso | ✅ |  | 74 |
| PA-05 | RF-09 · OWASP A01 | Sin sesión no se descargan documentos | ✅ | HTTP 403 | 12 |
| PA-06 | RNF-03 · OWASP A01 | Un POST sin token CSRF se rechaza (403) y no guarda nada | ✅ | HTTP 403 | 127 |
| PA-07 | RF-08 · contexto protegido | Un formulario abierto en MRM no se guarda si la sesión está en OX3 | ✅ |  | 137 |
| PA-08 | RF-09 · P-13 | El administrador crea un usuario con acceso solo a MRM | ✅ | empresas: mrm | 1 |
| PA-09 | RF-08 · OWASP A01 | El usuario de MRM entra directo a MRM, sin selector ni datos de OX3 | ✅ |  | 37 |
| PA-10 | RF-08 · OWASP A01 | Elegir OX3 enviando el formulario a mano se rechaza | ✅ |  | 2 |
| PA-11 | RF-08 · OWASP A01 | Cambiar a OX3 por la dirección (?emp=ox3) no muestra OX3 | ✅ |  | 2 |
| PA-12 | RF-08 · OWASP A01 (IDOR) | Pedir documentos por número desde MRM nunca entrega archivos de OX3 | ✅ | 4 archivos de OX3 comparados, ids 1–7 | 16 |
| PA-13 | RF-09 · P-04 | El lector no puede crear proyectos | ✅ |  | 64 |
| PA-14 | RF-09 · OWASP A01 | Ni el lector ni el editor pueden crear usuarios | ✅ |  | 126 |
| PA-15 | RF-05 · OWASP A01 | El editor no puede aprobar una rendición | ✅ | rendición 2 | 63 |
| PA-16 | RF-05 | Rechazar una rendición sin indicar motivo no se permite | ✅ |  | 62 |
| PA-17 | RF-05, RF-11 · P-10 | El administrador aprueba la rendición y queda en la bitácora | ✅ | estado Aprobada | 68 |
| PA-18 | RF-04, RF-13 · P-09 | Un gasto repartido 50/50 entre dos centros guarda ambas mitades | ✅ | repartos: {"1":50000,"2":50000} | 64 |
| PA-19 | RF-04 · validación | Un gasto con IVA mayor o igual al total se rechaza | ✅ |  | 60 |
| PA-20 | RF-01 · OWASP A06 | Un archivo con extensión .pdf pero contenido PHP se rechaza | ✅ |  | 67 |
| PA-21 | RF-01 · P-06 | Un PDF válido se carga y se puede descargar | ✅ | id 5 | 66 |
| PA-22 | Verificación general | Todas las pestañas de OX3 y MRM responden 200 sin errores PHP | ✅ | 30 pestañas | 198 |
| PA-23 | RNF-01 · OWASP A02 | Configuración, claves y bases no son accesibles por la web | ✅ |  | 2 |
| PA-24 | RF-11 · OWASP A09 | La bitácora encadenada de cada empresa está íntegra | ✅ | [OX3] Bitácora: íntegra, 23 registros · [MRM] Bitácora: íntegra, 5 registros · Sin respaldos. | 35 |
| PA-25 | RF-11 · OWASP A08 | Alterar un registro de la bitácora se detecta | ✅ | [OX3] Bitácora: El registro #23 fue modificado después de registrarse. | 35 |
| PA-26 | RF-12 · OWASP A04 | Se crea un respaldo cifrado y se verifica con su frase | ✅ | frase correcta: verifica; frase incorrecta: rechazada | 275 |
| PA-27 | RF-01, RF-04 · OWASP A05 (XSS) | Texto con código HTML/JS se muestra escapado, no se ejecuta | ✅ | proyecto 4 y gasto 16: 16 apariciones escapadas, 0 sin escapar | 75 |
| PA-28 | RF-10 · P-03 · OWASP A07 | Tras 5 intentos fallidos se bloquea el ingreso, aun con la clave correcta | ✅ |  | 267 |
