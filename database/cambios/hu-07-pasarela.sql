-- HU 7: pago con Yape y pasarela con la que se creó cada pago.
-- Solo para bases creadas antes de este cambio. Se ejecuta una sola vez:
-- repetirlo da el error "Duplicate column name" y no cambia nada.
-- Los pagos anteriores quedan como SIMULADOR, que era lo único que existía.
ALTER TABLE impulso90.pagos
  MODIFY metodo ENUM('QR','TARJETA','YAPE') NOT NULL,
  ADD COLUMN pasarela ENUM('SIMULADOR','MERCADO_PAGO') NOT NULL DEFAULT 'SIMULADOR' AFTER metodo; -- quién cobró
