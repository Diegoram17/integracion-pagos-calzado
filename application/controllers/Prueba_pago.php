<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Prueba_Controller.php';
require_once APPPATH.'libraries/Mercado_pago.php';

// Mercado Pago de mentira: usa la clase real, pero responde sin internet.
// Las respuestas se copiaron de las que dio el sandbox
class Mercado_pago_falso extends Mercado_pago {

	public $llamadas = array();
	public $caso = 'aprobado';
	public $cambios = array();
	private $orden = NULL;

	protected function _llamar($metodo, $ruta, $cuerpo = NULL, $clave = '')
	{
		$this->llamadas[] = array('metodo' => $metodo, 'ruta' => $ruta, 'cuerpo' => $cuerpo, 'clave' => $clave);

		if (substr($ruta, -7) === '/cancel')
		{
			// Como el real: solo cancela una orden que nadie pagó
			$libre = $this->orden['status'] === 'created';
			$libre && $this->terminar('canceled', 'canceled');
			return $this->_http($libre ? 200 : 409, $libre ? $this->orden : array('errors' => array(array('code' => 'cannot_cancel_order'))));
		}

		if ($metodo === 'POST')
		{
			$estados = array('aprobado' => array('processed', 'accredited'), 'rechazado' => array('failed', 'insufficient_amount'),
				'en proceso' => array('processing', 'in_process'), 'enlace' => array('created', ''), 'cortado' => array('processed', 'accredited'));

			if (isset($estados[$this->caso]))
			{
				list($estado, $detalle) = $estados[$this->caso];
				$this->orden = array_merge(array(
					'id' => 'ORDTST'.strtoupper(bin2hex(random_bytes(8))), 'external_reference' => $cuerpo['external_reference'],
					'total_amount' => $cuerpo['total_amount'], 'total_paid_amount' => $estado === 'processed' ? $cuerpo['total_amount'] : '0.00',
					'currency' => 'PEN', 'status' => $estado, 'status_detail' => $detalle, 'last_updated_date' => '2026-12-23T13:57:55.145Z',
					'transactions' => array('payments' => array(array('id' => 'PAYPRUEBA', 'status' => $estado, 'status_detail' => $detalle,
						'payment_method' => isset($cuerpo['transactions']) ? $cuerpo['transactions']['payments'][0]['payment_method'] : array())))
				), $this->cambios);

				if ($this->caso === 'enlace')
				{
					$this->orden += array('checkout_url' => 'https://www.mercadopago.com.pe/checkout/v1/redirect?order_id='.$this->orden['id']);
				}
			}

			switch ($this->caso)
			{
				case 'cortado': // cobró, pero la respuesta no llegó
				case 'sin respuesta': return $this->_http(0, NULL);
				case 'sin conexion': return $this->_http(0, NULL, TRUE);
				case 'clave mala': return $this->_http(401, array('errors' => array(array('code' => 'invalid_credentials'))));
				case 'rechazado': return $this->_http(402, array('errors' => array(), 'data' => $this->orden));
				default: return $this->_http(201, $this->orden);
			}
		}

		if ($this->caso === 'sin respuesta')
		{
			return $this->_http(500, NULL);
		}

		return strpos($ruta, 'orders?') === 0
			? $this->_http(200, array('data' => $this->orden ? array($this->orden) : array()))
			: $this->_http(200, $this->orden);
	}

	// La orden cambia más tarde, por ejemplo tras una revisión
	public function terminar($estado, $detalle)
	{
		$this->orden['status'] = $this->orden['transactions']['payments'][0]['status'] = $estado;
		$this->orden['status_detail'] = $this->orden['transactions']['payments'][0]['status_detail'] = $detalle;
		$this->orden['total_paid_amount'] = $estado === 'processed' ? $this->orden['total_amount'] : '0.00';
	}

	public function cobros()
	{
		return count(array_keys(array_column($this->llamadas, 'metodo'), 'POST'));
	}

	private function _http($codigo, $datos, $sin_enviar = FALSE)
	{
		return array('http' => $codigo, 'datos' => $datos, 'sin_enviar' => $sin_enviar);
	}
}

// Pruebas del pago con QR. Solo desde la consola: php index.php prueba_pago
class Prueba_pago extends Prueba_Controller {

