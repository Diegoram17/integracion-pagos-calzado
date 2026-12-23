# Impulso 90

[![Pruebas](https://github.com/Diegoram17/integracion-pagos-calzado/actions/workflows/pruebas.yml/badge.svg?branch=main)](https://github.com/Diegoram17/integracion-pagos-calzado/actions/workflows/pruebas.yml)
![PHP 8.2](https://img.shields.io/badge/PHP-8.2-777bb4?logo=php&logoColor=white)
![CodeIgniter 3](https://img.shields.io/badge/CodeIgniter-3.1.13-ef4223?logo=codeigniter&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.4-4479a1?logo=mysql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Railway-2496ed?logo=docker&logoColor=white)

Tienda web de zapatillas de running. El objetivo es aprender a integrar pagos
con QR y tarjeta cuidando tres cosas: que el stock nunca se venda dos veces, que
el precio lo decida el servidor y que ningún pago se confirme sin validarlo.

**[Ver la tienda en línea](https://integracion-pagos-calzado-production.up.railway.app)** · **[Ver el plan de trabajo](https://github.com/users/Diegoram17/projects/5)**

La primera visita puede demorar unos segundos, porque el servidor se duerme
cuando nadie lo usa. Usa datos inventados para probar la compra.

![Portada con el catálogo y sus filtros](docs/capturas/portada.png)

## Contenido

- [Funciones](#funciones)
- [Cómo funciona el pago](#cómo-funciona-el-pago)
- [Arquitectura](#arquitectura)
- [Decisiones técnicas](#decisiones-técnicas)
- [Seguridad](#seguridad)
- [Instalación con XAMPP](#instalación-con-xampp)
- [Despliegue en Railway](#despliegue-en-railway)
- [Pruebas](#pruebas)
- [Estructura](#estructura)

## Funciones

- **Catálogo** con filtros por género, talla, marca, categoría y precio.
- **Producto** con varias vistas, foto ampliada y stock por talla.
- **Carro** con panel lateral. También funciona sin JavaScript.
- **Compra en tres pasos:** carro, datos y pago, con el IGV desglosado.
- **Pago con QR** en un banco simulado, sin mover dinero.
- **Reserva de stock** por 5 minutos al iniciar el pago.

| Producto | Pago con QR |
|---|---|
| ![Página de un producto](docs/capturas/producto.png) | ![Pago con QR, con su importe y el tiempo restante](docs/capturas/pago-qr.png) |

## Cómo funciona el pago

```mermaid
sequenceDiagram
  actor C as Cliente
  participant T as Tienda
  participant B as MySQL
  participant P as Banco simulado
  C->>T: Pagar con QR
  T->>B: Apartar los pares por 5 minutos
  alt No alcanza el stock
    T-->>C: Aviso, sin crear el pago
  else Pares apartados
    T->>B: Guardar el pago PENDIENTE con el total del pedido
    T->>P: Crear un QR por ese importe
    P-->>T: Código e imagen
    T-->>C: QR, importe y hora de vencimiento
  end
```

Un pedido puede tener varios intentos de pago, y cada uno se guarda por
separado. La tienda habla con el banco por medio de una interfaz común
(`Pasarela`), para poder conectar una pasarela real sin rehacer la compra.

## Arquitectura

```mermaid
flowchart LR
  C[Navegador] -->|HTTPS| T[Tienda: Apache y PHP en Docker]
  T -->|red privada| B[(MySQL)]
  T --> I{{Interfaz Pasarela}}
  I --> Q[Banco QR simulado]
  G[GitHub: main] -->|despliegue automático| T
```

| Tecnología | Uso |
|---|---|
| PHP 8.2 y CodeIgniter 3.1.13 | Páginas, reglas de la compra y pagos |
| MySQL o MariaDB | Productos, pedidos, pagos y transacciones |
| Bootstrap 5 y JavaScript sin frameworks | Interfaz |
| Docker y Railway | Publicación de la tienda |
| GitHub Actions | Pruebas en cada pull request |

El mismo código funciona en XAMPP y en Railway. Lo que cambia entre ambos llega
en variables de entorno.

## Decisiones técnicas

| Problema | Solución |
|---|---|
| Dos clientes quieren el último par | Un `UPDATE` condicional dentro de una transacción: MySQL comprueba y aparta a la vez |
| El cliente cierra la página sin pagar | La reserva vence y se libera sola con la siguiente visita |
| Un doble clic en Pagar | El pedido se bloquea un instante y la segunda solicitud recibe el mismo pago |
| Alguien cambia el precio en el navegador | Solo se reciben talla y cantidad; el total sale de la base |
| Errores de redondeo con decimales | Los importes se calculan en céntimos enteros |
| Cambiar de pasarela | Todas cumplen la misma interfaz: crear, consultar y anular |

## Seguridad

- Cada pedido se abre con un token secreto, no con su número.
- Los formularios usan protección CSRF y los textos se escapan al mostrarlos.
- No se piden ni guardan datos de tarjeta.
- Un límite de pedidos por conexión evita que un programa llene la base.
- Las claves van en archivos que Git ignora o en variables de entorno.

La revisión completa y los pasos de respaldo están en
[docs/seguridad.md](docs/seguridad.md).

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

Con MySQL encendido, desde la carpeta del proyecto y de una en una:

```
C:\xampp\php\php.exe index.php prueba_reserva
C:\xampp\php\php.exe index.php prueba_pago
C:\xampp\php\php.exe index.php prueba_qr
```

| Prueba | Qué revisa |
|---|---|
| `prueba_reserva` | Totales, vencimiento y seis clientes a la vez por el último par |
| `prueba_pago` | Importe, falta de stock, fallo del banco y seis clics a la vez |
| `prueba_qr` | El banco simulado |

Usan un producto oculto y borran sus datos al terminar. GitHub Actions las
ejecuta en cada pull request, con la misma imagen de Docker que se publica.

## Estructura

| Carpeta | Contenido |
|---|---|
| `application/controllers` | Tienda, carro, pedido y pruebas de consola |
| `application/models` | Productos, pedidos, reservas y pagos |
| `application/libraries` | Carro, interfaz `Pasarela` y banco simulado |
| `application/views` | Páginas |
| `assets` | Estilos, JavaScript y fotos |
| `database` | Tablas y datos iniciales |
| `docs` | Seguridad y capturas |

## Licencia

CodeIgniter usa la licencia MIT, incluida en `license.txt`.
