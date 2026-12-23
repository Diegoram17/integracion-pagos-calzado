-- Base de datos de Impulso 90
-- PROYECTO EDUCATIVO: sin ventas reales ni relación con las marcas mencionadas.
-- Marcas y modelos son reales; los precios y el stock son inventados.
-- Importar una sola vez desde phpMyAdmin.

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS impulso90
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE impulso90;

-- Administradores del panel
CREATE TABLE usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(100) NOT NULL,
  usuario VARCHAR(50) NOT NULL,
  contrasena VARCHAR(255) NOT NULL, -- aquí va el hash, nunca el texto real
  activo TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_usuarios_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Marcas que vende la tienda
CREATE TABLE marcas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(50) NOT NULL,
  logo VARCHAR(100) NULL, -- archivo dentro de assets/img/marcas
  PRIMARY KEY (id),
  UNIQUE KEY uk_marcas_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Modelos de zapatillas. El precio ya incluye IGV
CREATE TABLE productos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  marca_id INT UNSIGNED NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  descripcion VARCHAR(255) NULL, -- breve, para el catálogo
  detalle TEXT NULL, -- texto más largo, para la página del producto
  superficie VARCHAR(50) NULL,
  amortiguacion VARCHAR(20) NULL,
  categoria VARCHAR(30) NOT NULL,
  precio DECIMAL(10,2) NOT NULL,
  imagen VARCHAR(100) NULL, -- archivo dentro de assets/img/productos
  activo TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_productos_marca_nombre (marca_id, nombre),
  CONSTRAINT fk_productos_marca FOREIGN KEY (marca_id) REFERENCES marcas (id),
  CONSTRAINT ck_productos_precio CHECK (precio > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stock de cada talla. Disponible = stock - reservado
CREATE TABLE producto_tallas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  producto_id INT UNSIGNED NOT NULL,
  genero ENUM('VARON','DAMA') NOT NULL,
  talla TINYINT UNSIGNED NOT NULL,
  stock INT UNSIGNED NOT NULL DEFAULT 0, -- pares en el almacén
  reservado INT UNSIGNED NOT NULL DEFAULT 0, -- pares apartados por pagos en curso
  PRIMARY KEY (id),
  -- La talla 39 existe para varón y para dama
  UNIQUE KEY uk_tallas_producto_genero_talla (producto_id, genero, talla),
  CONSTRAINT fk_tallas_producto FOREIGN KEY (producto_id) REFERENCES productos (id),
  CONSTRAINT ck_tallas_rango CHECK (
    (genero = 'VARON' AND talla BETWEEN 39 AND 44)
    OR (genero = 'DAMA' AND talla BETWEEN 35 AND 39)
  ),
  CONSTRAINT ck_tallas_reservado CHECK (reservado <= stock)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Compras de los clientes. Las fechas las escribe PHP, con hora de Lima
CREATE TABLE pedidos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo VARCHAR(30) NOT NULL,
  token CHAR(64) NOT NULL, -- clave secreta para ver el pedido
  nombre VARCHAR(100) NOT NULL,
  correo VARCHAR(150) NOT NULL,
  telefono VARCHAR(20) NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  igv DECIMAL(10,2) NOT NULL, -- ya está incluido en el total
  moneda CHAR(3) NOT NULL DEFAULT 'PEN',
  estado ENUM('PENDIENTE','PAGADO','CANCELADO') NOT NULL DEFAULT 'PENDIENTE',
  -- Solo se liberan pares al pasar de ACTIVA a LIBERADA, así ocurre una sola vez
  reserva_estado ENUM('SIN_RESERVA','ACTIVA','LIBERADA','CONSUMIDA') NOT NULL DEFAULT 'SIN_RESERVA',
  reserva_vence_en DATETIME NULL,
  creado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_pedidos_codigo (codigo),
  UNIQUE KEY uk_pedidos_token (token),
  KEY ix_pedidos_reserva (reserva_estado, reserva_vence_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pares de cada pedido (copia los datos del momento de la compra)
CREATE TABLE detalle_pedido (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pedido_id INT UNSIGNED NOT NULL,
  producto_talla_id INT UNSIGNED NOT NULL,
  marca VARCHAR(50) NOT NULL,
  nombre_producto VARCHAR(100) NOT NULL,
  genero ENUM('VARON','DAMA') NOT NULL,
  talla TINYINT UNSIGNED NOT NULL,
  cantidad INT UNSIGNED NOT NULL,
  precio DECIMAL(10,2) NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_detalle_pedido_talla (pedido_id, producto_talla_id),
  CONSTRAINT fk_detalle_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id),
  CONSTRAINT fk_detalle_talla FOREIGN KEY (producto_talla_id) REFERENCES producto_tallas (id),
  CONSTRAINT ck_detalle_cantidad CHECK (cantidad > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Intentos de pago de cada pedido
CREATE TABLE pagos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pedido_id INT UNSIGNED NOT NULL,
  metodo ENUM('QR','TARJETA','YAPE','MERCADO_PAGO') NOT NULL,
  pasarela ENUM('SIMULADOR','MERCADO_PAGO') NOT NULL DEFAULT 'SIMULADOR', -- quién cobró
  cuotas TINYINT UNSIGNED NOT NULL DEFAULT 1,
  referencia VARCHAR(64) NOT NULL, -- código que crea la tienda
  codigo_externo VARCHAR(100) NULL, -- código que da la pasarela
  transaccion VARCHAR(100) NULL,
  monto DECIMAL(10,2) NOT NULL,
  moneda CHAR(3) NOT NULL DEFAULT 'PEN',
  estado ENUM('PENDIENTE','PAGADO','RECHAZADO','EN_REVISION','VENCIDO','ANULADO','ERROR') NOT NULL DEFAULT 'PENDIENTE',
  motivo VARCHAR(255) NULL,
  creado_en DATETIME NOT NULL,
  vence_en DATETIME NULL,
  pagado_en DATETIME NULL,
  respuesta TEXT NULL, -- respuesta de la pasarela, sin datos de tarjeta
  PRIMARY KEY (id),
  UNIQUE KEY uk_pagos_referencia (referencia),
  UNIQUE KEY uk_pagos_metodo_codigo (metodo, codigo_externo),
  KEY ix_pagos_vencimiento (estado, vence_en),
  CONSTRAINT fk_pagos_pedido FOREIGN KEY (pedido_id) REFERENCES pedidos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos (webhooks) recibidos. La clave única evita procesar uno dos veces
CREATE TABLE eventos_pago (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pasarela VARCHAR(30) NOT NULL,
  evento_id VARCHAR(100) NOT NULL,
  pago_id INT UNSIGNED NULL,
  contenido TEXT NOT NULL, -- sin datos de tarjeta
  recibido_en DATETIME NOT NULL,
  procesado_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_eventos_pasarela_evento (pasarela, evento_id),
  CONSTRAINT fk_eventos_pago FOREIGN KEY (pago_id) REFERENCES pagos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pedidos recientes de cada conexión, para limitar los abusos
CREATE TABLE intentos_pedido (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  huella CHAR(64) NOT NULL, -- resumen de la IP, nunca la IP
  creado_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY ix_intentos_huella (huella, creado_en),
  KEY ix_intentos_creado (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Imita a una pasarela. Sin llaves foráneas: una real sería externa
CREATE TABLE simulador_pasarela (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  metodo ENUM('QR','TARJETA') NOT NULL,
  codigo VARCHAR(100) NOT NULL,
  monto DECIMAL(10,2) NOT NULL,
  moneda CHAR(3) NOT NULL DEFAULT 'PEN',
  estado ENUM('PENDIENTE','PAGADO','RECHAZADO','EN_REVISION','ANULADO') NOT NULL DEFAULT 'PENDIENTE',
  transaccion VARCHAR(100) NULL,
  pagado_en DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_simulador_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Datos iniciales
-- logo queda en NULL: no usamos logos de las marcas
INSERT INTO marcas (id, nombre) VALUES
  (1, 'Nike'),
  (2, 'Asics'),
  (3, 'Brooks'),
  (4, 'Saucony'),
  (5, 'Adidas'),
  (6, 'Hoka'),
  (7, 'New Balance');

INSERT INTO productos (id, marca_id, nombre, descripcion, categoria, precio) VALUES
  (1, 1, 'Pegasus 41', 'Zapatilla versátil para entrenar todos los días.', 'Running', 549.90),
  (2, 2, 'Gel-Nimbus 26', 'Mucha amortiguación para correr distancias largas.', 'Running', 699.90),
  (3, 3, 'Ghost 16', 'Pisada suave para entrenamientos en asfalto.', 'Running', 599.90),
  (4, 4, 'Peregrine 14', 'Buen agarre para correr en cerros y senderos.', 'Trail', 579.90),
  (5, 5, 'Samba OG', 'Estilo clásico para usar en la ciudad.', 'Urbana', 449.90),
  (6, 1, 'Vomero 17', 'Amortiguación suave para rodajes tranquilos.', 'Running', 649.90),
  (7, 2, 'Novablast 4', 'Pisada con rebote para entrenamientos ágiles.', 'Running', 599.90),
  (8, 3, 'Adrenaline GTS 23', 'Soporte y estabilidad para el entrenamiento diario.', 'Running', 619.90),
  (9, 4, 'Ride 17', 'Cómoda y equilibrada para sumar kilómetros.', 'Running', 569.90),
  (10, 5, 'Adizero Boston 12', 'Ligera para entrenamientos a ritmo rápido.', 'Running', 629.90),
  (11, 6, 'Clifton 9', 'Ligera y acolchada para correr con comodidad.', 'Running', 639.90),
  (12, 7, '574', 'Diseño retro para el uso diario.', 'Urbana', 429.90);

-- Más información para la página de cada producto
UPDATE productos p
JOIN (
  SELECT 1 AS id, 'Asfalto' AS superficie, 'Media' AS amortiguacion, 'Una zapatilla equilibrada para quien corre varias veces por semana. Responde bien en rodajes suaves y también cuando quieres subir un poco el ritmo.' AS detalle
  UNION ALL SELECT 2, 'Asfalto', 'Alta', 'Pensada para distancias largas y días de recuperación. Su amortiguación abundante suaviza cada pisada y ayuda a terminar el entrenamiento con las piernas más frescas.'
  UNION ALL SELECT 3, 'Asfalto', 'Media', 'Una opción cómoda y predecible para el entrenamiento diario. Funciona tanto para empezar a correr como para sumar kilómetros sin complicarte.'
  UNION ALL SELECT 4, 'Tierra y senderos', 'Media', 'Hecha para salir del asfalto. Su suela con tacos da agarre en subidas, bajadas y terreno suelto, y la puntera protege de las piedras.'
  UNION ALL SELECT 5, 'Ciudad', 'Baja', 'Un clásico de perfil bajo para todos los días. Combina con jean o ropa deportiva y es fácil de llevar, aunque no está pensada para correr.'
  UNION ALL SELECT 6, 'Asfalto', 'Alta', 'Comodidad como prioridad. Es ideal para rodajes tranquilos y para quien pasa muchas horas de pie y busca una pisada suave.'
  UNION ALL SELECT 7, 'Asfalto', 'Alta', 'Una zapatilla divertida, con una pisada que devuelve energía. Va bien en rodajes diarios y en entrenamientos con cambios de ritmo.'
  UNION ALL SELECT 8, 'Asfalto', 'Media', 'Da soporte adicional a quien siente que el pie se va hacia adentro al correr. Mantiene una pisada estable sin perder comodidad.'
  UNION ALL SELECT 9, 'Asfalto', 'Media', 'Cómoda y versátil, para quien busca un solo par para casi todo: rodajes, caminatas largas y alguna carrera de fin de semana.'
  UNION ALL SELECT 10, 'Asfalto', 'Media', 'Orientada a entrenamientos rápidos y carreras. Es ligera y acompaña bien los cambios de ritmo y las series.'
  UNION ALL SELECT 11, 'Asfalto', 'Alta', 'Mucha amortiguación con poco peso. Una buena opción para rodajes largos y también para caminar todo el día.'
  UNION ALL SELECT 12, 'Ciudad', 'Media', 'Estilo retro para el uso diario. Es cómoda para caminar por la ciudad y combina con casi todo, aunque no está pensada para correr.'
) d ON d.id = p.id
SET p.superficie = d.superficie, p.amortiguacion = d.amortiguacion, p.detalle = d.detalle;

-- Nombre de cada foto: marca-modelo.webp, por ejemplo nike-pegasus-41.webp
UPDATE productos p
JOIN marcas m ON m.id = p.marca_id
SET p.imagen = CONCAT(REPLACE(LOWER(CONCAT(m.nombre, '-', p.nombre)), ' ', '-'), '.webp');

-- 12 modelos x (6 tallas de varón + 5 de dama) = 132 filas, con 5 pares cada una
INSERT INTO producto_tallas (producto_id, genero, talla, stock)
SELECT p.id, t.genero, t.talla, 5
FROM productos p
CROSS JOIN (
  SELECT 'VARON' AS genero, 39 AS talla
  UNION ALL SELECT 'VARON', 40
  UNION ALL SELECT 'VARON', 41
  UNION ALL SELECT 'VARON', 42
  UNION ALL SELECT 'VARON', 43
  UNION ALL SELECT 'VARON', 44
  UNION ALL SELECT 'DAMA', 35
  UNION ALL SELECT 'DAMA', 36
  UNION ALL SELECT 'DAMA', 37
  UNION ALL SELECT 'DAMA', 38
  UNION ALL SELECT 'DAMA', 39
) t
ORDER BY p.id, t.genero, t.talla;

-- Nike Pegasus 41, varón 42: último par
UPDATE producto_tallas SET stock = 1
WHERE producto_id = 1 AND genero = 'VARON' AND talla = 42;

-- Brooks Ghost 16, varón 40: agotado
UPDATE producto_tallas SET stock = 0
WHERE producto_id = 3 AND genero = 'VARON' AND talla = 40;
