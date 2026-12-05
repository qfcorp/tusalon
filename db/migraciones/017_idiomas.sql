-- 017 · Idiomas (4 dic 2026): español, inglés, francés, portugués e italiano (Tukán Idiomas v2). Se puede correr muchas veces.
--   salones.idioma  = idioma del salón: el de lo que ve el cliente cuando no eligió uno (WhatsApp, Telegram, correos, página de reservas).
--   usuarios.idioma = el que eligió esa persona del equipo con el botón 🌐 (null = el del salón).
--   clientes.idioma = el que eligió el cliente en su cuenta o en su Telegram (null = el del salón).
ALTER TABLE salones  ADD COLUMN IF NOT EXISTS idioma VARCHAR(5) NOT NULL DEFAULT 'es';
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS idioma VARCHAR(5);
ALTER TABLE clientes ADD COLUMN IF NOT EXISTS idioma VARCHAR(5);
