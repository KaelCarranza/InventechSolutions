-- Ejecutar en la base de Inventech que ya contiene la tabla pedidos.
ALTER TABLE pedidos
    ADD COLUMN IF NOT EXISTS nombreContacto VARCHAR(120) NULL,
    ADD COLUMN IF NOT EXISTS telefonoContacto VARCHAR(25) NULL,
    ADD COLUMN IF NOT EXISTS tipoEntrega ENUM('Retiro', 'Envio') NULL,
    ADD COLUMN IF NOT EXISTS direccionEntrega VARCHAR(500) NULL;
