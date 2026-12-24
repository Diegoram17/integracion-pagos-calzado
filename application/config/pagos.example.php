<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// PLANTILLA: copia este archivo como pagos.php (en esta misma carpeta)
// y pon ahi tus claves. No escribas claves reales aqui:
// este archivo se sube a GitHub; pagos.php no.
// En internet no se edita: los datos llegan en variables de entorno.

// Tarjeta, Yape y Mercado Pago. PRUEBAS usa las claves de abajo; con otro valor
// quedan apagados y la tienda no puede cobrar.
$config['modo_tarjeta'] = getenv('MODO_TARJETA') ?: 'APAGADO';

// Minutos que se reservan los pares al iniciar el pago
$config['minutos_reserva'] = 5;

// Mercado Pago: claves de PRUEBA (Tus integraciones > la aplicacion > Credenciales > Prueba).
// La Public Key puede verse en el navegador. El Access Token es secreto: solo lo usa el servidor
$config['mp_public_key'] = getenv('MP_PUBLIC_KEY') ?: '';
$config['mp_access_token'] = getenv('MP_ACCESS_TOKEN') ?: '';

// Clave secreta de los avisos de pago (Tus integraciones > la aplicacion > Webhooks).
// Sin ella no se acepta ningun aviso; el pago se confirma al abrir el pedido
$config['mp_firma_secreta'] = getenv('MP_FIRMA_SECRETA') ?: '';

// Correo del pedido, con la API de Gmail (Google Cloud, permiso gmail.send).
// Usa una cuenta solo para la tienda. Si falta un dato, no se envian correos
$config['gmail_cliente_id'] = getenv('GMAIL_CLIENTE_ID') ?: '';
$config['gmail_cliente_secreto'] = getenv('GMAIL_CLIENTE_SECRETO') ?: '';
$config['gmail_permiso'] = getenv('GMAIL_PERMISO') ?: ''; // refresh token
$config['gmail_remitente'] = getenv('GMAIL_REMITENTE') ?: ''; // la direccion de Gmail
