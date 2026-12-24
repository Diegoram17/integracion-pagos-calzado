<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Portada con el catálogo y página de cada producto
class Tienda extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Producto_model');
	}

	// Portada y catálogo. Los filtros llegan en la dirección (GET),
	// así una búsqueda se puede compartir o guardar
	public function index()
	{
		$productos = $this->Producto_model->obtener_activos();
		$opciones = $this->_opciones($productos);

		$filtros = array('genero' => (string) current($this->_leer_lista('genero', $opciones['genero'])));

		// Con un género elegido solo valen sus tallas
		if ($filtros['genero'] === 'dama')
		{
			$opciones['talla'] = array_filter($opciones['talla'], function ($talla) { return $talla <= 39; });
		}
		elseif ($filtros['genero'] === 'varon')
		{
			$opciones['talla'] = array_filter($opciones['talla'], function ($talla) { return $talla >= 39; });
		}

		foreach (array('categoria', 'talla', 'marca', 'precio') as $grupo)
		{
			$filtros[$grupo] = $this->_leer_lista($grupo, $opciones[$grupo]);
		}

		$orden = current($this->_leer_lista('orden', $opciones['orden']));
		$orden = $orden === FALSE ? 'destacados' : $orden;
		$hay_filtros = count(array_filter($filtros)) > 0;

		$productos = $this->Producto_model->filtrar($productos, $filtros);

		$this->load->view('tienda/index', array(
			'titulo'       => 'Zapatillas',
			'productos'    => $this->Producto_model->ordenar($productos, $orden),
			'encabezado'   => $this->_encabezado($filtros, $opciones),
			'opciones'     => $opciones,
			'filtros'      => $filtros,
			'orden'        => $orden,
			'hay_filtros'  => $hay_filtros,
			'con_portada'  => ! $hay_filtros && $orden === 'destacados'
		));
	}

	// Opciones válidas de cada filtro: valor en la dirección => texto visible
	private function _opciones($productos)
	{
		$opciones = array(
			'genero'    => array('varon' => 'Varón', 'dama' => 'Dama'),
			'categoria' => array(),
			'talla'     => array(),
			'marca'     => array(),
			'precio'    => array('hasta-500' => 'Hasta S/ 500', '500-600' => 'S/ 500 a S/ 600', 'mas-600' => 'Más de S/ 600'),
			'orden'     => array('destacados' => 'Destacados', 'menor-precio' => 'Menor precio', 'mayor-precio' => 'Mayor precio', 'nombre' => 'Nombre')
		);

		foreach ($productos as $producto)
		{
			$opciones['categoria'][strtolower($producto->categoria)] = $producto->categoria;
			$opciones['marca'][url_title($producto->marca, '-', TRUE)] = $producto->marca;

			foreach ($producto->tallas as $talla)
			{
				$opciones['talla'][$talla->talla] = $talla->talla;
			}
		}

		asort($opciones['marca']);
		ksort($opciones['talla']);

		return $opciones;
	}

	// Lee un filtro y descarta todo lo que no esté entre las opciones
	private function _leer_lista($nombre, $opciones)
	{
		$validos = array();

		foreach ((array) $this->input->get($nombre) as $valor)
		{
			if (is_string($valor) && isset($opciones[$valor]))
			{
				$validos[] = $valor;
			}
		}

		return array_values(array_unique($validos));
	}

	// Título según el filtro: "Zapatillas: Running", "Zapatillas para dama"...
	private function _encabezado($filtros, $opciones)
	{
		$base = count($filtros['categoria']) === 1
			? 'Zapatillas: '.$opciones['categoria'][$filtros['categoria'][0]]
			: 'Zapatillas';

		return $filtros['genero'] === '' ? $base : $base.' para '.($filtros['genero'] === 'varon' ? 'varón' : 'dama');
	}

	// Qué datos usa la tienda y para qué. El contacto es el correo de la tienda
	public function privacidad()
	{
		$this->config->load('pagos');
		$this->load->view('tienda/privacidad', array(
			'titulo'   => 'Política de privacidad',
			'contacto' => (string) $this->config->item('gmail_remitente')
		));
	}

	// Detalle: producto/nike-pegasus-41
	public function producto($slug = '')
	{
		$productos = $this->Producto_model->obtener_activos();

		foreach ($productos as $producto)
		{
			if ($producto->slug === $slug)
			{
				$this->load->view('tienda/producto', array(
					'titulo'       => $producto->marca.' '.$producto->nombre,
					'producto'     => $producto,
					'relacionados' => $this->Producto_model->relacionados($productos, $producto),
					'talla_id'     => 0,
					'cantidad'     => 1,
					'error'        => ''
				));
				return;
			}
		}

		show_404();
	}
}
