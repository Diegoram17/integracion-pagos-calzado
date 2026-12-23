<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Pruebas de totales y de la reserva. Solo desde la consola: php index.php prueba_reserva
// Usa una marca y un producto propios, ocultos en la tienda, y los borra al terminar
class Prueba_reserva extends CI_Controller {

	const MARCA = 'PRUEBA RESERVA';
	const CLIENTES = 6;
	const RONDAS = 3;

	private $fallos = 0;
	private $tallas = array();

	public function __construct()
	{
		parent::__construct();

		if ( ! is_cli())
		{
			show_404();
		}

		$this->load->model(array('Pedido_model', 'Producto_model', 'Reserva_model'));
	}

	public function index()
	{
		$this->_borrar_datos(); // restos de una prueba interrumpida
		$this->_crear_datos();

		$this->_probar_totales();
		$this->_probar_reserva();
		$this->_probar_vencimiento();
		$this->_probar_a_la_vez();

		$this->_borrar_datos();

		echo PHP_EOL.($this->fallos === 0 ? 'TODO CORRECTO' : 'FALLARON: '.$this->fallos).PHP_EOL;
		exit($this->fallos === 0 ? 0 : 1);
	}

	// Un cliente de la prueba simultánea: espera la hora de salida y actúa
	public function cliente($accion, $pedido_id, $salida)
	{
		while (microtime(TRUE) * 1000 < (float) $salida)
		{
			usleep(200);
		}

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

	// Abre un proceso por pedido y cuenta cuántos responden SI
	private function _lanzar($accion, $pedidos)
	{
		$salida = (int) ((microtime(TRUE) + 1.5) * 1000);
		$procesos = array();

		foreach ($pedidos as $pedido_id)
		{
			$proceso = proc_open(
				array(PHP_BINARY, FCPATH.'index.php', 'prueba_reserva', 'cliente', $accion, (string) $pedido_id, (string) $salida),
				array(1 => array('pipe', 'w')), $tubos);
			$procesos[] = array($proceso, $tubos[1]);
		}

		$cantidad = 0;

		foreach ($procesos as list($proceso, $tubo))
		{
			$texto = trim(stream_get_contents($tubo));
			fclose($tubo);
			proc_close($proceso);
			$cantidad += $texto === 'SI' ? 1 : 0;

			// Un error de la base no cuenta como "sin stock"
			if ($texto !== 'SI' && $texto !== 'NO')
			{
				$this->_ver('Respuesta inesperada: '.$texto, FALSE);
			}
		}

		return $cantidad;
	}

	private function _crear_datos()
	{
		$this->db->insert('marcas', array('nombre' => self::MARCA));
		$this->db->insert('productos', array('marca_id' => $this->db->insert_id(), 'nombre' => 'Modelo',
			'categoria' => 'Prueba', 'precio' => '549.90', 'activo' => 0));
		$producto_id = $this->db->insert_id();

		foreach (array(41, 42) as $talla)
		{
			$this->db->insert('producto_tallas', array('producto_id' => $producto_id, 'genero' => 'VARON', 'talla' => $talla));
			$this->tallas[] = $this->db->insert_id();
		}
	}

	private function _borrar_datos()
	{
		$pedidos = $this->db->select('pedido_id')->where('marca', self::MARCA)->get('detalle_pedido')->result();

		foreach (array_unique(array_column($pedidos, 'pedido_id')) as $id)
		{
			$this->db->where('pedido_id', $id)->delete('detalle_pedido');
			$this->db->where('id', $id)->delete('pedidos');
		}

		$marca = $this->db->where('nombre', self::MARCA)->get('marcas')->row();

		if ($marca)
		{
			foreach ($this->db->where('marca_id', $marca->id)->get('productos')->result() as $producto)
			{
				$this->db->where('producto_id', $producto->id)->delete('producto_tallas');
				$this->db->where('id', $producto->id)->delete('productos');
			}

			$this->db->where('id', $marca->id)->delete('marcas');
		}
	}

	// $cantidades: posición de la talla => pares. Devuelve el id del pedido
	private function _pedido($cantidades, $precios = array('549.90', '549.90'))
	{
		$items = array();

		foreach ($cantidades as $i => $cantidad)
		{
			$items[] = array('producto_talla_id' => $this->tallas[$i], 'marca' => self::MARCA, 'nombre_producto' => 'Modelo',
				'genero' => 'VARON', 'talla' => 41 + $i, 'cantidad' => $cantidad, 'precio' => $precios[$i]);
		}

		$token = $this->Pedido_model->crear(
			array('nombre' => 'Prueba', 'correo' => 'prueba@example.com', 'telefono' => '900000000'), $items);

		return $this->Pedido_model->obtener_por_token($token)->id;
	}

	// Deja las dos tallas con este stock y sin reservas de pruebas anteriores
	private function _stock($primera, $segunda)
	{
		foreach (array($primera, $segunda) as $i => $stock)
		{
			$pedidos = $this->db->select('pedido_id')->where('producto_talla_id', $this->tallas[$i])->get('detalle_pedido')->result();
			$this->db->where_in('id', array_column($pedidos, 'pedido_id'))->where('reserva_estado', 'ACTIVA')
				->update('pedidos', array('reserva_estado' => 'LIBERADA'));
			$this->db->where('id', $this->tallas[$i])->update('producto_tallas', array('stock' => $stock, 'reservado' => 0));
		}
	}

	private function _cambiar_hora($pedido_id, $hora)
	{
		$this->db->where('id', $pedido_id)->update('pedidos', array('reserva_vence_en' => $hora));
	}

	private function _leer($pedido_id)
	{
		return $this->db->where('id', $pedido_id)->get('pedidos')->row();
	}

	private function _talla($i)
	{
		return $this->db->where('id', $this->tallas[$i])->get('producto_tallas')->row();
	}

	private function _reservado($i)
	{
		return (int) $this->_talla($i)->reservado;
	}

	private function _ver($nombre, $correcto)
	{
		$this->fallos += $correcto ? 0 : 1;
		echo ($correcto ? 'OK     ' : 'FALLA  ').$nombre.PHP_EOL;
	}
}
