<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// PLANTILLA: copia este archivo como pagos.php (en esta misma carpeta)
// y pon ahi tus claves. No escribas claves reales aqui:
// este archivo se sube a GitHub; pagos.php no.

// Forma de cobro. Por ahora solo existe SIMULADOR.
$config['modo_qr'] = 'SIMULADOR';
$config['modo_tarjeta'] = 'SIMULADOR';

// Minutos que se reservan los pares al iniciar el pago
$config['minutos_reserva'] = 5;
