-- HU 3: límite de pedidos por conexión.
-- Solo para bases creadas antes de este cambio. Se puede ejecutar más de una vez.
CREATE TABLE IF NOT EXISTS impulso90.intentos_pedido (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  huella CHAR(64) NOT NULL, -- resumen de la IP, nunca la IP
  creado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_intentos_huella (huella, creado_en),
  KEY ix_intentos_creado (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
