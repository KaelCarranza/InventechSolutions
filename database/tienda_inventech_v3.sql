-- InvenTech Solutions v3
-- Actualización para una base existente que ya contiene la tabla pedidos.
-- Selecciona tienda_inventech_v2 en phpMyAdmin antes de importar este archivo.
-- Para una instalación desde cero, usa database/setup.sql.

ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS nombreContacto VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS telefonoContacto VARCHAR(25) NULL,
    ADD COLUMN IF NOT EXISTS tipoEntrega ENUM('Retiro', 'Envio') NULL,
    ADD COLUMN IF NOT EXISTS direccionEntrega VARCHAR(500) NULL;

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
