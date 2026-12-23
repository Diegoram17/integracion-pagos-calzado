-- HU 7: la tienda ya no cobra con QR ni usa el banco simulado.
-- Solo para bases creadas antes de este cambio. Se ejecuta después de hu-07-pasarela.sql.
-- Los pedidos pagados con QR se conservan. Un QR pendiente se cierra, para poder
-- pagar ese pedido de otra forma
UPDATE impulso90.pagos
SET estado = 'ANULADO', motivo = 'La tienda dejó de cobrar con QR.'
WHERE metodo = 'QR' AND estado = 'PENDIENTE';

DROP TABLE impulso90.simulador_pasarela;
