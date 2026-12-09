-- Ejecutar en la base de Inventech después de pedidos_entrega.sql.
ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS reservaHasta DATETIME NULL,
    ADD COLUMN IF NOT EXISTS fechaPago DATETIME NULL,
    ADD COLUMN IF NOT EXISTS fechaEnvio DATETIME NULL,
    ADD COLUMN IF NOT EXISTS transportista VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS guiaEnvio VARCHAR(100) NULL,
    ADD COLUMN IF NOT EXISTS fechaReembolso DATETIME NULL,
    ADD COLUMN IF NOT EXISTS referenciaReembolso VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS motivoCancelacion VARCHAR(100) NULL,
    ADD INDEX IF NOT EXISTS idx_pedidos_reserva (Estado, reservaHasta);
