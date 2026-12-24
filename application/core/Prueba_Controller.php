<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Parte común de las pruebas de consola. Cada prueba usa una marca y un producto
// propios, ocultos en la tienda, y los borra al terminar
abstract class Prueba_Controller extends CI_Controller {

	const CLIENTES = 6;

	protected $marca;
	protected $tallas = array();
	private $fallos = 0;

	public function __construct()
	{
		parent::__construct();

		if ( ! is_cli())
		{
			show_404();
		}

		$this->load->model(array('Pedido_model', 'Producto_model', 'Reserva_model', 'Pago_model'));
		$this->marca = strtoupper(get_class($this));
		$this->config->set_item('gmail_permiso', ''); // ninguna prueba envía correos de verdad
	}

	// Las comprobaciones de cada prueba
	abstract protected function _probar();

	public function index()
	{
		$this->_borrar_datos(); // restos de una prueba interrumpida
		$this->_crear_datos();
		$this->_probar();
		$this->_borrar_datos();

		echo PHP_EOL.($this->fallos === 0 ? 'TODO CORRECTO' : 'FALLARON: '.$this->fallos).PHP_EOL;
		exit($this->fallos === 0 ? 0 : 1);
	}

	// Un cliente de la prueba simultánea espera la hora de salida
	protected function _esperar($salida)
	{
		while (microtime(TRUE) * 1000 < (float) $salida)
		{
			usleep(200);
		}
	}

	// Abre un proceso por pedido y cuenta cuántos responden SI
	protected function _lanzar($accion, $pedidos)
	{
		$salida = (int) ((microtime(TRUE) + 1.5) * 1000);
		$procesos = array();

		foreach ($pedidos as $pedido_id)
		{
			$proceso = proc_open(
				array(PHP_BINARY, FCPATH.'index.php', strtolower(get_class($this)), 'cliente', $accion, (string) $pedido_id, (string) $salida),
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

	protected function _crear_datos()
	{
		$this->db->insert('marcas', array('nombre' => $this->marca));
		$this->db->insert('productos', array('marca_id' => $this->db->insert_id(), 'nombre' => 'Modelo',
			'categoria' => 'Prueba', 'precio' => '549.90', 'activo' => 0));
		$producto_id = $this->db->insert_id();

		foreach (array(41, 42) as $talla)
		{
			$this->db->insert('producto_tallas', array('producto_id' => $producto_id, 'genero' => 'VARON', 'talla' => $talla));
			$this->tallas[] = $this->db->insert_id();
		}
	}

	protected function _borrar_datos()
	{
		$this->db->like('evento_id', 'PRUEBA-', 'after')->delete('eventos_pago');
		$pedidos = $this->db->select('pedido_id')->where('marca', $this->marca)->get('detalle_pedido')->result();

		foreach (array_unique(array_column($pedidos, 'pedido_id')) as $id)
		{
			foreach ($this->db->where('pedido_id', $id)->get('pagos')->result() as $pago)
			{
				$this->db->where('id', $pago->id)->delete('pagos');
			}

			$this->db->where('pedido_id', $id)->delete('detalle_pedido');
			$this->db->where('id', $id)->delete('pedidos');
		}

		$marca = $this->db->where('nombre', $this->marca)->get('marcas')->row();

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
	protected function _pedido($cantidades, $precios = array('549.90', '549.90'))
	{
		$items = array();

		foreach ($cantidades as $i => $cantidad)
		{
			$items[] = array('producto_talla_id' => $this->tallas[$i], 'marca' => $this->marca, 'nombre_producto' => 'Modelo',
				'genero' => 'VARON', 'talla' => 41 + $i, 'cantidad' => $cantidad, 'precio' => $precios[$i]);
		}

		$token = $this->Pedido_model->crear(
			array('nombre' => 'Prueba', 'correo' => 'prueba@example.com', 'telefono' => '900000000'), $items);

		return $this->Pedido_model->obtener_por_token($token)->id;
	}

	// Deja las dos tallas con este stock y sin reservas de pruebas anteriores
	protected function _stock($primera, $segunda)
	{
		foreach (array($primera, $segunda) as $i => $stock)
		{
			$pedidos = $this->db->select('pedido_id')->where('producto_talla_id', $this->tallas[$i])->get('detalle_pedido')->result();

			if ($pedidos)
			{
				$this->db->where_in('id', array_column($pedidos, 'pedido_id'))->where('reserva_estado', 'ACTIVA')
					->update('pedidos', array('reserva_estado' => 'LIBERADA'));
			}

			$this->db->where('id', $this->tallas[$i])->update('producto_tallas', array('stock' => $stock, 'reservado' => 0));
		}
	}

	protected function _cambiar_hora($pedido_id, $hora)
	{
		$this->db->where('id', $pedido_id)->update('pedidos', array('reserva_vence_en' => $hora));
	}

	protected function _leer($pedido_id)
	{
		return $this->db->where('id', $pedido_id)->get('pedidos')->row();
	}

	protected function _talla($i)
	{
		return $this->db->where('id', $this->tallas[$i])->get('producto_tallas')->row();
	}

	protected function _reservado($i)
	{
		return (int) $this->_talla($i)->reservado;
	}

	protected function _ver($nombre, $correcto)
	{
		$this->fallos += $correcto ? 0 : 1;
		echo ($correcto ? 'OK     ' : 'FALLA  ').$nombre.PHP_EOL;
	}
}