	protected function _probar()
	{
		$this->_probar_inicio();
		$this->_probar_errores();
		$this->_probar_vencido();
		$this->_probar_doble_clic();
		$this->_probar_confirmar();
		$this->_probar_rechazos();
		$this->_probar_sin_reserva();
		$this->_probar_consulta();
		$this->_probar_confirmar_a_la_vez();
		$this->_probar_tarjeta();
		$this->_probar_cuotas();
		$this->_probar_limite();
		$this->_probar_mercado_pago();
		$this->_probar_yape();
		$this->_probar_tarjeta_sin_respuesta();
		$this->_probar_tarjeta_doble_clic();
	}

	// Un clic, o un aviso del banco, de la prueba simultánea
	public function cliente($accion, $pedido_id, $salida)
	{
		$pago = $this->Pago_model->ultimo($pedido_id);
		$this->_usar_falso($accion === 'rechazo' ? 'rechazado' : 'aprobado');
		$this->_esperar($salida);

		switch ($accion)
		{
			case 'confirmar': $resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago)); break;
			case 'rechazo':
			case 'tarjeta': $resultado = $this->Pago_model->iniciar_tarjeta($pedido_id, $this->_medio()); break;
			default: $resultado = $this->Pago_model->iniciar_qr($pedido_id);
		}

		echo $resultado['exito'] ? 'SI' : 'NO';
	}

	private function _probar_inicio()
	{
		$this->_stock(5, 5);
		$id = $this->_pedido(array(0 => 2));
		$resultado = $this->Pago_model->iniciar_qr($id);
		$pago = $this->Pago_model->ultimo($id);
		$pedido = $this->_leer($id);
		$banco = $this->banco_qr->consultar($pago->codigo_externo)['datos'];

		$this->_ver('Iniciar crea un pago PENDIENTE', $resultado['exito'] && $pago->estado === 'PENDIENTE');
		$this->_ver('Guarda con qué pasarela se creó', $pago->pasarela === 'SIMULADOR');
		$this->_ver('El importe es el total guardado en el pedido', $pago->monto === '1099.80' && $pago->monto === $pedido->total);
		$this->_ver('El banco recibió el mismo importe', $banco['monto'] === '1099.80' && $banco['moneda'] === 'PEN');
		$this->_ver('El QR vence a la misma hora que la reserva', $pago->vence_en === $pedido->reserva_vence_en);
		$this->_ver('Los pares quedan apartados', $this->_reservado(0) === 2);

		$this->Pago_model->iniciar_qr($id);
		$this->_ver('Iniciar otra vez conserva el mismo pago', $this->_cantidad($id) === 1);

		$this->banco_qr->simular_pago($pago->codigo_externo, $pago->monto);
		$this->_ver('Pagar en el banco no cambia el pedido por sí solo',
			$this->_leer($id)->estado === 'PENDIENTE' && $this->Pago_model->ultimo($id)->estado === 'PENDIENTE');
	}

	private function _probar_errores()
	{
		$this->_stock(0, 5);
		$id = $this->_pedido(array(0 => 1));
		$this->_ver('Sin stock avisa y no crea el pago',
			! $this->Pago_model->iniciar_qr($id)['exito'] && $this->_cantidad($id) === 0);

		// Con otro modo, el banco simulado responde con un error
		$id = $this->_pedido(array(1 => 1));
		$modo = $this->config->item('modo_qr');
		$this->config->set_item('modo_qr', 'PRUEBAS');
		$resultado = $this->Pago_model->iniciar_qr($id);
		$this->config->set_item('modo_qr', $modo);
		$this->_ver('Si el banco falla, se cierra el intento y se liberan los pares', ! $resultado['exito']
			&& $this->Pago_model->ultimo($id)->estado === 'ANULADO' && $this->_reservado(1) === 0);
		$this->_ver('Y después se puede intentar otra vez', $this->Pago_model->iniciar_qr($id)['exito']
			&& $this->_cantidad($id) === 2 && $this->_reservado(1) === 1);

		foreach (array('PAGADO', 'EN_REVISION', 'ERROR') as $estado)
		{
			$this->db->where('id', $this->Pago_model->ultimo($id)->id)->update('pagos', array('estado' => $estado));
			$this->_ver('Con un pago '.$estado.' no se inicia otro',
				! $this->Pago_model->iniciar_qr($id)['exito'] && $this->_cantidad($id) === 2);
		}
	}

	private function _probar_vencido()
	{
		$this->_stock(5, 0);
		$id = $this->_pedido(array(0 => 1));
		$this->Pago_model->iniciar_qr($id);
		$antes = date('Y-m-d H:i:s', time() - 1);
		$this->_cambiar_hora($id, $antes);
		$this->db->where('pedido_id', $id)->update('pagos', array('vence_en' => $antes));
		$this->Reserva_model->liberar_vencidas();

		$this->_ver('Un QR vencido no vuelve a apartar pares',
			! $this->Pago_model->iniciar_qr($id)['exito'] && $this->_reservado(0) === 0);
	}

	private function _probar_doble_clic()
	{
		$this->_stock(5, 0);
		$id = $this->_pedido(array(0 => 1));
		$antes = $this->db->count_all('simulador_pasarela');
		$exitos = $this->_lanzar('iniciar', array_fill(0, self::CLIENTES, $id));

		$this->_ver('Seis clics a la vez crean un solo pago y un solo QR', $exitos === self::CLIENTES
			&& $this->_cantidad($id) === 1 && $this->db->count_all('simulador_pasarela') === $antes + 1);
		$this->_ver('Y apartan un solo par', $this->_reservado(0) === 1);
	}

	private function _probar_confirmar()
	{
		$this->_stock(5, 5);
		$pago = $this->_iniciado(array(0 => 2));
		$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$pagado = $this->Pago_model->ultimo($pago->pedido_id);

		$this->_ver('Confirmar deja el pago y el pedido en PAGADO',
			$resultado['exito'] && $this->_estados($pago) === 'PAGADO PAGADO');
		$this->_ver('Guarda la transacción y la fecha del banco',
			$pagado->transaccion === 'TRX-PRUEBA' && $pagado->pagado_en === '2026-01-02 03:04:05');
		$this->_ver('Descuenta los pares apartados', $this->_talla(0)->stock === '3' && $this->_reservado(0) === 0);

		$otra = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago, array('transaccion' => 'TRX-OTRA')));
		$this->_ver('Confirmar otra vez no cambia nada', $otra['exito'] && $this->_talla(0)->stock === '3'
			&& $this->Pago_model->ultimo($pago->pedido_id)->transaccion === 'TRX-PRUEBA');
	}

	private function _probar_rechazos()
	{
		$this->_stock(5, 5);

		foreach (array('Importe menor' => array('monto' => '1.00'), 'Importe mayor' => array('monto' => '549.91'),
			'Importe vacío' => array('monto' => NULL), 'Otra moneda' => array('moneda' => 'USD')) as $caso => $cambio)
		{
			$pago = $this->_iniciado(array(0 => 1));
			$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago, $cambio));
			$this->_ver($caso.': pago ERROR y pedido PENDIENTE', ! $resultado['exito']
				&& $this->_estados($pago) === 'ERROR PENDIENTE' && $this->_talla(0)->stock === '5');
		}

		$this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Un pago en ERROR no se confirma después', $this->_estados($pago) === 'ERROR PENDIENTE');

		foreach (array('otro código' => array('codigo' => 'SIM-OTRO'), 'estado PENDIENTE' => array('estado' => 'PENDIENTE'))
			as $caso => $cambio)
		{
			$pago = $this->_iniciado(array(1 => 1));
			$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago, $cambio));
			$this->_ver('Con '.$caso.' no cambia nada',
				! $resultado['exito'] && $this->_estados($pago) === 'PENDIENTE PENDIENTE');
		}
	}

	private function _probar_sin_reserva()
	{
		$this->_stock(2, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->Reserva_model->liberar($pago->pedido_id);
		$this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Pago tardío con stock: se confirma y descuenta', $this->_estados($pago) === 'PAGADO PAGADO'
			&& $this->_talla(0)->stock === '1' && $this->_reservado(0) === 0
			&& $this->_leer($pago->pedido_id)->reserva_estado === 'CONSUMIDA');

		$this->_stock(2, 1);
		$pago = $this->_iniciado(array(0 => 1, 1 => 1));
		$this->Reserva_model->liberar($pago->pedido_id);
		$this->Reserva_model->reservar($this->_pedido(array(1 => 1)));
		$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Pago tardío sin stock: queda EN_REVISION',
			! $resultado['exito'] && $this->_estados($pago) === 'EN_REVISION PENDIENTE');
		$this->_ver('Y no descuenta ningún par, ni quita el del otro cliente',
			$this->_talla(0)->stock === '2' && $this->_talla(1)->stock === '1' && $this->_reservado(1) === 1);

		$this->_stock(5, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->db->where('id', $pago->pedido_id)->update('pedidos', array('estado' => 'PAGADO'));
		$this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Un segundo cobro del mismo pedido queda EN_REVISION',
			$this->_estados($pago) === 'EN_REVISION PAGADO' && $this->_talla(0)->stock === '5');
	}

	private function _probar_consulta()
	{
		$this->_stock(5, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Consultar un QR sin pagar no cambia nada', $this->_estados($pago) === 'PENDIENTE PENDIENTE');

		$this->banco_qr->simular_pago($pago->codigo_externo, $pago->monto);

		// Con otro modo, el banco no responde
		$modo = $this->config->item('modo_qr');
		$this->config->set_item('modo_qr', 'PRUEBAS');
		$this->Pago_model->actualizar($pago->pedido_id);
		$this->config->set_item('modo_qr', $modo);
		$this->_ver('Si el banco no responde, no se marca como pagado', $this->_estados($pago) === 'PENDIENTE PENDIENTE');

		$this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Consultar un QR pagado lo confirma', $this->_estados($pago) === 'PAGADO PAGADO');

		$pago = $this->_iniciado(array(0 => 1));
		$this->banco_qr->simular_pago($pago->codigo_externo, '1.00');
		$this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Consultar un QR pagado con S/ 1.00 lo deja en ERROR', $this->_estados($pago) === 'ERROR PENDIENTE');
	}

	private function _probar_confirmar_a_la_vez()
	{
		$this->_stock(5, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->_lanzar('confirmar', array_fill(0, self::CLIENTES, $pago->pedido_id));
		$this->_ver('Seis avisos a la vez descuentan una sola vez',
			$this->_estados($pago) === 'PAGADO PAGADO' && $this->_talla(0)->stock === '4');

		// Dos clientes pagaron tarde y queda un par
		$this->_stock(2, 0);
		$uno = $this->_iniciado(array(0 => 1));
		$dos = $this->_iniciado(array(0 => 1));
		$this->_stock(1, 0);
		$ganan = $this->_lanzar('confirmar', array($uno->pedido_id, $dos->pedido_id));
		$estados = array($this->_estados($uno), $this->_estados($dos));
		sort($estados);
		$this->_ver('Dos pagos tardíos por el último par: uno PAGADO y otro EN_REVISION', $ganan === 1
			&& $estados === array('EN_REVISION PENDIENTE', 'PAGADO PAGADO') && $this->_talla(0)->stock === '0');
	}

	private function _probar_tarjeta()
	{
		$this->_stock(9, 0);
		$banco = $this->_usar_falso('aprobado');
		list($resultado, $pago) = $this->_con_tarjeta();
		$envio = $banco->llamadas ? $banco->llamadas[0] : NULL;

		$this->_ver('Tarjeta aprobada: pago y pedido PAGADO, y descuenta', $resultado['exito'] && $pago
			&& $this->_estados($pago) === 'PAGADO PAGADO' && $this->_talla(0)->stock === '8');
		$this->_ver('Se guarda como TARJETA de MERCADO_PAGO, con su transacción y la hora de Lima', $pago
			&& $pago->metodo === 'TARJETA' && $pago->pasarela === 'MERCADO_PAGO' && $pago->transaccion === 'PAYPRUEBA'
			&& $pago->pagado_en === '2026-12-23 08:57:55');
		$this->_ver('El importe enviado es el del pedido, y la clave es la referencia', $envio
			&& $envio['cuerpo']['total_amount'] === '549.90' && $envio['clave'] === $pago->referencia);
		$this->_ver('El token de la tarjeta no se guarda', $pago && strpos(json_encode($pago), $this->_medio()['token']) === FALSE);

		$banco = $this->_usar_falso('rechazado');
		list($resultado, $pago) = $this->_con_tarjeta();
		$this->_ver('Tarjeta rechazada: RECHAZADO, libera los pares y explica', ! $resultado['exito'] && $pago
			&& $this->_estados($pago) === 'RECHAZADO PENDIENTE' && $this->_reservado(0) === 0
			&& strpos($resultado['mensaje'], 'saldo') !== FALSE);
		$banco->caso = 'aprobado';
		$this->_ver('Y después se puede pagar con otra', $pago
			&& $this->Pago_model->iniciar_tarjeta($pago->pedido_id, $this->_medio())['exito']
			&& $this->_leer($pago->pedido_id)->estado === 'PAGADO');

		foreach (array('Cobró otro importe' => array('total_paid_amount' => '1.00'), 'Cobró en otra moneda' => array('currency' => 'USD'))
			as $caso => $cambios)
		{
			$this->_usar_falso('aprobado', $cambios);
			list($resultado, $pago) = $this->_con_tarjeta();
			$this->_ver($caso.': pago ERROR y pedido PENDIENTE',
				! $resultado['exito'] && $pago && $this->_estados($pago) === 'ERROR PENDIENTE');
		}

		$this->_usar_falso('aprobado', array('external_reference' => 'PAG-OTRO'));
		list($resultado, $pago) = $this->_con_tarjeta();
		$this->_ver('La orden es de otro pago: no se marca como pagado',
			! $resultado['exito'] && $pago && $this->_leer($pago->pedido_id)->estado === 'PENDIENTE' && $pago->estado !== 'PAGADO');

		$banco = $this->_usar_falso('en proceso');
		list($resultado, $pago) = $this->_con_tarjeta();
		$this->_ver('En proceso: sigue PENDIENTE', $pago && $this->_estados($pago) === 'PENDIENTE PENDIENTE' && $pago->codigo_externo);
		$banco->terminar('processed', 'accredited');
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Y al aprobarse después, se confirma', $pago && $this->_estados($pago) === 'PAGADO PAGADO');

		list($resultado, $pago) = $this->_con_tarjeta();
		$banco->terminar('failed', 'high_risk');
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Y si se rechaza después, libera los pares', $pago && $this->_estados($pago) === 'RECHAZADO PENDIENTE');

		$banco = $this->_usar_falso('aprobado');
		$id = $this->_pedido(array(0 => 1));
		$resultado = $this->Pago_model->iniciar_tarjeta($id, array('token' => '5031755734530604') + $this->_medio());
		$this->_ver('Un token con otro formato no se envía ni aparta pares',
			! $resultado['exito'] && $this->_cantidad($id) === 0 && $banco->cobros() === 0 && strpos($resultado['mensaje'], 'tarjeta') !== FALSE);
	}

	private function _probar_cuotas()
	{
		$this->_stock(9, 0);
		$banco = $this->_usar_falso('aprobado');
		$id = $this->_pedido(array(0 => 1));
		$this->Pago_model->iniciar_tarjeta($id, array('cuotas' => '3') + $this->_medio());
		$pago = $this->Pago_model->ultimo($id);
		$envio = $banco->llamadas ? $banco->llamadas[0]['cuerpo']['transactions']['payments'][0]['payment_method']['installments'] : NULL;
		$this->_ver('Con 3 cuotas: las envía, las guarda y queda PAGADO',
			$envio === 3 && isset($pago->cuotas) && $pago->cuotas === '3' && $pago->estado === 'PAGADO');

		foreach (array('0', '13', '-3', '3.5', 'tres', NULL) as $cuotas)
		{
			$id = $this->_pedido(array(0 => 1));
			$resultado = $this->Pago_model->iniciar_tarjeta($id, array('cuotas' => $cuotas) + $this->_medio());
			$this->_ver('Rechaza '.var_export($cuotas, TRUE).' cuotas sin cobrar', ! $resultado['exito'] && $this->_cantidad($id) === 0);
		}

		$id = $this->_pedido(array(0 => 1));
		$resultado = $this->Pago_model->iniciar_tarjeta($id, array('cuotas' => '3', 'tipo' => 'debit_card') + $this->_medio());
		$this->_ver('Con débito no acepta cuotas', ! $resultado['exito'] && $this->_cantidad($id) === 0);
	}

	private function _probar_limite()
	{
		$this->_stock(5, 0);
		$banco = $this->_usar_falso('rechazado');
		$id = $this->_pedido(array(0 => 1));

		for ($i = 0; $i < 5; $i++)
		{
			$this->Pago_model->iniciar_tarjeta($id, $this->_medio());
		}

		$this->_ver('Cinco rechazos en un pedido se permiten', $banco->cobros() === 5);
		$banco->caso = 'aprobado';
		$resultado = $this->Pago_model->iniciar_tarjeta($id, $this->_medio());
		$this->_ver('El sexto intento no se envía ni aparta pares', ! $resultado['exito'] && $banco->cobros() === 5
			&& $this->_reservado(0) === 0 && strpos($resultado['mensaje'], 'QR') !== FALSE);
		$this->_ver('Pero todavía se puede pagar con QR', $this->Pago_model->iniciar_qr($id)['exito']);
		$this->_ver('El límite no afecta a otro pedido',
			$this->Pago_model->iniciar_tarjeta($this->_pedido(array(0 => 1)), $this->_medio())['exito']);

		// Los intentos que no llegaron a cobrar, como un corte de internet, no cuentan
		$banco = $this->_usar_falso('sin conexion');
		$id = $this->_pedido(array(0 => 1));

		for ($i = 0; $i < 5; $i++)
		{
			$this->Pago_model->iniciar_tarjeta($id, $this->_medio());
		}

		$banco->caso = 'aprobado';
		$this->_ver('Los cortes de conexión no cuentan como rechazos', $this->Pago_model->iniciar_tarjeta($id, $this->_medio())['exito']);

		// Seis envíos a la vez cuando solo queda un intento
		$this->_stock(5, 0);
		$banco = $this->_usar_falso('rechazado');
		$id = $this->_pedido(array(0 => 1));

		for ($i = 0; $i < 4; $i++)
		{
			$this->Pago_model->iniciar_tarjeta($id, $this->_medio());
		}

		$this->_lanzar('rechazo', array_fill(0, self::CLIENTES, $id));
		$this->_ver('Con envíos a la vez tampoco se pasa del límite', $this->_cantidad($id) === 5 && $this->_reservado(0) === 0);
	}

	// Pago en la página de Mercado Pago
	private function _probar_mercado_pago()
	{
		$this->_stock(9, 0);
		list($banco, $resultado, $pago) = $this->_con_enlace();
		$envio = $banco->llamadas ? $banco->llamadas[0]['cuerpo'] : NULL;
		$this->_ver('Mercado Pago: aparta los pares y devuelve el enlace', $resultado['exito'] && $pago && $pago->metodo === 'MERCADO_PAGO'
			&& $this->_estados($pago) === 'PENDIENTE PENDIENTE' && $this->_reservado(0) === 1
			&& isset($resultado['enlace']) && strpos($resultado['enlace'], 'https://www.mercadopago.com.pe/') === 0);
		$this->_ver('La orden lleva el importe del pedido y no dura más que la reserva', $envio && $envio['total_amount'] === '549.90'
			&& preg_match('/\APT([0-9]+)S\z/', $envio['expiration_time'], $dura) && $dura[1] > 290 && $dura[1] <= 300);
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Mientras no pague, sigue PENDIENTE', $pago && $this->_estados($pago) === 'PENDIENTE PENDIENTE');
		$pago && $banco->terminar('processed', 'accredited');
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Al pagar allá, se confirma aquí', $pago && $this->_estados($pago) === 'PAGADO PAGADO');

		list($banco, $resultado, $pago) = $this->_con_enlace();
		$cancelado = $pago && $this->Pago_model->cancelar($pago->pedido_id)['exito'];
		$this->_ver('Elegir otra forma de pago cancela la orden y libera los pares', $cancelado
			&& $this->_estados($pago) === 'ANULADO PENDIENTE' && $this->_reservado(0) === 0);
		$this->_ver('Y permite pagar con QR', $pago && $this->Pago_model->iniciar_qr($pago->pedido_id)['exito']);

		list($banco, $resultado, $pago) = $this->_con_enlace();
		$pago && $banco->terminar('processed', 'accredited');
		$cancelado = $pago && $this->Pago_model->cancelar($pago->pedido_id)['exito'];
		$this->_ver('Si ya pagó, no se cancela: se confirma', $pago && ! $cancelado && $this->_estados($pago) === 'PAGADO PAGADO');

		$this->_stock(9, 0); // sin los pares apartados por los casos anteriores
		list($banco, $resultado, $pago) = $this->_con_enlace();
		$antes = date('Y-m-d H:i:s', time() - 1);
		$pago && $this->db->where('id', $pago->id)->update('pagos', array('vence_en' => $antes));
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$rutas = array_column($banco->llamadas, 'ruta');
		$this->_ver('Al vencer sin pagar, la tienda cancela la orden y libera', $pago && substr(end($rutas), -7) === '/cancel'
			&& $this->_estados($pago) === 'ANULADO PENDIENTE' && $this->_reservado(0) === 0);

		list($banco, $resultado, $pago) = $this->_con_enlace();
		$pago && $banco->terminar('expired', 'expired');
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Una orden vencida se anula; no cuenta como tarjeta rechazada', $pago && $this->_estados($pago) === 'ANULADO PENDIENTE');

		foreach (array('sin respuesta' => array(), 'enlace' => array('checkout_url' => 'https://www.mercadopago.com.pe.otro.com/x')) as $caso => $cambios)
		{
			$this->_stock(9, 0);
			list($banco, $resultado, $pago) = $this->_con_enlace($caso, $cambios);
			$this->_ver($caso === 'enlace' ? 'Un enlace a otro sitio no se usa' : 'Si no crea la orden, se anula y libera',
				! $resultado['exito'] && $pago && $this->_estados($pago) === 'ANULADO PENDIENTE' && $this->_reservado(0) === 0);
		}
	}

	private function _probar_yape()
	{
		$token = $this->_medio()['token'];

		$this->_stock(9, 0);
		$banco = $this->_usar_falso('aprobado');
		$id = $this->_pedido(array(0 => 1));
		$resultado = $this->Pago_model->iniciar_yape($id, $token);
		$pago = $this->Pago_model->ultimo($id);
		$envio = $banco->llamadas ? $banco->llamadas[0]['cuerpo']['transactions']['payments'][0]['payment_method'] : NULL;
		$this->_ver('Yape aprobado: pago y pedido PAGADO, y descuenta', $resultado['exito'] && $pago
			&& $this->_estados($pago) === 'PAGADO PAGADO' && $this->_talla(0)->stock === '8');
		$this->_ver('Se guarda como YAPE de MERCADO_PAGO y se envía como Yape', $pago && $pago->metodo === 'YAPE'
			&& $pago->pasarela === 'MERCADO_PAGO' && $envio['id'] === 'yape' && $envio['type'] === 'debit_card' && $envio['installments'] === 1);

		$banco = $this->_usar_falso('rechazado');
		$id = $this->_pedido(array(0 => 1));
		$resultado = $this->Pago_model->iniciar_yape($id, $token);
		$pago = $this->Pago_model->ultimo($id);
		$this->_ver('Yape rechazado: libera los pares y no habla de tarjeta', ! $resultado['exito'] && $pago
			&& $this->_estados($pago) === 'RECHAZADO PENDIENTE' && $this->_reservado(0) === 0
			&& strpos($resultado['mensaje'], 'Yape') !== FALSE && stripos($resultado['mensaje'], 'tarjeta') === FALSE);

		for ($i = 0; $i < 4; $i++)
		{
			$this->Pago_model->iniciar_yape($id, $token);
		}

		$banco->caso = 'aprobado';
		$this->_ver('Los rechazos de Yape y tarjeta comparten el límite', $banco->cobros() === 5
			&& ! $this->Pago_model->iniciar_tarjeta($id, $this->_medio())['exito'] && $banco->cobros() === 5);

		$banco = $this->_usar_falso('aprobado');
		$id = $this->_pedido(array(0 => 1), array('2000.00'));
		$this->_ver('Con S/ 2000.00 se puede usar Yape', $this->Pago_model->iniciar_yape($id, $token)['exito']);
		$id = $this->_pedido(array(0 => 1), array('2000.01'));
		$resultado = $this->Pago_model->iniciar_yape($id, $token);
		$this->_ver('Con más de S/ 2000 no se envía ni aparta pares',
			! $resultado['exito'] && $this->_cantidad($id) === 0 && $banco->cobros() === 1);

		$id = $this->_pedido(array(0 => 1));
		$malos = 0;

		foreach (array(NULL, '', '123456', array('x'), str_repeat('a', 31).'"') as $malo)
		{
			$malos += $this->Pago_model->iniciar_yape($id, $malo)['exito'] ? 0 : 1;
		}

		$this->_ver('Un token con otro formato no se envía', $malos === 5 && $this->_cantidad($id) === 0 && $banco->cobros() === 1);

		$banco = $this->_usar_falso('cortado');
		$id = $this->_pedido(array(0 => 1));
		$this->Pago_model->iniciar_yape($id, $token);
		$this->Pago_model->actualizar($id);
		$this->_ver('Yape cobró pero se cortó: lo encuentra y lo confirma',
			$this->_leer($id)->estado === 'PAGADO' && $banco->cobros() === 1);
	}

	private function _probar_tarjeta_sin_respuesta()
	{
		$this->_stock(5, 0);
		$banco = $this->_usar_falso('sin respuesta');
		list($resultado, $pago) = $this->_con_tarjeta();
		$this->_ver('Sin respuesta: sigue PENDIENTE y conserva los pares', $pago
			&& $this->_estados($pago) === 'PENDIENTE PENDIENTE' && $this->_reservado(0) === 1);
		$pago && $this->Pago_model->iniciar_tarjeta($pago->pedido_id, $this->_medio());
		$this->_ver('Y reintentar no cobra otra vez', $pago && $banco->cobros() === 1 && $this->_cantidad($pago->pedido_id) === 1);

		$banco->caso = 'aprobado'; // vuelve a responder, y no existe ninguna orden
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Si la orden no aparece, espera hasta que venza', $pago && $this->_estados($pago) === 'PENDIENTE PENDIENTE');
		$antes = date('Y-m-d H:i:s', time() - 1);
		$pago && $this->db->where('id', $pago->id)->update('pagos', array('vence_en' => $antes));
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Vencido pero recién enviado, espera: la orden tarda en aparecer', $pago && $this->_estados($pago) === 'PENDIENTE PENDIENTE');
		$pago && $this->db->where('id', $pago->id)->update('pagos', array('creado_en' => date('Y-m-d H:i:s', time() - 180)));
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Vencido y sin orden, se anula y permite otro intento', $pago
			&& $this->_estados($pago) === 'ANULADO PENDIENTE' && $this->_reservado(0) === 0);

		$banco = $this->_usar_falso('cortado');
		list($resultado, $pago) = $this->_con_tarjeta();
		$pendiente = $pago && $this->_estados($pago) === 'PENDIENTE PENDIENTE';
		$pago && $this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Cobró pero se cortó: la encuentra por referencia y la confirma',
			$pendiente && $this->_estados($pago) === 'PAGADO PAGADO' && $banco->cobros() === 1);

		foreach (array('sin conexion' => 'Sin conexión', 'clave mala' => 'Con una clave inválida') as $caso => $texto)
		{
			$this->_stock(5, 0);
			$this->_usar_falso($caso);
			list($resultado, $pago) = $this->_con_tarjeta();
			$this->_ver($texto.' no hubo cobro: se anula y libera', ! $resultado['exito'] && $pago
				&& $this->_estados($pago) === 'ANULADO PENDIENTE' && $this->_reservado(0) === 0);
		}
	}

	private function _probar_tarjeta_doble_clic()
	{
		$this->_stock(5, 0);
		$id = $this->_pedido(array(0 => 1));
		$this->_lanzar('tarjeta', array_fill(0, self::CLIENTES, $id));
		$this->_ver('Seis clics a la vez con tarjeta hacen un solo cobro',
			$this->_cantidad($id) === 1 && $this->_leer($id)->estado === 'PAGADO' && $this->_talla(0)->stock === '4');
	}

	// Inicia un pago en la página de Mercado Pago
	private function _con_enlace($caso = 'enlace', $cambios = array())
	{
		$banco = $this->_usar_falso($caso, $cambios);
		$id = $this->_pedido(array(0 => 1));
		$resultado = $this->Pago_model->iniciar_mercado_pago($id, 'http://localhost/volver');
		return array($banco, $resultado, $this->Pago_model->ultimo($id));
	}

	// Reemplaza Mercado Pago por la versión de mentira
	private function _usar_falso($caso, $cambios = array())
	{
		$this->config->set_item('modo_tarjeta', 'PRUEBAS');
		$this->config->set_item('mp_access_token', 'CLAVE-FALSA'); // nunca sale de aquí
		$this->mercado_pago = new Mercado_pago_falso();
		$this->mercado_pago->caso = $caso;
		$this->mercado_pago->cambios = $cambios;
		return $this->mercado_pago;
	}

	// Lo que envía el navegador al pagar con tarjeta
	private function _medio()
	{
		return array('token' => str_repeat('ab12', 8), 'marca' => 'master', 'tipo' => 'credit_card', 'cuotas' => '1');
	}

	// Paga un pedido nuevo de un par. Devuelve la respuesta y el pago guardado
	private function _con_tarjeta()
	{
		$id = $this->_pedido(array(0 => 1));
		$resultado = $this->Pago_model->iniciar_tarjeta($id, $this->_medio());
		return array($resultado, $this->Pago_model->ultimo($id));
	}

	// Pedido con su QR ya creado. Devuelve el pago
	private function _iniciado($cantidades)
	{
		$id = $this->_pedido($cantidades);
		$this->Pago_model->iniciar_qr($id);
		return $this->Pago_model->ultimo($id);
	}

	// Lo que responde el banco cuando el pago está completo
	private function _aviso($pago, $cambios = array())
	{
		return array_merge(array('codigo' => $pago->codigo_externo, 'estado' => 'PAGADO', 'monto' => $pago->monto,
			'moneda' => $pago->moneda, 'transaccion' => 'TRX-PRUEBA', 'pagado_en' => '2026-01-02 03:04:05'), $cambios);
	}

	// Estado del pago y del pedido, juntos
	private function _estados($pago)
	{
		return $this->db->where('id', $pago->id)->get('pagos')->row()->estado.' '.$this->_leer($pago->pedido_id)->estado;
	}

	private function _cantidad($pedido_id)
	{
		return $this->db->where('pedido_id', $pedido_id)->count_all_results('pagos');
	}
}
