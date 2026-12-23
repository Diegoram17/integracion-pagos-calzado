<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Aparta, libera y descuenta los pares de un pedido.
// Disponible = stock - reservado. Cada función guarda todo o no guarda nada.
// Siempre se toca primero el pedido y luego sus tallas en orden: así dos
// compras a la vez se esperan, en lugar de bloquearse entre ellas
class Reserva_model extends CI_Model {

	public function __construct()
	{
		parent::__construct();
		$this->config->load('pagos');
	}

	// Aparta los pares del pedido. Devuelve array('exito', 'mensaje', 'vence_en').
	// Si ya estaban apartados, conserva la hora de vencimiento
	public function reservar($pedido_id)
	{
		$this->liberar_vencidas();

		$vence_en = date('Y-m-d H:i:s', time() + 60 * (int) $this->config->item('minutos_reserva'));

		$this->db->trans_begin();

		// Solo una solicitud logra este cambio; un doble clic no aparta dos veces
		$tomado = $this->_cambiar_pedido($pedido_id, array('SIN_RESERVA', 'LIBERADA'),
			array('reserva_estado' => 'ACTIVA', 'reserva_vence_en' => $vence_en),
			array('estado' => 'PENDIENTE'));

		if ( ! $tomado)
		{
			$this->db->trans_rollback();
			return $this->_reserva_actual($pedido_id);
		}

		$detalle = $this->_detalle($pedido_id);

		foreach ($detalle as $fila)
		{
			$cantidad = (int) $fila->cantidad;

			// MySQL comprueba y aparta en la misma instrucción
			$correcto = $this->db
				->set('reservado', 'reservado + '.$cantidad, FALSE)
				->where('id', $fila->producto_talla_id)
				->where('stock >= reservado + '.$cantidad, NULL, FALSE)
				->update('producto_tallas');

			if ( ! $correcto OR $this->db->affected_rows() !== 1)
			{
				// Falta un par: se deshace también lo apartado antes
				$this->db->trans_rollback();
				return $this->_respuesta(FALSE, $correcto
					? 'Ya no quedan pares suficientes de '.$fila->marca.' '.$fila->nombre_producto
						.', '.texto_talla($fila->genero, $fila->talla).'.'
					: 'No se pudieron apartar tus pares. Intenta de nuevo.');
			}
		}

		if (empty($detalle) OR ! $this->db->trans_commit())
		{
			$this->db->trans_rollback();
			return $this->_respuesta(FALSE, 'No se pudieron apartar tus pares. Intenta de nuevo.');
		}

		return $this->_respuesta(TRUE, 'Tus pares están apartados.', $vence_en);
	}

	// Devuelve los pares a la venta. TRUE solo la vez que los libera
	public function liberar($pedido_id)
	{
		return $this->_cerrar($pedido_id, 'LIBERADA');
	}

	// Descuenta del almacén los pares apartados. TRUE solo la vez que los descuenta.
	// Si devuelve FALSE, quien confirma el pago debe volver a reservar o dejarlo en revisión
	public function descontar($pedido_id)
	{
		return $this->_cerrar($pedido_id, 'CONSUMIDA');
	}

	// Entrega los pares de un pedido pagado: usa los apartados o, si ya se liberaron,
	// los toma del stock disponible. FALSE si falta alguno, sin descontar ninguno.
	// Se llama dentro de la transacción que confirma el pago
	public function vender($pedido_id)
	{
		// Si falta un par, se deshace solo hasta este punto, no toda la confirmación
		$this->db->query('SAVEPOINT antes_de_vender');

		if ($this->descontar($pedido_id))
		{
			return TRUE;
		}

		$correcto = $this->_cambiar_pedido($pedido_id, array('SIN_RESERVA', 'LIBERADA'), array('reserva_estado' => 'CONSUMIDA'));

		foreach ($correcto ? $this->_detalle($pedido_id) : array() as $fila)
		{
			$cantidad = (int) $fila->cantidad;

			// No toca los pares apartados por otros clientes
			$correcto = $this->db
				->set('stock', 'stock - '.$cantidad, FALSE)
				->where('id', $fila->producto_talla_id)
				->where('stock >= reservado + '.$cantidad, NULL, FALSE)
				->update('producto_tallas') && $this->db->affected_rows() === 1;

			if ( ! $correcto)
			{
				break;
			}
		}

		// Tras un error de la base, quien llama deshace toda la transacción
		if ( ! $correcto && $this->db->trans_status())
		{
			$this->db->query('ROLLBACK TO SAVEPOINT antes_de_vender');
		}

		return $correcto;
	}

