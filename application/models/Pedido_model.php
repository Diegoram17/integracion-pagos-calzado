<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Pedido_model extends CI_Model {

	// Guarda el pedido y su detalle. Devuelve el token, o FALSE si falla.
	// No reserva pares: eso ocurre al iniciar el pago.
	public function crear($comprador, $items)
	{
		$token = bin2hex(random_bytes(32));
		$total = 0;
		$detalle = array();

		foreach ($items as $item)
		{
			// Se calcula en céntimos enteros para evitar errores con decimales
			$subtotal = (int) round($item['precio'] * 100) * $item['cantidad'];
			$total += $subtotal;

			$item['subtotal'] = $this->_a_decimal($subtotal);
			$detalle[] = $item;
		}

		// Mismo orden que al reservar: evita bloqueos entre dos compras a la vez
		usort($detalle, function ($a, $b) { return $a['producto_talla_id'] <=> $b['producto_talla_id']; });

		$igv = igv_incluido($total);

		// Transacción: se guarda todo o no se guarda nada
		$this->db->trans_start();

		$this->db->insert('pedidos', array(
			'codigo'         => 'TMP-'.substr($token, 0, 20), // temporal, hasta conocer el id
			'token'          => $token,
			'nombre'         => $comprador['nombre'],
			'correo'         => $comprador['correo'],
			'telefono'       => $comprador['telefono'],
			'total'          => $this->_a_decimal($total),
			'igv'            => $this->_a_decimal($igv),
			'moneda'         => 'PEN',
			'estado'         => 'PENDIENTE',
			'reserva_estado' => 'SIN_RESERVA',
			'creado_en'      => date('Y-m-d H:i:s')
		));
		$pedido_id = $this->db->insert_id();

		// Código final con el id: PED-000001
		$this->db
			->where('id', $pedido_id)
			->update('pedidos', array('codigo' => sprintf('PED-%06d', $pedido_id)));

		foreach ($detalle as $fila)
		{
			$fila['pedido_id'] = $pedido_id;
			$this->db->insert('detalle_pedido', $fila);
		}

		$this->db->trans_complete();

		return $this->db->trans_status() ? $token : FALSE;
	}

	// Devuelve el pedido, o NULL si el token no existe
	public function obtener_por_token($token)
	{
		// El token tiene 64 caracteres hexadecimales
		if ( ! is_string($token) OR ! preg_match('/\A[a-f0-9]{64}\z/', $token))
		{
			return NULL;
		}

		return $this->db
			->where('token', $token)
			->get('pedidos')
			->row();
	}

	public function obtener_detalle($pedido_id)
	{
		return $this->db
			->where('pedido_id', $pedido_id)
			->order_by('id', 'ASC')
			->get('detalle_pedido')
			->result();
	}

	// 54990 céntimos => "549.90"
	private function _a_decimal($centimos)
	{
		return number_format($centimos / 100, 2, '.', '');
	}
}
