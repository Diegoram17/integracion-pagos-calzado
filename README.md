# Impulso 90

> Proyecto educativo: imágenes referenciales generadas con IA, sin ventas reales ni relación con las marcas mencionadas.

Tienda web de zapatillas de running hecha con CodeIgniter 3. El objetivo es
aprender a integrar pagos con QR y tarjeta cuidando el stock, los precios y la
seguridad.

## Estado

- [x] Catálogo con filtros por género, talla, marca, categoría y precio
- [x] Detalle del producto con varias vistas y foto ampliada
- [x] Carro con panel lateral
- [x] Compra en tres pasos: carro, datos y pago
- [ ] Pago con QR (simulador)
- [ ] Pago con tarjeta (simulador)
- [ ] Reserva de stock por 5 minutos al iniciar el pago
- [ ] Confirmación del pago por webhook firmado
- [ ] Panel del administrador

Hoy los pedidos se crean y quedan en `PENDIENTE`. Los botones de pago se ven,
pero todavía están desactivados.

## Tecnologías

PHP 8.2, CodeIgniter 3.1.13, MySQL o MariaDB, Bootstrap 5 y JavaScript sin
frameworks.

## Instalación con XAMPP

1. Clona el proyecto dentro de `htdocs`:

   ```
   cd C:\xampp\htdocs
   git clone https://github.com/Diegoram17/integracion-pagos-calzado.git
   ```

2. Inicia Apache y MySQL. En phpMyAdmin, importa `database/impulso90.sql` una
   sola vez. El archivo crea la base `impulso90` con los productos.

3. En `application/config`, copia las plantillas con estos nombres:

   | Plantilla | Copia |
   |---|---|
   | `database.example.php` | `database.php` |
   | `pagos.example.php` | `pagos.php` |

   Si tu MySQL tiene contraseña, escríbela en `database.php`. Git ignora las dos
   copias, así que tus claves no se suben.

4. Abre http://localhost/integracion-pagos-calzado/index.php

Si usas otra carpeta, cambia `base_url` en `application/config/config.php`.

## Decisiones principales

- **El servidor decide el precio y el total.** El navegador solo envía la talla y
  la cantidad.
- **El carro va en una cookie** con la talla y la cantidad. Nombres, precios y
  stock siempre se leen de la base.
- **Los importes se calculan en céntimos enteros**, para evitar errores con
  decimales. Los precios incluyen IGV de 18 %.
- **Cada pedido se abre con un token secreto**, no con su número.
- **Los formularios usan protección CSRF** y los textos se escapan al mostrarlos.
- **No se piden ni guardan datos de tarjeta.**

## Dónde está cada cosa

| Carpeta | Contenido |
|---|---|
| `application/controllers` | Tienda, carro y pedido |
| `application/models` | Consultas de productos y pedidos |
| `application/libraries/Carro_compra.php` | Carro guardado en la cookie |
| `application/views` | Páginas |
| `assets` | Estilos, JavaScript y fotos |
| `database` | Tablas y datos iniciales |

## Licencia

CodeIgniter usa la licencia MIT, incluida en `license.txt`.
