<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Prueba_Controller.php';

// Pruebas de totales y de la reserva. Solo desde la consola: php index.php prueba_reserva
class Prueba_reserva extends Prueba_Controller {

	const RONDAS = 3;

	protected function _probar()
	{
		$this->_probar_totales();
		$this->_probar_reserva();
		$this->_probar_vencimiento();
		$this->_probar_a_la_vez();
	}

	// Un cliente de la prueba simultánea: espera la hora de salida y actúa
	public function cliente($accion, $pedido_id, $salida)
	{
		$this->_esperar($salida);

		if ($accion === 'reservar')
		{
			echo $this->Reserva_model->reservar($pedido_id)['exito'] ? 'SI' : 'NO';
		}
		else
		{
			echo $this->Reserva_model->liberar($pedido_id) ? 'SI' : 'NO';
		}
	}

	private function _probar_totales()
	{
		$pedido = $this->_leer($this->_pedido(array(0 => 2, 1 => 1), array('549.90', '0.10')));
		$this->_ver('2 x 549.90 + 0.10 suma 1099.90', $pedido->total === '1099.90');
		$this->_ver('El IGV incluido es 167.78', $pedido->igv === '167.78');
		$this->_ver('Crear el pedido no aparta pares', $pedido->reserva_estado === 'SIN_RESERVA' && $this->_reservado(0) === 0);
	}

	private function _probar_reserva()
	{
		$this->_stock(5, 1);
		$id = $this->_pedido(array(0 => 2, 1 => 1));
		$reserva = $this->Reserva_model->reservar($id);
		$minutos = (strtotime($reserva['vence_en']) - time()) / 60;
		$this->_ver('Reservar aparta los pares', $reserva['exito'] && $this->_reservado(0) === 2 && $this->_reservado(1) === 1);
		$this->_ver('La reserva dura los minutos configurados', abs($minutos - $this->config->item('minutos_reserva')) < 0.1);

		// Hora distinta para notar si el segundo intento la cambia
		$hora = date('Y-m-d H:i:s', time() + 60);
		$this->_cambiar_hora($id, $hora);
		$otra = $this->Reserva_model->reservar($id);
		$this->_ver('Reservar otra vez no reinicia el tiempo ni aparta más',
			$otra['exito'] && $otra['vence_en'] === $hora && $this->_reservado(0) === 2);

		$falta = $this->_pedido(array(0 => 1, 1 => 1));
		$this->_ver('Si falta un par, no se reserva', ! $this->Reserva_model->reservar($falta)['exito']);
		$this->_ver('Y tampoco queda apartado el resto del pedido',
			$this->_reservado(0) === 2 && $this->_leer($falta)->reserva_estado === 'SIN_RESERVA');

		$this->_ver('Liberar devuelve los pares', $this->Reserva_model->liberar($id) && $this->_reservado(0) === 0);
		$this->Reserva_model->reservar($falta);
		$this->_ver('Liberar otra vez no hace nada', ! $this->Reserva_model->liberar($id) && $this->_reservado(0) === 1);

		$this->_ver('Descontar baja el stock y la reserva', $this->Reserva_model->descontar($falta)
			&& $this->_talla(0)->stock === '4' && $this->_talla(1)->stock === '0' && $this->_reservado(0) === 0);
		$this->_ver('Descontar otra vez no hace nada',
			! $this->Reserva_model->descontar($falta) && $this->_talla(0)->stock === '4');
		$this->_ver('Un pedido ya descontado no se libera ni se reserva',
			! $this->Reserva_model->liberar($falta) && ! $this->Reserva_model->reservar($falta)['exito']);
	}

	private function _probar_vencimiento()
	{
		$this->_stock(1, 0);
		$primero = $this->_pedido(array(0 => 1));
		$segundo = $this->_pedido(array(0 => 1));
		$this->Reserva_model->reservar($primero);
		$this->_cambiar_hora($primero, date('Y-m-d H:i:s', time() - 1));

		// Abrir el catálogo basta para liberar
		$this->Producto_model->obtener_activos();
		$this->_ver('Al ver el catálogo se libera lo vencido',
			$this->_reservado(0) === 0 && $this->_leer($primero)->reserva_estado === 'LIBERADA');

		$this->_ver('El primer cliente puede reservar de nuevo', $this->Reserva_model->reservar($primero)['exito']);
		$this->_cambiar_hora($primero, date('Y-m-d H:i:s', time() - 1));
		$this->_ver('Una reserva vencida no bloquea a otro cliente', $this->Reserva_model->reservar($segundo)['exito']);
		$this->_ver('Sin stock, el primero ya no puede reservar', ! $this->Reserva_model->reservar($primero)['exito']);
	}

	// Procesos distintos, con su propia conexión, que actúan en el mismo instante
	private function _probar_a_la_vez()
	{
		for ($ronda = 1; $ronda <= self::RONDAS; $ronda++)
		{
			$this->_stock(1, 0);
			$pedidos = array();

			for ($i = 0; $i < self::CLIENTES; $i++)
			{
				$pedidos[] = $this->_pedido(array(0 => 1));
			}

			$ganan = $this->_lanzar('reservar', $pedidos);
			$this->_ver('Ronda '.$ronda.': '.self::CLIENTES.' clientes por el último par, lo consigue '.$ganan,
				$ganan === 1 && $this->_reservado(0) === 1);
		}

		$this->_stock(5, 0);
		$mismo = array_fill(0, self::CLIENTES, $this->_pedido(array(0 => 1)));
		$this->_ver('Muchos clics en el mismo pedido apartan un solo par',
			$this->_lanzar('reservar', $mismo) === self::CLIENTES && $this->_reservado(0) === 1);

		$this->_ver('Liberar a la vez devuelve los pares una sola vez',
			$this->_lanzar('liberar', $mismo) === 1 && $this->_reservado(0) === 0);
	}
}
