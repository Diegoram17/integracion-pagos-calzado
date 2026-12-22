<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Carro de compra: ver, agregar y cambiar cantidades
class Carro extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->load->model('Producto_model');
	}

	// Paso 1: resumen del carro
	public function index()
	{
		$this->load->view('carro/index', array(
			'titulo' => 'Tu carro',
			'paso'   => 1,
			'lineas' => $this->_lineas()
		));
	}

	// Contenido del panel derecho. Lo pide tienda.js al abrirlo
	public function panel()
	{
		$this->output->set_header('Cache-Control: no-store');
		$this->load->view('carro/panel', array('lineas' => $this->_lineas()));
	}

	// Botón "Agregar al carro" de la página del producto
	public function agregar()
	{
		$this->_solo_post();

		$productos = $this->Producto_model->obtener_activos();
		$producto_id = $this->_leer_entero('producto_id');
		$talla_id = $this->_leer_entero('talla_id');
		$cantidad = min(max($this->_leer_entero('cantidad'), 1), Carro_compra::CANTIDAD_MAXIMA);

		if ( ! isset($productos[$producto_id]))
		{
			show_404();
		}

		$producto = $productos[$producto_id];
		$carro = $this->carro_compra->leer();
		$ya_tiene = isset($carro[$talla_id]) ? $carro[$talla_id] : 0;

		// La talla se busca solo entre las de este producto
		if ( ! isset($producto->tallas[$talla_id]))
		{
			$talla_id = 0;
			$error = 'Elige una talla.';
		}
		elseif ($ya_tiene + $cantidad > Carro_compra::CANTIDAD_MAXIMA)
		{
			$error = 'Puedes llevar hasta '.Carro_compra::CANTIDAD_MAXIMA.' pares por talla.';
		}
		elseif ($ya_tiene === 0 && count($carro) >= Carro_compra::LINEAS_MAXIMAS)
		{
			$error = 'Tu carro está lleno. Quita un producto para agregar otro.';
		}
		else
		{
			$error = $this->carro_compra->problema($producto->tallas[$talla_id], $ya_tiene + $cantidad);
		}

		if ($error !== '' && $ya_tiene > 0)
		{
			$error .= ' Ya tienes '.$ya_tiene.' en tu carro.';
		}

		// Con JavaScript, la página se queda donde está y solo recibe el mensaje
		if ($error !== '' && $this->input->is_ajax_request())
		{
			$this->output
				->set_status_header(422)
				->set_content_type('text/plain')
				->set_output($error);
			return;
		}

		if ($error !== '')
		{
			$this->load->view('tienda/producto', array(
				'titulo'       => $producto->marca.' '.$producto->nombre,
				'producto'     => $producto,
				'relacionados' => $this->Producto_model->relacionados($productos, $producto),
				'talla_id'     => $talla_id,
				'cantidad'     => $cantidad,
				'error'        => $error
			));
			return;
		}

		$this->carro_compra->poner($talla_id, $ya_tiene + $cantidad);
		$this->_responder();
	}

	// Cambia la cantidad de una línea o la quita
	public function cambiar()
	{
		$this->_solo_post();

		$talla_id = $this->_leer_entero('talla_id');
		$carro = $this->carro_compra->leer();

		// Solo cambia lo que ya está en el carro
		if (isset($carro[$talla_id]))
		{
			$cantidad = $this->_leer_entero('cantidad');

			if ($this->input->post('quitar') !== NULL)
			{
				$this->carro_compra->poner($talla_id, 0);
			}
			elseif ($cantidad > 0)
			{
				$this->carro_compra->poner($talla_id, $cantidad);
			}
		}

		$this->_responder();
	}

	// Con JavaScript devuelve el panel actualizado; sin él, va a la página del carro
	private function _responder()
	{
		if ($this->input->is_ajax_request())
		{
			$this->panel();
			return;
		}

		redirect('carro', 'location', 303);
	}

	private function _lineas()
	{
		return $this->carro_compra->lineas($this->Producto_model->obtener_activos());
	}

	private function _solo_post()
	{
		if ($this->input->method() !== 'post')
		{
			redirect('carro');
		}
	}

	// Solo enteros positivos. Negativos, decimales y letras cuentan como 0
	private function _leer_entero($campo)
	{
		$valor = $this->input->post($campo);
		return (is_string($valor) && ctype_digit($valor)) ? (int) $valor : 0;
	}
}
