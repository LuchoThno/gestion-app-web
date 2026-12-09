# Resultados de las pruebas automatizadas

- Fecha: 2026-12-08 22:21 (America/Santiago)
- Entorno: demostración local con datos ficticios, PHP 8.3.6
- Resultado: **28 de 28 aprobadas**

| ID | Requisito / referencia | Prueba | Resultado | Detalle | ms |
| --- | --- | --- | :---: | --- | ---: |
| PA-01 | RNF seguridad · OWASP A02 | Cabeceras de seguridad en todas las respuestas | ✅ |  | 36 |
| PA-02 | RF-10 · OWASP A07 | Cookie de sesión HttpOnly y SameSite=Strict | ✅ |  | 12 |
| PA-03 | RF-08, RF-10 · P-01 | Ingreso del administrador muestra el selector con OX3 y MRM | ✅ |  | 120 |
| PA-04 | RF-10 · OWASP A07 | Una contraseña incorrecta no concede acceso | ✅ |  | 93 |
| PA-05 | RF-09 · OWASP A01 | Sin sesión no se descargan documentos | ✅ | HTTP 403 | 13 |
| PA-06 | RNF-03 · OWASP A01 | Un POST sin token CSRF se rechaza (403) y no guarda nada | ✅ | HTTP 403 | 159 |
| PA-07 | RF-08 · contexto protegido | Un formulario abierto en MRM no se guarda si la sesión está en OX3 | ✅ |  | 165 |
| PA-08 | RF-09 · P-13 | El administrador crea un usuario con acceso solo a MRM | ✅ | empresas: mrm | 1 |
| PA-09 | RF-08 · OWASP A01 | El usuario de MRM entra directo a MRM, sin selector ni datos de OX3 | ✅ |  | 5 |
| PA-10 | RF-08 · OWASP A01 | Elegir OX3 enviando el formulario a mano se rechaza | ✅ |  | 5 |
| PA-11 | RF-08 · OWASP A01 | Cambiar a OX3 por la dirección (?emp=ox3) no muestra OX3 | ✅ |  | 5 |
| PA-12 | RF-08 · OWASP A01 (IDOR) | Pedir documentos por número desde MRM nunca entrega archivos de OX3 | ✅ | 4 archivos de OX3 comparados, ids 1–7 | 44 |
| PA-13 | RF-09 · P-04 | El lector no puede crear proyectos | ✅ |  | 100 |
| PA-14 | RF-09 · OWASP A01 | Ni el lector ni el editor pueden crear usuarios | ✅ |  | 186 |
| PA-15 | RF-05 · OWASP A01 | El editor no puede aprobar una rendición | ✅ | rendición 2 | 92 |
| PA-16 | RF-05 | Rechazar una rendición sin indicar motivo no se permite | ✅ |  | 101 |
| PA-17 | RF-05, RF-11 · P-10 | El administrador aprueba la rendición y queda en la bitácora | ✅ | estado Aprobada | 110 |
| PA-18 | RF-04, RF-13 · P-09 | Un gasto repartido 50/50 entre dos centros guarda ambas mitades | ✅ | repartos: {"1":50000,"2":50000} | 104 |
| PA-19 | RF-04 · validación | Un gasto con IVA mayor o igual al total se rechaza | ✅ |  | 91 |
| PA-20 | RF-01 · OWASP A06 | Un archivo con extensión .pdf pero contenido PHP se rechaza | ✅ |  | 96 |
| PA-21 | RF-01 · P-06 | Un PDF válido se carga y se puede descargar | ✅ | id 5 | 98 |
| PA-22 | Verificación general | Todas las pestañas de OX3 y MRM responden 200 sin errores PHP | ✅ | 28 pestañas | 358 |
| PA-23 | RNF-01 · OWASP A02 | Configuración, claves y bases no son accesibles por la web | ✅ |  | 4 |
| PA-24 | RF-11 · OWASP A09 | La bitácora encadenada de cada empresa está íntegra | ✅ | [OX3] Bitácora: íntegra, 23 registros · [MRM] Bitácora: íntegra, 5 registros · Sin respaldos. | 65 |
| PA-25 | RF-11 · OWASP A08 | Alterar un registro de la bitácora se detecta | ✅ | [OX3] Bitácora: El registro #23 fue modificado después de registrarse. | 71 |
| PA-26 | RF-12 · OWASP A04 | Se crea un respaldo cifrado y se verifica con su frase | ✅ | frase correcta: verifica; frase incorrecta: rechazada | 428 |
| PA-27 | RF-01, RF-04 · OWASP A05 (XSS) | Texto con código HTML/JS se muestra escapado, no se ejecuta | ✅ | proyecto 4 y gasto 16: 16 apariciones escapadas, 0 sin escapar | 161 |
| PA-28 | RF-10 · P-03 · OWASP A07 | Tras 5 intentos fallidos se bloquea el ingreso, aun con la clave correcta | ✅ |  | 384 |
