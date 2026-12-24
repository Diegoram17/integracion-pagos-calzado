-- HU 18: registro del correo de confirmación de cada pedido.
-- Solo para bases creadas antes de este cambio. Se ejecuta una sola vez:
-- repetirlo da el error "Duplicate column name" y no cambia nada.
-- A los pedidos anteriores no se les envía ningún correo.
ALTER TABLE impulso90.pedidos
  ADD COLUMN correo_estado ENUM('SIN_ENVIAR','ENVIANDO','ENVIADO','ERROR') NOT NULL DEFAULT 'SIN_ENVIAR' AFTER reserva_vence_en,
  ADD COLUMN correo_en DATETIME NULL AFTER correo_estado;
