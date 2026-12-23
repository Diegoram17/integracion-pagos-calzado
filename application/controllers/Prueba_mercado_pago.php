<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Comprueba la conexión con Mercado Pago, con claves de prueba y sin tocar la base.
// Solo desde la consola: php index.php prueba_mercado_pago
// No está en GitHub Actions, porque necesita tus claves
class Prueba_mercado_pago extends CI_Controller {

	const API = 'https://api.mercadopago.com/v1/';

	public function __construct()
	{
		parent::__construct();

		if ( ! is_cli())
		{
			show_404();
		}

		$this->config->load('pagos');
	}

	public function index()
	{
		foreach (array('mp_public_key', 'mp_access_token') as $clave)
		{
			$valor = (string) $this->config->item($clave);

			if ($valor === '' OR strpos($valor, 'PEGA_AQUI') === 0)
			{
				echo 'Falta '.$clave.' en application/config/pagos.php'.PHP_EOL;
				exit(1);
			}
		}

		// El nombre del titular decide el resultado: APRO aprueba y OTHE rechaza
		$this->_cobrar('Aprobado, correo común', 'APRO', 'prueba@example.com');
		$codigo = $this->_cobrar('Aprobado, correo @testuser.com', 'APRO', 'comprador@testuser.com');
		$this->_cobrar('Rechazado', 'OTHE', 'comprador@testuser.com');

		if ($codigo !== NULL)
		{
			$this->_mostrar('Consultar la orden aprobada', $this->_llamar('GET', 'orders/'.rawurlencode($codigo)));
		}
	}

	// Pide un token para la tarjeta de prueba y cobra S/ 10.00. Devuelve el código de la orden
	private function _cobrar($caso, $titular, $correo)
	{
		// Tarjeta pública de la documentación. En la tienda, este paso lo hace el
		// navegador directamente con Mercado Pago: el servidor nunca ve la tarjeta
		$tarjeta = $this->_llamar('POST', 'card_tokens?public_key='.rawurlencode($this->config->item('mp_public_key')), array(
			'card_number'      => '5031755734530604',
			'security_code'    => '123',
			'expiration_month' => 11,
			'expiration_year'  => 2030,
			'cardholder'       => array('name' => $titular, 'identification' => array('type' => 'DNI', 'number' => '123456789'))
		), FALSE);

		if (empty($tarjeta['datos']['id']))
		{
			$this->_mostrar($caso.': no se obtuvo el token', $tarjeta);
			return NULL;
		}

		$orden = $this->_llamar('POST', 'orders', array(
			'type'               => 'online',
			'processing_mode'    => 'automatic',
			'external_reference' => 'PRUEBA-'.bin2hex(random_bytes(8)),
			'total_amount'       => '10.00',
			'payer'              => array('email' => $correo),
			'transactions'       => array('payments' => array(array(
				'amount'         => '10.00',
				'payment_method' => array('id' => 'master', 'type' => 'credit_card',
					'token' => $tarjeta['datos']['id'], 'installments' => 1)
			)))
		));

		$this->_mostrar($caso, $orden);
		return isset($orden['datos']['id']) ? $orden['datos']['id'] : NULL;
	}

	// Llama a la API. $con_clave FALSE cuando basta la Public Key
	private function _llamar($metodo, $ruta, $cuerpo = NULL, $con_clave = TRUE)
	{
		$cabeceras = array('Content-Type: application/json');

		if ($con_clave)
		{
			$cabeceras[] = 'Authorization: Bearer '.$this->config->item('mp_access_token');
			$cabeceras[] = 'X-Idempotency-Key: '.bin2hex(random_bytes(16));
		}

		$curl = curl_init(self::API.$ruta);
		curl_setopt_array($curl, array(
			CURLOPT_CUSTOMREQUEST  => $metodo,
			CURLOPT_HTTPHEADER     => $cabeceras,
			CURLOPT_RETURNTRANSFER => TRUE,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT        => 20
		));

		if ($cuerpo !== NULL)
		{
			curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($cuerpo));
		}

		$texto = curl_exec($curl);
		$resultado = array(
			'http'  => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
			'error' => curl_error($curl),
			'datos' => json_decode((string) $texto, TRUE)
		);
		curl_close($curl);

		return $resultado;
	}

	// Muestra la respuesta sin claves ni tokens
	private function _mostrar($caso, $resultado)
	{
		$datos = (array) $resultado['datos'];
		array_walk_recursive($datos, function (&$valor, $campo)
		{
			if (preg_match('/token|key|secret/i', (string) $campo))
			{
				$valor = '(oculto)';
			}
		});

		echo PHP_EOL.'== '.$caso.' (HTTP '.$resultado['http'].') '.$resultado['error'].PHP_EOL
			.json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL;
	}
}
