-- Idiomas (Tukán Idiomas v2): idioma del salón (es, en, fr, pt, it). Es el de los mensajes de WhatsApp, Telegram y correos que recibe el cliente final.
ALTER TABLE salones ADD COLUMN IF NOT EXISTS idioma VARCHAR(2) NOT NULL DEFAULT 'es';
