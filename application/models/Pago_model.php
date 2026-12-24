<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Intentos de pago de un pedido. Cada intento es una fila de la tabla pagos
class Pago_model extends CI_Model {

	// Segundos antes de creer que una orden no existe: tarda un poco en aparecer al buscarla
	const ESPERA_ORDEN = 120;
	const CUOTAS_MAXIMAS = 12;

	// Rechazos por pedido. Evita que usen la tienda para probar tarjetas robadas
	const RECHAZOS_MAXIMOS = 5;

	// Límite más alto de Yape por pago. Cada cliente puede tener uno menor
	const LIMITE_YAPE = 2000;

	const VENCIDO = 'El tiempo para pagar terminó. No se hizo ningún cobro; elige de nuevo cómo pagar.';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Reserva_model');
		$this->load->library(array('mercado_pago', 'correo_pedido'));
	}

	// Último intento del pedido, o NULL si todavía no hay ninguno
	public function ultimo($pedido_id)
	{
		return $this->db
			->where('pedido_id', (int) $pedido_id)
			->order_by('id', 'DESC')
			->limit(1)
			->get('pagos')
			->row();
	}

	// FALSE si el pedido llegó al máximo de rechazos de Mercado Pago
	public function quedan_intentos($pedido_id)
	{
		return $this->db
			->where(array('pedido_id' => (int) $pedido_id, 'pasarela' => 'MERCADO_PAGO', 'estado' => 'RECHAZADO'))
			->count_all_results('pagos') < self::RECHAZOS_MAXIMOS;
	}

	// Aparta los pares y cobra con Mercado Pago. Devuelve array('exito', 'mensaje').
	// $medio llega del navegador: token, marca, tipo y cuotas. El importe sale del pedido
	public function iniciar_tarjeta($pedido_id, $medio)
	{
		if ( ! $this->_medio_valido($medio))
		{
			return $this->_respuesta(FALSE, 'Revisa los datos de la tarjeta e intenta de nuevo.');
		}

		return $this->_cobrar($pedido_id, 'TARJETA', $medio);
	}

	// Cobro con un token de Mercado Pago, sea de tarjeta o de Yape
	private function _cobrar($pedido_id, $metodo, $medio)
	{
		if ( ! $this->quedan_intentos($pedido_id))
		{
			return $this->_sin_intentos();
		}

		$pedido = $this->db->select('correo, total')->where('id', (int) $pedido_id)->get('pedidos')->row();

		if ($pedido && $metodo === 'YAPE' && $pedido->total > self::LIMITE_YAPE)
		{
			return $this->_respuesta(FALSE, 'Yape permite pagar hasta S/ '.self::LIMITE_YAPE.'. Elige otra forma de pago.');
		}

		$pago = $pedido ? $this->_preparar($pedido_id, $metodo, (int) $medio['cuotas']) : $this->_respuesta(FALSE, 'El pedido no existe.');

		if (is_array($pago))
		{
			return $pago;
		}

		// Fuera de la transacción: si Mercado Pago demora, no bloquea la base
		$cobro = $this->mercado_pago->crear($pago->referencia, $pago->monto, $pago->moneda, $pago->vence_en,
			array('token' => $medio['token'], 'marca' => $medio['marca'], 'tipo' => $medio['tipo'],
				'cuotas' => (int) $medio['cuotas'], 'correo' => $pedido->correo));

		if ($cobro['exito'])
		{
			return $this->_aplicar($pago, $cobro['datos']);
		}

		log_message('error', 'Pago '.$pago->referencia.': '.$cobro['mensaje']);

		if ($cobro['datos']['incierto'])
		{
			// Pudo cobrarse: queda PENDIENTE y actualizar() lo averigua por su referencia
			return $this->_respuesta(TRUE, 'Estamos comprobando tu pago. No vuelvas a pagar.');
		}

		$this->_cerrar($pago, 'ANULADO', $cobro['mensaje']);

		return $this->_respuesta(FALSE, 'No se pudo hacer el cobro. Intenta de nuevo en unos minutos.');
	}

	// Cobra con Yape. El celular y el código van del navegador a Mercado Pago;
	// aquí solo llega el token
	public function iniciar_yape($pedido_id, $token)
	{
		$medio = array('token' => $token, 'marca' => 'yape', 'tipo' => 'debit_card', 'cuotas' => '1');

		if ( ! $this->_medio_valido($medio))
		{
			return $this->_respuesta(FALSE, 'Revisa tu celular y el código de Yape e intenta de nuevo.');
		}

		return $this->_cobrar($pedido_id, 'YAPE', $medio);
	}

	// Aparta los pares y crea una orden para pagar en la página de Mercado Pago.
	// Si todo va bien, la respuesta trae 'enlace'
	public function iniciar_mercado_pago($pedido_id, $retorno)
	{
		if ( ! $this->quedan_intentos($pedido_id))
		{
			return $this->_sin_intentos();
		}

		$pedido = $this->db->select('codigo, correo')->where('id', (int) $pedido_id)->get('pedidos')->row();
		$pago = $pedido ? $this->_preparar($pedido_id, 'MERCADO_PAGO') : $this->_respuesta(FALSE, 'El pedido no existe.');

		if (is_array($pago))
		{
			return $pago;
		}

		$orden = $this->mercado_pago->crear_enlace($pago->referencia, $pago->monto, $pago->vence_en,
			'Impulso 90, pedido '.$pedido->codigo, $pedido->correo, $retorno);

		$guardado = $orden['exito'] && $this->db->where('id', $pago->id)->where('estado', 'PENDIENTE')
			->update('pagos', array('codigo_externo' => $orden['datos']['codigo'], 'respuesta' => $orden['datos']['enlace']));

		if ($guardado)
		{
			return $this->_respuesta(TRUE, 'Orden creada.') + array('enlace' => $orden['datos']['enlace']);
		}

		// Nadie recibió el enlace, así que nadie pudo pagar: es seguro anular
		log_message('error', 'Pago '.$pago->referencia.': '.$orden['mensaje']);
		$this->_cerrar($pago, 'ANULADO', 'No se pudo abrir Mercado Pago.');

		return $this->_respuesta(FALSE, 'No se pudo abrir Mercado Pago. No se hizo ningún cobro; intenta de nuevo.');
	}

	// El cliente prefiere otra forma de pago. Primero cancela en Mercado Pago:
	// si ya pagó, no se puede cancelar y el pago se confirma
	public function cancelar($pedido_id)
	{
		$pago = $this->ultimo($pedido_id);

		if ( ! $pago OR $pago->estado !== 'PENDIENTE' OR $pago->metodo !== 'MERCADO_PAGO' OR ! $pago->codigo_externo)
		{
			return $this->_respuesta(FALSE, 'Este pago ya no se puede cancelar.');
		}

		if ($this->mercado_pago->anular($pago->codigo_externo)['exito'])
		{
			$this->_cerrar($pago, 'ANULADO', 'Cancelaste el pago en Mercado Pago. No se hizo ningún cobro.');
			return $this->_respuesta(TRUE, 'Pago cancelado.');
		}

		$this->actualizar($pedido_id);

		return $this->_respuesta(FALSE, 'Mercado Pago ya está procesando este pago. Espera el resultado.');
	}

	// Pregunta a la pasarela por el último pago del pedido y guarda lo que responda.
	// Si no responde, nada cambia y se pregunta de nuevo en la siguiente visita
	public function actualizar($pedido_id)
	{
		$pago = $this->ultimo($pedido_id);

		if ( ! $pago OR $pago->estado !== 'PENDIENTE')
		{
			return;
		}

		if ($pago->codigo_externo)
		{
			$consulta = $this->mercado_pago->consultar($pago->codigo_externo);
		}
		else
		{
			$consulta = $this->mercado_pago->buscar($pago->referencia, $pago->creado_en);
		}
		if ( ! $consulta['exito'])
		{
			return;
		}

		if ($consulta['datos']['estado'] !== 'NO_EXISTE')
		{
			$this->_aplicar($pago, $consulta['datos']);

			// Mercado Pago no cierra enseguida una orden vencida: la cancela la tienda.
			// Si el cliente está pagando justo ahora, no se deja cancelar y sigue pendiente
			if ($consulta['datos']['estado'] === 'PENDIENTE' && $pago->metodo === 'MERCADO_PAGO'
				&& $pago->vence_en <= date('Y-m-d H:i:s') && $this->mercado_pago->anular($pago->codigo_externo)['exito'])
			{
				$this->_cerrar($pago, 'ANULADO', self::VENCIDO);
			}
		}
		elseif ($pago->vence_en <= date('Y-m-d H:i:s') && strtotime($pago->creado_en) <= time() - self::ESPERA_ORDEN)
		{
			// Pasaron los minutos de la reserva y la orden nunca existió
			$this->_cerrar($pago, 'ANULADO', 'El cobro no llegó a Mercado Pago.');
		}
	}

	// Aviso de Mercado Pago, con la firma ya comprobada. Solo dice qué orden cambió:
	// el estado y el importe se consultan. FALSE pide que lo envíen de nuevo
	public function recibir_aviso($evento_id, $orden, $accion)
	{
		// La clave única de la tabla guarda una sola vez cada aviso, aunque lleguen copias juntas
		$this->db->query('INSERT IGNORE INTO eventos_pago (pasarela, evento_id, contenido, recibido_en) VALUES (?, ?, ?, ?)',
			array('MERCADO_PAGO', $evento_id, json_encode(array('accion' => $accion, 'orden' => $orden)), date('Y-m-d H:i:s')));

		$aviso = array('pasarela' => 'MERCADO_PAGO', 'evento_id' => $evento_id);
		$evento = $this->db->where($aviso)->get('eventos_pago')->row();

		if ( ! $evento OR $evento->procesado_en)
		{
			return (bool) $evento;
		}

		// En minúsculas, Mercado Pago no encuentra la orden
		$consulta = $this->mercado_pago->consultar(strtoupper($orden));

		if ( ! $consulta['exito'] && ! $consulta['datos']['no_existe'])
		{
			return FALSE;
		}

		// Por la referencia, porque el aviso puede llegar antes de guardar el número de la orden
		$pago = $consulta['exito']
			? $this->db->where(array('pasarela' => 'MERCADO_PAGO', 'referencia' => $consulta['datos']['referencia']))->get('pagos')->row()
			: NULL;

		if ($pago)
		{
			$this->_aplicar($pago, $consulta['datos']);

			// Cobrado, pero no se pudo guardar: hace falta otro aviso
			$sin_guardar = $consulta['datos']['estado'] === 'PAGADO' && $this->db->where('id', $pago->id)
				->where_not_in('estado', array('PAGADO', 'EN_REVISION', 'ERROR'))->count_all_results('pagos') > 0;

			if ($sin_guardar)
			{
				return FALSE;
			}
		}

		return $this->db->where('id', $evento->id)->update('eventos_pago', array(
			'pago_id' => $pago ? $pago->id : NULL, 'procesado_en' => date('Y-m-d H:i:s')));
	}

	// Guarda lo que respondió la pasarela: confirma, rechaza o deja pendiente
	private function _aplicar($pago, $datos)
	{
		if (isset($datos['referencia']) && $datos['referencia'] !== $pago->referencia)
		{
			log_message('error', 'Pago '.$pago->referencia.': la pasarela respondió con la orden de otro pago.');
			return $this->_respuesta(FALSE, 'No se pudo comprobar tu pago. No vuelvas a pagar.');
		}

		if ( ! $pago->codigo_externo)
		{
			$this->db->where('id', $pago->id)->where('codigo_externo', NULL)
				->update('pagos', array('codigo_externo' => $datos['codigo']));
		}

		if ($datos['estado'] === 'PAGADO')
		{
			return $this->confirmar($pago->id, $datos);
		}

		if ($datos['estado'] === 'ANULADO')
		{
			$this->_cerrar($pago, 'ANULADO', self::VENCIDO);
			return $this->_respuesta(FALSE, self::VENCIDO);
		}

		if ($datos['estado'] === 'RECHAZADO')
		{
			$this->_cerrar($pago, 'RECHAZADO', $datos['motivo']);
			return $this->_respuesta(FALSE, $datos['motivo']);
		}

		return $this->_respuesta(TRUE, 'Tu pago está en proceso.');
	}

	// ÚNICA función que marca PAGADO, para todas las formas de pago.
	// $datos es lo que respondió la pasarela al servidor, nunca lo que envía el navegador.
	// Devuelve exito TRUE si el pago queda PAGADO, aunque ya lo estuviera
	public function confirmar($pago_id, $datos)
	{
		$pago = $this->db->where('id', (int) $pago_id)->get('pagos')->row();

		// El código demuestra que la respuesta es de este pago y no de otro
		if ( ! $pago OR ! $pago->codigo_externo OR $datos['codigo'] !== $pago->codigo_externo OR $datos['estado'] !== 'PAGADO')
		{
			return $this->_respuesta(FALSE, 'La respuesta no confirma este pago.');
		}

		// Si este pedido perdió su reserva, recupera antes los pares que otros dejaron vencer
		if ($this->db->where('id', $pago->pedido_id)->where('reserva_estado', 'ACTIVA')->count_all_results('pedidos') === 0)
		{
			$this->Reserva_model->liberar_vencidas();
		}

		$this->db->trans_begin();

		// Mismo orden que al reservar: pedido, pago y tallas. Un aviso repetido espera
		// aquí y luego encuentra el pago ya confirmado
		$pedido = $this->_bloquear('pedidos', $pago->pedido_id);
		$pago = $this->_bloquear('pagos', $pago->id);

		if ( ! $pedido OR ! $pago OR in_array($pago->estado, array('PAGADO', 'EN_REVISION', 'ERROR'), TRUE))
		{
			$this->db->trans_rollback();
			return $this->_respuesta($pago && $pago->estado === 'PAGADO', 'Este pago ya se había procesado.');
		}

		list($estado, $motivo) = $this->_resolver($pedido, $pago, $datos);

		$this->db->where('id', $pago->id)->update('pagos', array(
			'estado'      => $estado,
			'motivo'      => $motivo,
			'transaccion' => $datos['transaccion'],
			'pagado_en'   => $datos['pagado_en']
		));

		if ($estado === 'PAGADO')
		{
			$this->db->where('id', $pedido->id)->update('pedidos', array('estado' => 'PAGADO'));
		}

		// Pago, pedido y stock se guardan juntos o no se guarda nada
		if ( ! $this->db->trans_status() OR ! $this->db->trans_commit())
		{
			$this->db->trans_rollback();
			return $this->_respuesta(FALSE, 'No se pudo guardar la confirmación. Se intentará de nuevo.');
		}

		if ($estado === 'PAGADO')
		{
			// Con todo guardado: si el correo falla o demora, el pago ya está confirmado
			$this->correo_pedido->enviar($pedido->id);
		}
		else
		{
			log_message('error', 'Pago '.$pago->referencia.' en '.$estado.': '.$motivo);
		}

		return $this->_respuesta($estado === 'PAGADO', $motivo === NULL ? 'Pago confirmado.' : $motivo);
	}

	// Decide cómo termina un pago cobrado. Devuelve array(estado, motivo)
	private function _resolver($pedido, $pago, $datos)
	{
		if ( ! $this->_mismo_importe($datos['monto'], $pago->monto) OR $datos['moneda'] !== $pago->moneda)
		{
			return array('ERROR', 'El importe o la moneda no coinciden con el pago.');
		}

		if ($pedido->estado !== 'PENDIENTE')
		{
			return array('EN_REVISION', 'El pedido ya estaba '.$pedido->estado.' cuando llegó este pago.');
		}

		return $this->Reserva_model->vender($pedido->id)
			? array('PAGADO', NULL)
			: array('EN_REVISION', 'El pago llegó tarde y ya no hay stock.');
	}

	// Compara en céntimos enteros, para evitar errores con decimales
	private function _mismo_importe($recibido, $esperado)
	{
		return preg_match('/\A[0-9]{1,8}(\.[0-9]{1,2})?\z/', (string) $recibido) === 1
			&& (int) round($recibido * 100) === (int) round($esperado * 100);
	}

	// Lee una fila y la bloquea hasta terminar la transacción. $tabla es siempre un texto fijo
	private function _bloquear($tabla, $id)
	{
		$consulta = $this->db->query('SELECT * FROM '.$tabla.' WHERE id = ? FOR UPDATE', array((int) $id));
		return $consulta ? $consulta->row() : NULL;
	}

	// Aparta los pares y guarda el intento. Devuelve la fila, o una respuesta si no
	// corresponde: por ejemplo, si ya hay un pago abierto
	private function _preparar($pedido_id, $metodo, $cuotas = 1)
	{
		$abierto = $this->_abierto($pedido_id);

		if ($abierto)
		{
			return $this->_respuesta_abierto($abierto);
		}

		$reserva = $this->Reserva_model->reservar($pedido_id);

		return $reserva['exito']
			? $this->_crear($pedido_id, $metodo, $cuotas)
			: $this->_respuesta(FALSE, $reserva['mensaje']);
	}

	// Guarda el intento. Devuelve la fila, o una respuesta si no corresponde crearlo
	private function _crear($pedido_id, $metodo, $cuotas)
	{
		$this->db->trans_begin();

		// Bloquea el pedido: con un doble clic, la segunda solicitud espera aquí
		// y luego encuentra el pago de la primera
		$consulta = $this->db->query('SELECT * FROM pedidos WHERE id = ? FOR UPDATE', array((int) $pedido_id));
		$pedido = $consulta ? $consulta->row() : NULL;
		$abierto = $pedido ? $this->_abierto($pedido_id) : NULL;

		if ( ! $pedido OR $abierto OR $pedido->estado !== 'PENDIENTE' OR $pedido->reserva_estado !== 'ACTIVA')
		{
			$this->db->trans_rollback();
			return $abierto
				? $this->_respuesta_abierto($abierto)
				: $this->_respuesta(FALSE, 'No se pudo iniciar el pago. Intenta de nuevo.');
		}

		// Se revisa otra vez con el pedido bloqueado, por si llegaron varios envíos juntos
		if ( ! $this->quedan_intentos($pedido_id))
		{
			$this->Reserva_model->liberar($pedido_id);
			$this->db->trans_commit();
			return $this->_sin_intentos();
		}

		// Importe, moneda y vencimiento salen del pedido guardado, nunca del navegador
		$guardado = $this->db->insert('pagos', array(
			'pedido_id'  => $pedido->id,
			'metodo'     => $metodo,
			'pasarela'   => 'MERCADO_PAGO',
			'cuotas'     => $cuotas,
			'referencia' => 'PAG-'.strtoupper(bin2hex(random_bytes(12))),
			'monto'      => $pedido->total,
			'moneda'     => $pedido->moneda,
			'estado'     => 'PENDIENTE',
			'creado_en'  => date('Y-m-d H:i:s'),
			'vence_en'   => $pedido->reserva_vence_en
		));
		$pago_id = $this->db->insert_id();

		if ( ! $guardado OR ! $this->db->trans_commit())
		{
			$this->db->trans_rollback();
			$this->Reserva_model->liberar($pedido_id);
			return $this->_respuesta(FALSE, 'No se pudo iniciar el pago. Intenta de nuevo.');
		}

		return $this->db->where('id', $pago_id)->get('pagos')->row();
	}

	// Termina un intento sin cobro (ANULADO o RECHAZADO) y devuelve los pares, una sola vez.
	// Bloquea el pedido para no soltar los pares de un intento nuevo
	private function _cerrar($pago, $estado, $motivo)
	{
		$this->db->trans_begin();
		$this->_bloquear('pedidos', $pago->pedido_id);

		$this->db
			->where('id', $pago->id)
			->where('estado', 'PENDIENTE')
			->update('pagos', array('estado' => $estado, 'motivo' => $motivo));

		if ($this->db->affected_rows() === 1)
		{
			$this->Reserva_model->liberar($pago->pedido_id);
		}

		if ( ! $this->db->trans_status() OR ! $this->db->trans_commit())
		{
			$this->db->trans_rollback();
		}
	}

	// Solo revisa la forma. Si el token es falso, Mercado Pago rechaza el cobro
	private function _medio_valido($medio)
	{
		foreach (array('token' => '/\A[A-Za-z0-9]{32,33}\z/', 'marca' => '/\A[a-z_]{2,20}\z/', 'tipo' => '/\A(credit|debit)_card\z/',
			'cuotas' => '/\A[0-9]{1,2}\z/')
			as $campo => $forma)
		{
			if ( ! isset($medio[$campo]) OR ! is_string($medio[$campo]) OR ! preg_match($forma, $medio[$campo]))
			{
				return FALSE;
			}
		}

		// El débito se paga siempre en una sola parte
		$maximo = $medio['tipo'] === 'credit_card' ? self::CUOTAS_MAXIMAS : 1;

		return $medio['cuotas'] >= 1 && $medio['cuotas'] <= $maximo;
	}

	// Intento que impide crear otro: en curso, pagado o por revisar
	private function _abierto($pedido_id)
	{
		return $this->db
			->where('pedido_id', (int) $pedido_id)
			->where_in('estado', array('PENDIENTE', 'PAGADO', 'EN_REVISION', 'ERROR'))
			->order_by('id', 'DESC')
			->limit(1)
			->get('pagos')
			->row();
	}

	private function _sin_intentos()
	{
		return $this->_respuesta(FALSE, 'Llegaste al máximo de intentos para este pedido. Haz un pedido nuevo.');
	}

	private function _respuesta_abierto($pago)
	{
		if ($pago->estado !== 'PENDIENTE')
		{
			return $this->_respuesta(FALSE, 'Este pedido ya tiene un pago registrado.');
		}

		return $pago->vence_en > date('Y-m-d H:i:s')
			? $this->_respuesta(TRUE, 'Ya tienes un pago en curso.')
			: $this->_respuesta(FALSE, 'El tiempo para este pago terminó.');
	}

	private function _respuesta($exito, $mensaje)
	{
		return array('exito' => $exito, 'mensaje' => $mensaje);
	}
}
