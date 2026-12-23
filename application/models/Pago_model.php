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

		$pago = $this->_crear($pedido_id, 'QR');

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

	// Guarda el intento. Devuelve la fila, o una respuesta si no corresponde crearlo
	private function _crear($pedido_id, $metodo)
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
