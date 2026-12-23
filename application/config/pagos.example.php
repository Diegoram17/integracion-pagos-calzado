<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// PLANTILLA: copia este archivo como pagos.php (en esta misma carpeta)
// y pon ahi tus claves. No escribas claves reales aqui:
// este archivo se sube a GitHub; pagos.php no.
// En internet no se edita: los datos llegan en variables de entorno.

// Forma de cobro. QR: solo SIMULADOR.
// Tarjeta: PRUEBAS usa Mercado Pago con las claves de abajo; con otro valor queda apagada.
$config['modo_qr'] = getenv('MODO_QR') ?: 'SIMULADOR';
$config['modo_tarjeta'] = getenv('MODO_TARJETA') ?: 'SIMULADOR';

// Minutos que se reservan los pares al iniciar el pago
$config['minutos_reserva'] = 5;

// Mercado Pago: claves de PRUEBA (Tus integraciones > la aplicacion > Credenciales > Prueba).
// La Public Key puede verse en el navegador. El Access Token es secreto: solo lo usa el servidor
$config['mp_public_key'] = getenv('MP_PUBLIC_KEY') ?: '';
$config['mp_access_token'] = getenv('MP_ACCESS_TOKEN') ?: '';
