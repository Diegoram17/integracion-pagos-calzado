<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Pasarela.php';

// Cobros con Mercado Pago (API de Orders). Traduce sus respuestas a las que usa
// la tienda. No conoce los pedidos ni decide si un pago queda PAGADO
class Mercado_pago implements Pasarela {

	const API = 'https://api.mercadopago.com/v1/';
	const SITIO = 'www.mercadopago.com.pe';

	private $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->config->load('pagos');
	}

	// Cobra con el token que creó el navegador; aquí nunca llega el número de tarjeta.
	// $medio: token, marca, tipo, cuotas y correo. El vencimiento lo controla la tienda.
	// Si falla, 'incierto' TRUE significa que el cobro pudo haberse hecho
	public function crear($referencia, $monto, $moneda, $vence_en, $medio = array())
	{
		if ($this->CI->config->item('modo_tarjeta') !== 'PRUEBAS' OR (string) $this->CI->config->item('mp_access_token') === '')
		{
			return $this->_respuesta(FALSE, 'El pago con tarjeta no está configurado.', array('incierto' => FALSE));
		}

		// La referencia es también la clave que evita cobrar dos veces el mismo pago
		$respuesta = $this->_llamar('POST', 'orders', array(
			'type'               => 'online',
			'processing_mode'    => 'automatic',
			'external_reference' => $referencia,
			'total_amount'       => $monto,
			'payer'              => array('email' => $medio['correo']),
			'transactions'       => array('payments' => array(array(
				'amount'         => $monto,
				'payment_method' => array(
					'id'           => $medio['marca'],
					'type'         => $medio['tipo'],
					'token'        => $medio['token'],
					'installments' => $medio['cuotas']
				)
			)))
		), $referencia);

		// Un rechazo llega como 402, con la orden dentro de 'data'
		$orden = $respuesta['http'] === 402 && isset($respuesta['datos']['data']) ? $respuesta['datos']['data'] : $respuesta['datos'];

		if (in_array($respuesta['http'], array(200, 201, 402), TRUE) && isset($orden['id']))
		{
			return $this->_respuesta(TRUE, 'Orden creada.', $this->_traducir($orden));
		}

		// Un error 4xx indica que no aceptó la orden. 408 y 409 no lo aseguran
		$rechazo_claro = $respuesta['http'] >= 400 && $respuesta['http'] < 500 && ! in_array($respuesta['http'], array(402, 408, 409), TRUE);
		$codigo = isset($respuesta['datos']['errors'][0]['code']) ? $respuesta['datos']['errors'][0]['code'] : 'sin detalle';

		return $this->_respuesta(FALSE, 'Mercado Pago no creó la orden: HTTP '.$respuesta['http'].', '.$codigo.'.',
			array('incierto' => ! $respuesta['sin_enviar'] && ! $rechazo_claro));
	}

	// Crea una orden que el cliente paga en la página de Mercado Pago. Devuelve
	// 'codigo' y 'enlace'. $retorno es la página de la tienda a la que vuelve
	public function crear_enlace($referencia, $monto, $vence_en, $titulo, $correo, $retorno)
	{
		if ((string) $this->CI->config->item('mp_access_token') === '' OR $this->CI->config->item('modo_tarjeta') !== 'PRUEBAS')
		{
			return $this->_respuesta(FALSE, 'Mercado Pago no está configurado.');
		}

		$respuesta = $this->_llamar('POST', 'orders', array(
			'type'               => 'online',
			'processing_mode'    => 'manual', // la orden espera a que el cliente pague
			'external_reference' => $referencia,
			'total_amount'       => $monto,
			'expiration_time'    => 'PT'.max(1, strtotime($vence_en) - time()).'S', // lo que queda de la reserva
			'payer'              => array('email' => $correo),
			'items'              => array(array('title' => $titulo, 'unit_price' => $monto, 'quantity' => 1)),
			'config'             => array(
				'online'         => array('success_url' => $retorno, 'failure_url' => $retorno, 'pending_url' => $retorno, 'auto_return' => 'all'),
				// Sin efectivo, banca ni agentes: tardan más que la reserva
				'payment_method' => array('not_allowed_types' => array('ticket', 'atm', 'bank_transfer'), 'max_installments' => 12)
			)
		), $referencia);

		$orden = $respuesta['datos'];

		if ( ! in_array($respuesta['http'], array(200, 201), TRUE) OR empty($orden['id']) OR empty($orden['checkout_url']))
		{
			return $this->_respuesta(FALSE, 'Mercado Pago no creó la orden: HTTP '.$respuesta['http'].'.');
		}

		// El cliente solo puede ser enviado a Mercado Pago
		if (parse_url($orden['checkout_url'], PHP_URL_SCHEME) !== 'https' OR parse_url($orden['checkout_url'], PHP_URL_HOST) !== self::SITIO)
		{
			$this->anular($orden['id']);
			return $this->_respuesta(FALSE, 'El enlace de pago no es de Mercado Pago.');
		}

		return $this->_respuesta(TRUE, 'Orden creada.', array('codigo' => $orden['id'], 'enlace' => $orden['checkout_url']));
	}

	public function consultar($codigo)
	{
		$respuesta = $this->_llamar('GET', 'orders/'.rawurlencode($codigo));

		return $respuesta['http'] === 200 && isset($respuesta['datos']['id'])
			? $this->_respuesta(TRUE, 'Consulta correcta.', $this->_traducir($respuesta['datos']))
			: $this->_respuesta(FALSE, 'Mercado Pago no respondió la consulta.', array('no_existe' => $respuesta['http'] === 404));
	}

	// Busca una orden por la referencia de la tienda, cuando se cortó la conexión y no
	// se recibió su código. Si no existe, responde con exito TRUE y estado NO_EXISTE
	public function buscar($referencia, $creado_en)
	{
		$creado = strtotime($creado_en);
		$respuesta = $this->_llamar('GET', 'orders?'.http_build_query(array(
			'external_reference' => $referencia,
			'begin_date'         => gmdate('Y-m-d\TH:i:s\Z', $creado - 3600),
			'end_date'           => gmdate('Y-m-d\TH:i:s\Z', $creado + 86400)
		)));

		if ($respuesta['http'] !== 200 OR ! isset($respuesta['datos']['data']) OR ! is_array($respuesta['datos']['data']))
		{
			return $this->_respuesta(FALSE, 'Mercado Pago no respondió la búsqueda.');
		}

		foreach ($respuesta['datos']['data'] as $orden)
		{
			if ($orden['external_reference'] === $referencia)
			{
				return $this->_respuesta(TRUE, 'Orden encontrada.', $this->_traducir($orden));
			}
		}

		return $this->_respuesta(TRUE, 'La orden no existe.', array('estado' => 'NO_EXISTE'));
	}

	public function anular($codigo)
	{
		$respuesta = $this->_llamar('POST', 'orders/'.rawurlencode($codigo).'/cancel', NULL, 'ANULAR-'.$codigo);

		return $this->_respuesta($respuesta['http'] === 200, $respuesta['http'] === 200 ? 'Orden anulada.' : 'No se pudo anular la orden.');
	}

	// Convierte una orden en los datos que usa la tienda
	private function _traducir($orden)
	{
		$pago = array();

		// En la página de Mercado Pago puede haber varios intentos: importa el aprobado, o el último
		foreach (isset($orden['transactions']['payments']) ? $orden['transactions']['payments'] : array() as $intento)
		{
			$pago = $intento;
			if (isset($pago['status']) && $pago['status'] === 'processed') break;
		}

		$detalle = isset($pago['status_detail']) ? $pago['status_detail'] : '';
		$con_yape = isset($pago['payment_method']['id']) && $pago['payment_method']['id'] === 'yape';

		// Solo se da por pagado o rechazado lo que se conoce; lo demás sigue pendiente
		$estado = 'PENDIENTE';

		if ($orden['status'] === 'processed' && $orden['status_detail'] === 'accredited')
		{
			$estado = 'PAGADO';
		}
		elseif (in_array($orden['status'], array('canceled', 'expired'), TRUE) OR ($orden['status'] === 'failed' && $orden['status_detail'] === 'expired'))
		{
			$estado = 'ANULADO';
		}
		elseif ($orden['status'] === 'failed')
		{
			$estado = 'RECHAZADO';
		}

		return array(
			'codigo'      => $orden['id'],
			'referencia'  => $orden['external_reference'],
			'estado'      => $estado,
			'monto'       => isset($orden['total_paid_amount']) ? $orden['total_paid_amount'] : NULL, // lo cobrado, no lo pedido
			'moneda'      => isset($orden['currency']) ? $orden['currency'] : NULL,
			'transaccion' => isset($pago['id']) ? $pago['id'] : NULL,
			'pagado_en'   => date('Y-m-d H:i:s', isset($orden['last_updated_date']) ? strtotime($orden['last_updated_date']) : time()),
			'motivo'      => $estado === 'RECHAZADO' ? $this->_motivo($detalle, $con_yape) : NULL
		);
	}

	// Explica un rechazo al cliente
	private function _motivo($detalle, $con_yape)
	{
		if ($con_yape)
		{
			$motivos = array(
				'insufficient_amount'         => 'Tu Yape no tiene saldo suficiente.',
				'amount_limit_exceeded'       => 'El importe supera tu límite de Yape.',
				'required_call_for_authorize' => 'Yape pide que autorices la compra. Revisa tu app e intenta de nuevo.',
				'bad_filled_card_data'        => 'Revisa tu celular y genera un código nuevo en Yape.',
				'invalid_card_token'          => 'Genera un código nuevo en Yape e intenta otra vez.',
				'max_attempts_exceeded'       => 'Superaste los intentos permitidos en Yape. Usa otra forma de pago.'
			);

			return isset($motivos[$detalle]) ? $motivos[$detalle] : 'Yape rechazó el pago. Prueba con otra forma de pago.';
		}

		$motivos = array(
			'insufficient_amount'         => 'La tarjeta no tiene saldo suficiente.',
			'card_insufficient_amount'    => 'La tarjeta no tiene saldo suficiente.',
			'amount_limit_exceeded'       => 'El importe supera el límite permitido.',
			'required_call_for_authorize' => 'Tu banco pide que autorices la compra. Llámalo e intenta de nuevo.',
			'card_disabled'               => 'La tarjeta no está habilitada. Consulta con tu banco.',
			'bad_filled_card_data'        => 'Revisa los datos de la tarjeta.',
			'invalid_card_token'          => 'Vuelve a escribir los datos de la tarjeta.',
			'max_attempts_exceeded'       => 'Superaste los intentos permitidos. Usa otra tarjeta.'
		);

		return isset($motivos[$detalle]) ? $motivos[$detalle] : 'El pago fue rechazado. Prueba con otra tarjeta.';
	}

	// Llama a la API. Devuelve http (0 si no hubo respuesta), datos y sin_enviar.
	// Es protected para que las pruebas la reemplacen y no necesiten internet
	protected function _llamar($metodo, $ruta, $cuerpo = NULL, $clave = '')
	{
		$cabeceras = array('Content-Type: application/json', 'Authorization: Bearer '.$this->CI->config->item('mp_access_token'));

		if ($clave !== '')
		{
			$cabeceras[] = 'X-Idempotency-Key: '.$clave;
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
		$error = curl_errno($curl);
		$resultado = array(
			'http'       => $texto === FALSE ? 0 : (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
			'datos'      => json_decode((string) $texto, TRUE),
			// No encontró el servidor o no pudo conectarse: el cobro nunca salió
			'sin_enviar' => in_array($error, array(CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT), TRUE)
		);
		curl_close($curl);

		return $resultado;
	}

	private function _respuesta($exito, $mensaje, $datos = array())
	{
		return array('exito' => $exito, 'mensaje' => $mensaje, 'datos' => $datos);
	}
}
