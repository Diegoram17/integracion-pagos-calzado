# Seguridad del sitio

## Lista de revisión

Revisado el 22 de diciembre de 2026.

| Punto | Resultado |
|---|---|
| HTTP redirige a HTTPS | Cumple, lo hace Railway |
| Cookies `secure` y `HttpOnly` | Cumple |
| `.git`, `.sql` y archivos del proyecto | Responden 403 |
| `application` y `system` | Responden 403 |
| Cabeceras de seguridad | Cumple, están en `.htaccess` |
| Límite de pedidos | 10 cada 10 minutos por conexión; luego responde 429 |
| Página del pedido | No se indexa ni se guarda en caché |
| Registros | Sin consultas SQL, datos del cliente ni token del pedido |
| MySQL | Sin acceso desde internet; la tienda usa un usuario limitado |

El panel de Railway guarda por su cuenta las direcciones visitadas, incluida la
de cada pedido. Solo las ve el dueño del proyecto.

## Límite de pedidos

La tabla `intentos_pedido` no guarda la IP, sino un resumen hecho con la clave
`CLAVE_SITIO`. Los registros de más de 10 minutos se borran con el siguiente
pedido.

Una base creada antes de este cambio necesita
`database/cambios/hu-03-intentos-pedido.sql`.

## Respaldar la base

El respaldo contiene datos de clientes: **guárdalo fuera del proyecto y no lo
subas a GitHub**. Los comandos son para PowerShell, con Docker abierto.

1. Activa por un momento el acceso público de MySQL y anota su dirección.
2. Crea el respaldo. Pide la contraseña de `root`:

   ```powershell
   $servidor = 'direccion.proxy.rlwy.net'
   $puerto = 12345
   New-Item -ItemType Directory -Force C:\respaldos | Out-Null
   docker run --rm -it -v "C:\respaldos:/respaldos" mysql:8.4 mysqldump -h $servidor -P $puerto -u root -p --single-transaction --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 --result-file=/respaldos/impulso90.sql impulso90
   ```

3. **Quita el acceso público.**

Probado el 22 de diciembre de 2026 con la base publicada: se restauraron los 12
productos y el pedido que tenía la tienda.

## Probar el respaldo

Se restaura en un MySQL temporal, nunca sobre la base de la tienda:

```powershell
docker run -d --rm --name prueba-respaldo -e MYSQL_ALLOW_EMPTY_PASSWORD=yes -e MYSQL_DATABASE=prueba -v "C:\respaldos:/respaldos:ro" mysql:8.4
do { Start-Sleep 2; docker exec prueba-respaldo mysqladmin -h 127.0.0.1 ping } until ($LASTEXITCODE -eq 0)
docker exec prueba-respaldo mysql -h 127.0.0.1 --default-character-set=utf8mb4 prueba -e "source /respaldos/impulso90.sql; SELECT COUNT(*) AS productos FROM productos; SELECT COUNT(*) AS pedidos FROM pedidos;"
docker stop prueba-respaldo
```

Debe mostrar 12 productos y la misma cantidad de pedidos que la tienda.
