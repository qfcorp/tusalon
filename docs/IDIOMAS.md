# Idiomas de TuSalón (español, inglés, francés, portugués e italiano)

TuSalón usa **Tukán Idiomas** (`src/tukan_idiomas.php`, copia SIN CAMBIOS de `tukan-central/compartido/tukan_idiomas.php`, versión 2).

## Cómo funciona
- El programa se escribe **solo en español**. Si la persona elige otro idioma con el botón 🌐 (barra de arriba, pantalla de entrar y páginas públicas),
  la página se arma en español y al final se traduce con `idiomas/xx.php`.
- El idioma se elige así: `?lang=xx` (y se recuerda en una cookie de 1 año) › el idioma del usuario (Mi cuenta / botón 🌐) › el idioma del salón (Horario y reservas en línea → Idioma del salón) › español › español.
- **Idioma del negocio** (Ajustes): es el de lo que ve el cliente final cuando no eligió uno (mensajes de WhatsApp y Telegram, correos, recibos).
- Lo que escriben los clientes y el negocio (nombres, servicios, notas, mensajes) **no se traduce**: no está en el diccionario.
- No se traducen: `<script>`, `<style>`, descargas, respuestas JSON ni lo marcado entre `<!--notr-->` y `<!--/notr-->`.
  Los documentos del SRI y los textos legales (privacidad, términos) siguen en español.
- Los nombres de los meses y de los días salen en el idioma de la pantalla (`mes_nombre()` / `dia_nombre()` si el programa las tiene).
- El idioma del salón (tabla `salones.idioma`) es el de lo que recibe el cliente final: mensajes de WhatsApp y Telegram, recordatorios, confirmaciones y pedidos de calificación. Si el cliente tiene su propio idioma (`clientes.idioma`) se usa ese. Los avisos al equipo por Telegram salen en el idioma del salón. Los mensajes de varias líneas se traducen línea por línea. La base se actualiza con `db/migraciones/017_idiomas.sql`. Los nombres de días y meses salen con `dia_nombre()`, `mes_nombre()` y `dia_mes()`
- Lo que no tiene traducción **se queda en español**: nunca se rompe nada. Los módulos apagados siguen apagados (la traducción no cambia nada del programa).

## Estado (4 dic 2026)
| Idioma | Frases |
|---|---|
| Español | 2110 (el texto del código) |
| Inglés | 2110 de 2110 (completo) |
| Francés | 327 de 2110 |
| Portugués | 321 de 2110 |
| Italiano | 326 de 2110 |

Francés, portugués e italiano tienen solo las frases que ya estaban traducidas en TuVocalía, Flota Tukán y WhatsApp Tukán; el resto sale en español hasta que se traduzca.

## Archivos
| Archivo | Para qué |
|---|---|
| `idiomas/claves.txt` | Todos los textos en español que se traducen (uno por línea; `{n}` = número, `{s}` = texto variable) |
| `idiomas/xx.json` | Traducción de cada clave (se edita aquí) |
| `idiomas/xx.php` | Lo que usa el programa (lo arma `php bin/idiomas.php`; no se edita a mano) |
| `idiomas/frases_js.txt` | Frases que escribe el JavaScript (`TR('…')`) |

## Agregar textos nuevos (cuando se cambia una pantalla)
1. Recorrer las pantallas en inglés y ver qué quedó sin traducir:
   ```bash
   PGPASSWORD=prueba IDIOMA=en FALTANTES=/tmp/faltan_en.txt bash tests/recorrido_idiomas.sh
   ```
2. Agregar a `idiomas/claves.txt` solo los textos del programa (no los nombres de las pruebas), con `{n}` y `{s}`.
3. Agregar la traducción en `idiomas/en.json` (y `fr.json`, `pt.json`, `it.json` cuando se pueda).
4. `php bin/idiomas.php` (revisa que estén todas las del inglés y que `{n}`/`{s}` coincidan) y `php tests/prueba_idiomas.php`.
5. Si un texto lo escribe el JavaScript: ponerlo como `TR('texto')` y agregarlo a `idiomas/frases_js.txt`.
