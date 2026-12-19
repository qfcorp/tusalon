-- 018 · Lista de espera y Cobro por no venir (19 dic 2026, dos módulos nuevos). Se puede correr muchas veces sin dañar nada.
--   lista_espera: clientes que quieren un día/servicio/peluquero sin hora libre. Cuando se libera una hora que les sirve, el
--                 salón les manda el aviso por WhatsApp (un toque) con su enlace (token) para tomar el turno: el primero que
--                 confirma se queda con la hora. estado: esperando | avisado | tomo | salio (el cliente se borró) | quitado (el salón).
--   salones.multa_*: política del cobro por no venir (las horas para cancelar sin multa son salones.horas_cancelacion, las de siempre).
--                 multa_valor = 0: sin multa. multa_tipo: fijo (dólares) | porcentaje (del valor de la cita).
--   multas:       una por cita (no vino o canceló tarde). del_anticipo = lo que se quedó del anticipo ya pagado (ya estaba en la
--                 caja); pendiente = lo que falta cobrar (se cobra en la próxima visita). estado: pendiente | cobrada | perdonada | anulada.
--   ingresos.concepto: se agrega 'multa' (la multa cobrada entra a la caja del día).
CREATE TABLE IF NOT EXISTS lista_espera (
    id                    SERIAL PRIMARY KEY,
    salon_id              INT NOT NULL REFERENCES salones(id) ON DELETE CASCADE,
    cliente_id            INT REFERENCES clientes(id) ON DELETE SET NULL,
    nombre                VARCHAR(120) NOT NULL,
    telefono              VARCHAR(20),
    fecha                 DATE NOT NULL,
    desde                 TIME,                          -- franja que le sirve (vacío = todo el día)
    hasta                 TIME,
    servicio_id           INT REFERENCES servicios(id) ON DELETE SET NULL,
    profesional_id        INT REFERENCES profesionales(id) ON DELETE SET NULL,   -- vacío = con cualquiera
    notas                 VARCHAR(200),
    origen                VARCHAR(10) NOT NULL DEFAULT 'local' CHECK (origen IN ('local','online')),
    estado                VARCHAR(10) NOT NULL DEFAULT 'esperando' CHECK (estado IN ('esperando','avisado','tomo','salio','quitado')),
    token                 VARCHAR(32) NOT NULL UNIQUE,
    oferta_profesional_id INT REFERENCES profesionales(id) ON DELETE SET NULL,
    oferta_inicio         TIMESTAMP,
    avisado_en            TIMESTAMP,
    cita_id               INT REFERENCES citas(id) ON DELETE SET NULL,
    creado_en             TIMESTAMP NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS idx_lista_espera ON lista_espera (salon_id, fecha, estado);

ALTER TABLE salones ADD COLUMN IF NOT EXISTS multa_tipo VARCHAR(10) NOT NULL DEFAULT 'fijo';
ALTER TABLE salones ADD COLUMN IF NOT EXISTS multa_valor NUMERIC(10,2) NOT NULL DEFAULT 0;
ALTER TABLE salones ADD COLUMN IF NOT EXISTS multa_cancela_tarde BOOLEAN NOT NULL DEFAULT true;
ALTER TABLE salones ADD COLUMN IF NOT EXISTS multa_texto VARCHAR(300);

CREATE TABLE IF NOT EXISTS multas (
    id                    SERIAL PRIMARY KEY,
    salon_id              INT NOT NULL REFERENCES salones(id) ON DELETE CASCADE,
    cliente_id            INT NOT NULL REFERENCES clientes(id) ON DELETE CASCADE,
    cita_id               INT NOT NULL UNIQUE REFERENCES citas(id) ON DELETE CASCADE,
    motivo                VARCHAR(14) NOT NULL CHECK (motivo IN ('no_vino','cancelo_tarde')),
    monto                 NUMERIC(10,2) NOT NULL CHECK (monto >= 0),
    del_anticipo          NUMERIC(10,2) NOT NULL DEFAULT 0,
    pendiente             NUMERIC(10,2) NOT NULL DEFAULT 0,
    estado                VARCHAR(10) NOT NULL CHECK (estado IN ('pendiente','cobrada','perdonada','anulada')),
    creada_en             TIMESTAMP NOT NULL DEFAULT now(),
    cobrada_en            TIMESTAMP,
    metodo_pago           VARCHAR(20),
    ingreso_id            INT REFERENCES ingresos(id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_multas_cliente ON multas (salon_id, cliente_id, estado);
CREATE INDEX IF NOT EXISTS idx_multas_fecha ON multas (salon_id, creada_en);

ALTER TABLE ingresos DROP CONSTRAINT IF EXISTS ingresos_concepto_check;
ALTER TABLE ingresos ADD CONSTRAINT ingresos_concepto_check CHECK (concepto IN ('paquete','tarjeta_regalo','anticipo','multa'));
