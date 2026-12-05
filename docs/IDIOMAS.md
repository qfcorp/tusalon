# Idiomas de TuSalón (español, inglés, francés, portugués e italiano)

TuSalón usa **Tukán Idiomas** (`src/tukan_idiomas.php`, copia SIN CAMBIOS de `tukan-central/compartido/tukan_idiomas.php`, versión 2).

## Cómo funciona
- El programa se escribe **solo en español**. Si la persona elige otro idioma con el botón 🌐 (barra de arriba, pantalla de entrar y páginas públicas),
  la página se arma en español y al final se traduce con `idiomas/xx.php`.
- El idioma se elige así: `?lang=xx` (y se recuerda en una cookie de 1 año) › la cookie › el idioma del salón (**Horario y reservas → Idioma del salón**, guardado en `salones.idioma`) › español.
- **Idioma del salón**: es el de lo que ve el cliente final cuando no eligió uno: los mensajes de WhatsApp y Telegram (los recordatorios, la confirmación de la cita, el saludo de cumpleaños, el pedido de calificación y el reporte del mes), y la página pública.
- Lo que escriben las personas (nombres, servicios, notas, mensajes) **no se traduce**: no está en el diccionario.
- No se traducen: `<script>`, `<style>`, descargas, respuestas JSON ni lo marcado entre `<!--notr-->` y `<!--/notr-->`.
- **Quedan siempre en español**: los textos legales (privacidad y términos), los documentos del SRI y lo relacionado con el SRI, las instrucciones de la inteligencia artificial, el panel del súper usuario y los textos de los módulos comunes de Tukán que no están en el diccionario.
- Los nombres de los meses y de los días salen en el idioma de la pantalla (`mes_nombre()` / `dia_nombre()`).
- Los mensajes de WhatsApp (WhatsApp::enlace()) y de Telegram (src/Telegram.php (paraSalon) y src/Automaticas.php) se escriben en español y salen **traducidos línea por línea** al idioma del salón (`TuSalón`: `Idioma::tr()`). Lo que no tiene traducción se queda en español: nunca se rompe nada.
- Los módulos apagados siguen apagados: la traducción no cambia nada del programa.

## Estado (5 dic 2026)
| Idioma | Frases |
|---|---|
| Español | 3425 (el texto del código) |
| Inglés | 3425 de 3425 (completo) |
| Francés | 1862 de 3425 |
| Portugués | 1852 de 3425 |
| Italiano | 1856 de 3425 |

Francés, portugués e italiano tienen lo ya traducido en otros programas Tukán (TuFlota, TuFirma, TuGuardería), las pantallas públicas (entrar, pedir demo, reservar), los mensajes a clientes y las frases de JavaScript; el resto sale en español hasta que se traduzca. 37 frases del JavaScript, todas con inglés.

## Archivos
| Archivo | Para qué |
|---|---|
| `src/tukan_idiomas.php` | La pieza compartida (no se edita) |
| `src/Idioma.php` | `Idioma::deNegocio()` (idioma guardado), `Idioma::tr()` (traduce un mensaje de varias líneas) |
| `idiomas/claves.txt` | Todos los textos en español que se traducen (uno por línea; `{n}` = número, `{s}` = texto variable) |
| `idiomas/xx.json` | Traducción de cada clave (se edita aquí) |
| `idiomas/xx.php` | Lo que usa el programa (lo arma `php bin/idiomas.php`; no se edita a mano) |
| `idiomas/frases_js.txt` | Frases que escribe el JavaScript (`TR('…')`) |
| `db/migraciones/017_idioma.sql` | Columna `salones.idioma` (también en `db/schema.sql`); la aplica `deploy/instalar.sh` |
| `tests/prueba_idiomas.php` | Prueba: los 5 idiomas cargan, el inglés está completo, mensajes y fechas |
| `tests/recorrido_idiomas.sh` | Recorre las pantallas en inglés y anota lo que quedó sin traducir (`/tmp/faltan_*_en.txt`) |

## Agregar textos nuevos (cuando se cambia una pantalla)
1. Recorrer las pantallas en inglés y ver qué quedó sin traducir:
   ```bash
   IDIOMA=en bash tests/recorrido_idiomas.sh
   ```
2. Agregar a `idiomas/claves.txt` solo los textos del programa (no los nombres de la demo), con `{n}` para números y `{s}` para texto variable.
3. Agregar la traducción en `idiomas/en.json` (y `fr.json`, `pt.json`, `it.json` cuando se pueda).
4. `php bin/idiomas.php` (arma los .php y revisa que estén todas las del inglés y que `{n}`/`{s}` coincidan) y `php tests/prueba_idiomas.php`.
5. Si un texto lo escribe el JavaScript: ponerlo como `TR('texto')` y agregarlo a `idiomas/frases_js.txt` (con `TRf('… {0}', valor)` si lleva un dato).
6. Evitar claves que empiecen con `{s}` y casi no tengan texto fijo (por ejemplo `{s} con {s}`): se comen frases enteras.

## Para actualizar el servidor
`bash deploy/instalar.sh` (aplica la migración `017_idioma.sql`; si la columna aún no existe, el programa funciona igual y todo sale en español).