	// Libera las reservas que pasaron su hora, aunque el cliente cerrara la página.
	// Se llama al leer el stock y al reservar, así no hace falta una tarea programada
	public function liberar_vencidas()
	{
		$ahora = date('Y-m-d H:i:s');
		$vencidas = $this->db
			->select('id')
			->where('reserva_estado', 'ACTIVA')
			->where('reserva_vence_en <=', $ahora)
			->order_by('id', 'ASC')
			->get('pedidos')
			->result();

		foreach ($vencidas as $pedido)
		{
			// Vuelve a comprobar la hora: otra visita pudo liberarla y el cliente reservar de nuevo
			$this->_cerrar($pedido->id, 'LIBERADA', array('reserva_vence_en <=' => $ahora));
		}
	}

	// Termina una reserva ACTIVA: LIBERADA devuelve los pares, CONSUMIDA los descuenta
	private function _cerrar($pedido_id, $estado, $condicion = array())
	{
		$this->db->trans_begin();

		if ( ! $this->_cambiar_pedido($pedido_id, array('ACTIVA'), array('reserva_estado' => $estado), $condicion))
		{
			$this->db->trans_rollback();
			return FALSE;
		}

		foreach ($this->_detalle($pedido_id) as $fila)
		{
			$cantidad = (int) $fila->cantidad;

			if ($estado === 'CONSUMIDA')
			{
				$this->db->set('stock', 'stock - '.$cantidad, FALSE);
			}

			$correcto = $this->db
				->set('reservado', 'reservado - '.$cantidad, FALSE)
				->where('id', $fila->producto_talla_id)
				->where('reservado >=', $cantidad)
				->update('producto_tallas');

			if ( ! $correcto OR $this->db->affected_rows() !== 1)
			{
				$this->db->trans_rollback();
				return FALSE;
			}
		}

		return $this->db->trans_commit();
	}

	// Cambia el pedido solo si su reserva está en uno de los estados indicados
	private function _cambiar_pedido($pedido_id, $estados, $cambios, $condicion = array())
	{
		$correcto = $this->db
			->where('id', (int) $pedido_id)
			->where_in('reserva_estado', $estados)
			->where($condicion)
			->update('pedidos', $cambios);

		return $correcto && $this->db->affected_rows() === 1;
	}

	// Explica por qué no se pudo tomar el pedido
	private function _reserva_actual($pedido_id)
	{
		$pedido = $this->db->where('id', (int) $pedido_id)->get('pedidos')->row();

		if ($pedido && $pedido->estado === 'PENDIENTE' && $pedido->reserva_estado === 'ACTIVA')
		{
			return $this->_respuesta(TRUE, 'Tus pares ya estaban apartados.', $pedido->reserva_vence_en);
		}

		return $this->_respuesta(FALSE, 'Este pedido no permite apartar pares.');
	}

	private function _detalle($pedido_id)
	{
		return $this->db
			->where('pedido_id', (int) $pedido_id)
			->order_by('producto_talla_id', 'ASC')
			->get('detalle_pedido')
			->result();
	}

	private function _respuesta($exito, $mensaje, $vence_en = NULL)
	{
		return array('exito' => $exito, 'mensaje' => $mensaje, 'vence_en' => $vence_en);
	}
}
