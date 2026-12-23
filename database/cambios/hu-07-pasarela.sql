-- HU 7: pago con Yape y Mercado Pago, pasarela con la que se creó cada pago y sus cuotas.
-- Solo para bases creadas antes de este cambio. Se ejecuta una sola vez:
-- repetirlo da el error "Duplicate column name" y no cambia nada.
-- Los pagos anteriores quedan como SIMULADOR, que era lo único que existía.
ALTER TABLE impulso90.pagos
  MODIFY metodo ENUM('QR','TARJETA','YAPE','MERCADO_PAGO') NOT NULL,
  ADD COLUMN pasarela ENUM('SIMULADOR','MERCADO_PAGO') NOT NULL DEFAULT 'SIMULADOR' AFTER metodo, -- quién cobró
  ADD COLUMN cuotas TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER pasarela;
