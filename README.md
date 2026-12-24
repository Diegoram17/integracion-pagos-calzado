# Impulso 90

[![Pruebas](https://github.com/Diegoram17/integracion-pagos-calzado/actions/workflows/pruebas.yml/badge.svg?branch=main)](https://github.com/Diegoram17/integracion-pagos-calzado/actions/workflows/pruebas.yml)
![PHP 8.2](https://img.shields.io/badge/PHP-8.2-777bb4?logo=php&logoColor=white)
![CodeIgniter 3](https://img.shields.io/badge/CodeIgniter-3.1.13-ef4223?logo=codeigniter&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.4-4479a1?logo=mysql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-Railway-2496ed?logo=docker&logoColor=white)

Tienda web de zapatillas de running. El objetivo es aprender a integrar pagos
con tarjeta, Yape y Mercado Pago cuidando tres cosas: que el stock nunca se venda dos veces, que
el precio lo decida el servidor y que ningún pago se confirme sin validarlo.

**[Ver la tienda en línea](https://integracion-pagos-calzado-production.up.railway.app)** · **[Ver el plan de trabajo](https://github.com/users/Diegoram17/projects/5)**

La primera visita puede demorar unos segundos, porque el servidor se duerme
cuando nadie lo usa. Los pagos están en modo de prueba: usa datos inventados y los
[datos de prueba](#probar-un-pago), nunca una tarjeta real.

![Portada con el catálogo y sus filtros](docs/capturas/portada.png)

## Contenido

- [Funciones](#funciones)
- [Cómo funciona el pago](#cómo-funciona-el-pago)
- [Arquitectura](#arquitectura)
- [Decisiones técnicas](#decisiones-técnicas)
- [Seguridad](#seguridad)
- [Instalación con XAMPP](#instalación-con-xampp)
- [Despliegue en Railway](#despliegue-en-railway)
- [Probar un pago](#probar-un-pago)
- [Pruebas](#pruebas)
- [Estructura](#estructura)

## Funciones

- **Catálogo** con filtros por género, talla, marca, categoría y precio.
- **Producto** con varias vistas, foto ampliada y stock por talla.
- **Carro** con panel lateral. También funciona sin JavaScript.
- **Compra en tres pasos:** carro, datos y pago, con el IGV desglosado.
- **Tarjeta** de crédito o débito dentro de la tienda, hasta en 12 cuotas.
- **Yape** con el celular y el código de aprobación, hasta S/ 2000.
- **Mercado Pago** en su propia página, con regreso a la tienda.
- **Correo de confirmación** con el resumen y el enlace del pedido.
- **Reserva de stock** por 5 minutos al iniciar el pago.

| Producto | Pago |
|---|---|
| ![Página de un producto](docs/capturas/producto.png) | ![Paso Pago con sus tres formas de pago y Yape desplegado](docs/capturas/pago.png) |

## Cómo funciona el pago

```mermaid
sequenceDiagram
  actor C as Cliente
  participant T as Tienda
  participant B as MySQL
  participant P as Mercado Pago
  C->>P: Datos de la tarjeta o de Yape
  P-->>C: Token de un solo uso
  C->>T: Pagar, solo con el token
  T->>B: Apartar los pares por 5 minutos
  alt No alcanza el stock
    T-->>C: Aviso, sin crear el pago
  else Pares apartados
    T->>B: Guardar el pago PENDIENTE con el total del pedido
    T->>P: Cobrar ese importe
    P-->>T: Resultado
    alt Aprobado, con el mismo importe y moneda
      T->>B: Pago y pedido PAGADO, y descontar el stock
      T-->>C: Pago confirmado
    else Rechazado
      T->>B: Pago RECHAZADO y liberar los pares
      T-->>C: Motivo, y puede intentar de nuevo
    end
  end
```

Con la opción **Mercado Pago**, el cliente paga en la página de la pasarela y
luego vuelve. La tienda no confía en la dirección de regreso: le pregunta a
Mercado Pago si el pago se hizo.

Si el cliente paga y cierra la página, Mercado Pago avisa directamente a la tienda
(webhook). La tienda comprueba la firma del aviso y consulta la orden: nunca toma
del aviso el estado ni el importe.

Un pedido puede tener varios intentos de pago, y cada uno se guarda por
separado. Una sola función, `confirmar()`, puede marcar un pago como `PAGADO`.

## Arquitectura

```mermaid
flowchart LR
  C[Navegador] -->|HTTPS| T[Tienda: Apache y PHP en Docker]
  T -->|red privada| B[(MySQL)]
  T --> I{{Interfaz Pasarela}}
  I --> P[Mercado Pago, API de Orders]
  C -->|datos de tarjeta y Yape| P
  P -->|aviso firmado| T
  T -->|correo del pedido| M[API de Gmail]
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
| El cliente paga y cierra la página | Mercado Pago avisa a la tienda, que comprueba la firma y consulta la orden |
| El mismo aviso llega varias veces | Una clave única lo registra una sola vez, y un pago confirmado no se vuelve a procesar |
| El correo falla o llega un aviso repetido | Se envía después de guardar el pago y una sola vez por pedido; si falla, el pedido sigue PAGADO |
| Se corta la conexión después de cobrar | El pago queda PENDIENTE y se busca en Mercado Pago por su referencia; no se cobra otra vez |
| Llega un pago cuando la reserva ya venció | Vuelve a tomar los pares si hay stock; si no, queda en revisión |
| Usan la tienda para probar tarjetas robadas | Cada pedido admite cinco rechazos |
| Errores de redondeo con decimales | Los importes se calculan en céntimos enteros |
| Cambiar de pasarela | Todas cumplen la misma interfaz: crear, consultar y anular |

## Seguridad

- Cada pedido se abre con un token secreto, no con su número.
- Los formularios usan protección CSRF y los textos se escapan al mostrarlos.
- Los datos de la tarjeta se escriben en campos de Mercado Pago y no pasan por el
  servidor de la tienda. El celular y el código de Yape tampoco.
- Los avisos de pago llevan una firma HMAC-SHA256. Es la única dirección sin CSRF.
- El correo no incluye el nombre que escribió el comprador, para que nadie use la
  tienda para enviar mensajes a otros.
- Un pago se confirma solo si coinciden la orden, el importe y la moneda.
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

4. En [Mercado Pago Developers](https://www.mercadopago.com.pe/developers), crea
   una aplicación que use la API de Orders y copia sus credenciales **de prueba**
   en `pagos.php`:

   | Opción | Valor |
   |---|---|
   | `modo_tarjeta` | `PRUEBAS` |
   | `mp_public_key` | Public Key de prueba |
   | `mp_access_token` | Access Token de prueba |

   `mp_firma_secreta` puede quedar vacía: Mercado Pago no puede avisar a una tienda
   local, y el pago se confirma al volver al pedido.

   Sin las claves la tienda funciona, pero avisa que los pagos no están disponibles.

5. Abre http://localhost/integracion-pagos-calzado/index.php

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
   | `MODO_TARJETA` | `PRUEBAS` |
   | `MP_PUBLIC_KEY` | Public Key de prueba |
   | `MP_ACCESS_TOKEN` | Access Token de prueba |
   | `MP_FIRMA_SECRETA` | Clave secreta de los avisos, del paso 5 |
   | `GMAIL_CLIENTE_ID` | ID de cliente de Google, del paso 6 |
   | `GMAIL_CLIENTE_SECRETO` | Secreto de ese cliente |
   | `GMAIL_PERMISO` | Permiso de larga duración (refresh token) |
   | `GMAIL_REMITENTE` | Dirección de Gmail de la tienda |

4. Despliega. Después, cada cambio en `main` actualiza la tienda.

5. En Mercado Pago, abre la aplicación y entra a **Webhooks**. En modo de prueba,
   escribe `https://TU-DOMINIO/index.php/aviso/mercado_pago`, elige el evento
   **Order (Mercado Pago)** y guarda. Copia la clave secreta en `MP_FIRMA_SECRETA`.

6. Para el correo, usa una cuenta de Gmail solo para la tienda. En Google Cloud,
   activa la API de Gmail, crea un cliente OAuth y autorízalo solo con el permiso
   `gmail.send`. Pasa la app a producción antes de autorizarla: en modo de prueba,
   el permiso vence a los 7 días. Google pide para eso la dirección de la tienda y la
   de su política de privacidad, `/index.php/privacidad`. Sin estos datos, la tienda no envía correos.

Una base creada antes de estos cambios necesita los archivos de
`database/cambios`, en este orden y con el usuario `root`:

| Archivo | Cuándo |
|---|---|
| `hu-03-intentos-pedido.sql` | Antes de publicar |
| `hu-07-pasarela.sql` | Antes de publicar |
| `hu-07-quitar-qr.sql` | Después de publicar |
| `hu-18-correo.sql` | Antes de publicar |

## Probar un pago

| Forma de pago | Datos | Resultado |
|---|---|---|
| Tarjeta | `5031 7557 3453 0604`, 11/30, código 123, DNI 12345678, titular `APRO` | Aprobado |
| Tarjeta | La misma, con titular `FUND` | Rechazado por saldo |
| Yape | Celular `111111111`, código `123456` | Aprobado |
| Yape | Celular `111111113`, código `123456` | Rechazado por saldo |

Para la opción Mercado Pago, usa una ventana privada: su página no acepta que una
cuenta real pague una orden de prueba.

## Pruebas

Con MySQL encendido, desde la carpeta del proyecto y de una en una:

```
C:\xampp\php\php.exe index.php prueba_reserva
C:\xampp\php\php.exe index.php prueba_pago
C:\xampp\php\php.exe index.php prueba_correo
C:\xampp\php\php.exe index.php prueba_mercado_pago
```

| Prueba | Qué revisa |
|---|---|
| `prueba_reserva` | Totales, vencimiento y seis clientes a la vez por el último par |
| `prueba_pago` | Cobros, rechazos, importes distintos, avisos falsos o repetidos y seis clics a la vez, sin internet |
| `prueba_correo` | Contenido del correo, envío único y fallos, sin enviar nada |
| `prueba_mercado_pago` | Cobros reales en el modo de prueba; necesita internet y las claves |

Usan un producto oculto y borran sus datos al terminar. GitHub Actions
ejecuta las tres primeras en cada pull request, con la misma imagen de Docker que se
publica.

## Estructura

| Carpeta | Contenido |
|---|---|
| `application/controllers` | Tienda, carro, pedido, avisos de pago y pruebas de consola |
| `application/models` | Productos, pedidos, reservas y pagos |
| `application/libraries` | Carro, interfaz `Pasarela`, Mercado Pago, firma de los avisos y correo |
| `application/views` | Páginas y correo |
| `assets` | Estilos, JavaScript y fotos |
| `database` | Tablas y datos iniciales |
| `docs` | Seguridad y capturas |

## Licencia

CodeIgniter usa la licencia MIT, incluida en `license.txt`.
