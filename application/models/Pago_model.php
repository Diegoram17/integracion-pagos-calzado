<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Intentos de pago de un pedido. Cada intento es una fila de la tabla pagos
class Pago_model extends CI_Model {

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Reserva_model');
		$this->load->library('banco_qr');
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

	// Aparta los pares y pide un QR al banco. Devuelve array('exito', 'mensaje').
	// Si ya hay un intento abierto, no crea otro
	public function iniciar_qr($pedido_id)
	{
		$abierto = $this->_abierto($pedido_id);

		if ($abierto)
		{
			return $this->_respuesta_abierto($abierto);
		}

		$reserva = $this->Reserva_model->reservar($pedido_id);

		if ( ! $reserva['exito'])
		{
			return $this->_respuesta(FALSE, $reserva['mensaje']);
		}

		$pago = $this->_crear($pedido_id, 'QR', 'SIMULADOR');

		if (is_array($pago))
		{
			return $pago;
		}

		// El banco se llama fuera de la transacción: si demora, no bloquea la base
		$qr = $this->banco_qr->crear($pago->referencia, $pago->monto, $pago->moneda, $pago->vence_en);

		if ($qr['exito'] && $this->_guardar_qr($pago->id, $qr['datos']))
		{
			return $this->_respuesta(TRUE, 'QR creado.');
		}

		if ($qr['exito'])
		{
			// El banco creó el QR, pero la tienda no pudo guardarlo: nadie debe pagarlo
			$this->banco_qr->anular($qr['datos']['codigo']);
		}

		$this->_cerrar_fallido($pago->id, $pedido_id, $qr['exito'] ? 'No se pudo guardar el QR.' : $qr['mensaje']);

		return $this->_respuesta(FALSE, 'No se pudo crear el QR. No se hizo ningún cobro; intenta de nuevo.');
	}

	// Pregunta al banco por el último pago del pedido y, si ya se pagó, lo confirma.
	// Si el banco no responde, nada cambia y se pregunta de nuevo en la siguiente visita
	public function actualizar($pedido_id)
	{
		$pago = $this->ultimo($pedido_id);

		if ( ! $pago OR $pago->estado !== 'PENDIENTE' OR $pago->metodo !== 'QR' OR ! $pago->codigo_externo)
		{
			return;
		}

		$consulta = $this->banco_qr->consultar($pago->codigo_externo);

		if ($consulta['exito'] && $consulta['datos']['estado'] === 'PAGADO')
		{
			$this->confirmar($pago->id, $consulta['datos']);
		}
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

		if ($estado !== 'PAGADO')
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

	// Guarda el intento. Devuelve la fila, o una respuesta si no corresponde crearlo
	private function _crear($pedido_id, $metodo, $pasarela)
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

		// Importe, moneda y vencimiento salen del pedido guardado, nunca del navegador
		$guardado = $this->db->insert('pagos', array(
			'pedido_id'  => $pedido->id,
			'metodo'     => $metodo,
			'pasarela'   => $pasarela,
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

	private function _guardar_qr($pago_id, $datos)
	{
		$guardado = $this->db
			->where('id', $pago_id)
			->where('estado', 'PENDIENTE')
			->update('pagos', array('codigo_externo' => $datos['codigo'], 'respuesta' => $datos['imagen']));

		return $guardado && $this->db->affected_rows() === 1;
	}

	// El cobro nunca llegó a existir: cierra el intento y devuelve los pares
	private function _cerrar_fallido($pago_id, $pedido_id, $motivo)
	{
		$this->db
			->where('id', $pago_id)
			->where('estado', 'PENDIENTE')
			->update('pagos', array('estado' => 'ANULADO', 'motivo' => $motivo));

		$this->Reserva_model->liberar($pedido_id);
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

	private function _respuesta_abierto($pago)
	{
		if ($pago->estado !== 'PENDIENTE')
		{
			return $this->_respuesta(FALSE, 'Este pedido ya tiene un pago registrado.');
		}

		return $pago->vence_en > date('Y-m-d H:i:s')
			? $this->_respuesta(TRUE, 'Ya tienes un pago en curso.')
			: $this->_respuesta(FALSE, 'El tiempo para pagar este QR terminó.');
	}

	private function _respuesta($exito, $mensaje)
	{
		return array('exito' => $exito, 'mensaje' => $mensaje);
	}
}
