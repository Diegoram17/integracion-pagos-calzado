# Impulso 90

> Proyecto educativo: imágenes referenciales generadas con IA, sin ventas reales ni relación con las marcas mencionadas.

Tienda web de zapatillas de running hecha con CodeIgniter 3. El objetivo es
aprender a integrar pagos con QR y tarjeta cuidando el stock, los precios y la
seguridad.

**Tienda en línea:** https://integracion-pagos-calzado-production.up.railway.app

La primera visita puede demorar, porque el servidor se duerme cuando nadie lo
usa. Si no carga, espera unos segundos y recarga. Usa datos inventados para
probar la compra.

![Portada con el catálogo y sus filtros](docs/capturas/portada.png)

![Página de un producto](docs/capturas/producto.png)

## Estado

- [x] Catálogo con filtros por género, talla, marca, categoría y precio
- [x] Detalle del producto con varias vistas y foto ampliada
- [x] Carro con panel lateral
- [x] Compra en tres pasos: carro, datos y pago
- [x] Tienda publicada en Railway, con HTTPS
- [ ] Pago con QR (simulador)
- [ ] Pago con tarjeta (simulador)
- [ ] Reserva de stock por 5 minutos al iniciar el pago
- [ ] Confirmación del pago por webhook firmado
- [ ] Panel del administrador

Hoy los pedidos se crean y quedan en `PENDIENTE`. Los botones de pago se ven,
pero todavía están desactivados.

## Tecnologías

PHP 8.2, CodeIgniter 3.1.13, MySQL o MariaDB, Bootstrap 5 y JavaScript sin
frameworks. En internet, Docker y Railway.

## Arquitectura

```mermaid
flowchart LR
  C[Navegador] -->|HTTPS| T[Tienda: Apache y PHP en Docker]
  T -->|red privada| B[(MySQL)]
  G[GitHub: main] -->|despliegue automático| T
```

El mismo código funciona en XAMPP y en Railway. Lo que cambia entre ambos
llega en variables de entorno.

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

## Despliegue en Railway

1. Crea un proyecto con un servicio **MySQL** y otro desde este repositorio de
   GitHub. Railway usa el `Dockerfile`.

2. Activa por un momento el acceso público de MySQL e importa
   `database/impulso90.sql` con el usuario `root`. Luego crea un usuario
   limitado para la tienda:

   ```sql
   CREATE USER 'tienda'@'%' IDENTIFIED BY RANDOM PASSWORD;
   GRANT SELECT, INSERT, UPDATE, DELETE ON impulso90.* TO 'tienda'@'%';
   ```

   Guarda la contraseña que muestra MySQL y **quita el acceso público**.

3. Genera el dominio de la tienda y agrega sus variables:

   | Variable | Valor |
   |---|---|
   | `PORT` | `80` |
   | `BASE_URL` | `https://${{RAILWAY_PUBLIC_DOMAIN}}/` |
   | `DB_HOST` | `${{MySQL.MYSQLHOST}}` |
   | `DB_PORT` | `${{MySQL.MYSQLPORT}}` |
   | `DB_NOMBRE` | `impulso90` |
   | `DB_USUARIO` | `tienda` |
   | `DB_CONTRASENA` | La contraseña del paso 2 |
   | `CLAVE_SITIO` | Un texto secreto, largo y al azar |

4. Despliega. Después, cada cambio en `main` actualiza la tienda.

## Pruebas

Con MySQL encendido, desde la carpeta del proyecto:

```
C:\xampp\php\php.exe index.php prueba_reserva
C:\xampp\php\php.exe index.php prueba_qr
```

La primera revisa los totales y la reserva de stock, con seis clientes que
intentan llevarse el último par a la vez. GitHub Actions ejecuta ambas en cada
pull request.

## Decisiones principales

- **El servidor decide el precio y el total.** El navegador solo envía la talla y
  la cantidad.
- **El carro va en una cookie** con la talla y la cantidad. Nombres, precios y
  stock siempre se leen de la base.
- **Los importes se calculan en céntimos enteros**, para evitar errores con
  decimales. Los precios incluyen IGV de 18 %.
- **Los pares se apartan con un `UPDATE` condicional** dentro de una transacción:
  MySQL comprueba y aparta a la vez, así el stock nunca queda negativo.
- **Cada pedido se abre con un token secreto**, no con su número.
- **Los formularios usan protección CSRF** y los textos se escapan al mostrarlos.
- **No se piden ni guardan datos de tarjeta.**
- **Un límite de pedidos por conexión** evita que un programa llene la base.

La revisión completa y los pasos de respaldo están en
[docs/seguridad.md](docs/seguridad.md).

## Dónde está cada cosa

| Carpeta | Contenido |
|---|---|
| `application/controllers` | Tienda, carro y pedido |
| `application/models` | Consultas de productos y pedidos |
| `application/libraries/Carro_compra.php` | Carro guardado en la cookie |
| `application/views` | Páginas |
| `assets` | Estilos, JavaScript y fotos |
| `database` | Tablas y datos iniciales |
| `docs/capturas` | Imágenes de este README |

## Licencia

CodeIgniter usa la licencia MIT, incluida en `license.txt`.
