<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Crea y muestra los pedidos
class Pedido extends MY_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('Producto_model', 'Pedido_model', 'Intento_model', 'Pago_model'));
	}

	// Paso 2: pide los datos del comprador
	public function datos()
	{
		$this->_ver_datos($this->_lineas_listas(), array('nombre' => '', 'correo' => '', 'telefono' => ''));
	}

	// Recibe los datos, crea el pedido y pasa al paso 3
	public function crear()
	{
		if ($this->input->method() !== 'post')
		{
			redirect('pedido/datos');
		}

		// El carro solo aporta tallas y cantidades; los precios salen de la base.
		// Un precio o total enviado por el navegador se ignora.
		$lineas = $this->_lineas_listas();
		$comprador = array(
			'nombre'   => $this->_leer_texto('nombre'),
			'correo'   => $this->_leer_texto('correo'),
			'telefono' => str_replace(' ', '', $this->_leer_texto('telefono'))
		);

		if ( ! $this->_validar_comprador($comprador))
		{
			// Muestra cada error y conserva lo escrito
			$this->_ver_datos($lineas, $comprador);
			return;
		}

		// Evita que un programa llene la base de pedidos
		if ( ! $this->Intento_model->permitir())
		{
			$this->output->set_status_header(429);
			$this->_ver_datos($lineas, $comprador,
				'Creaste muchos pedidos en poco tiempo. Espera unos minutos e intenta de nuevo.');
			return;
		}

		$token = $this->Pedido_model->crear($comprador, $this->_armar_items($lineas));

		if ($token === FALSE)
		{
			show_error('No se pudo guardar el pedido. Intenta de nuevo.', 500, 'Error');
		}

		$this->carro_compra->vaciar();

		// 303: recargar la página del pedido no vuelve a enviar el formulario
		redirect('pedido/ver/'.$token, 'location', 303);
	}

	// Paso 3: muestra el pedido y las formas de pago, usando su token secreto
	public function ver($token = '')
	{
		$pedido = $this->Pedido_model->obtener_por_token($token);

		if ($pedido === NULL)
		{
			show_404();
		}

		$this->_ver_pedido($pedido);
	}

	// La página pregunta aquí cada pocos segundos si cambió el pago.
	// El estado sale del banco y de la base; el navegador solo lo muestra
	public function estado($token = '')
	{
		$pedido = $this->Pedido_model->obtener_por_token($token);

		if ($pedido === NULL)
		{
			show_404();
		}

		$this->Pago_model->actualizar($pedido->id);
		$pago = $this->Pago_model->ultimo($pedido->id);

		$this->_proteger_pagina();
		$this->output
			->set_content_type('application/json')
			->set_output(json_encode(array('estado' => $pago ? $pago->estado : NULL)));
	}

	// Inicia el pago. El token viaja en el formulario, no en la dirección
	public function pagar()
	{
		$pedido = $this->_pedido_enviado();

		$medio = $this->input->post('medio');

		if ($medio === 'QR')
		{
			$resultado = $this->Pago_model->iniciar_qr($pedido->id);
		}
		elseif ($medio === 'TARJETA' && $this->_tarjeta_activa())
		{
			// Mercado Pago cambió la tarjeta por un token: es lo único que llega aquí.
			// Si el navegador enviara un importe, se ignora
			$resultado = $this->Pago_model->iniciar_tarjeta($pedido->id, array(
				'token'  => $this->input->post('token_pago'),
				'marca'  => $this->input->post('marca'),
				'tipo'   => $this->input->post('tipo'),
				'cuotas' => $this->input->post('cuotas')
			));
		}
		elseif ($medio === 'YAPE' && $this->_tarjeta_activa())
		{
			$resultado = $this->Pago_model->iniciar_yape($pedido->id, $this->input->post('token_pago'));
		}
		elseif ($medio === 'MERCADO_PAGO' && $this->_tarjeta_activa())
		{
			$resultado = $this->Pago_model->iniciar_mercado_pago($pedido->id, site_url('pedido/ver/'.$pedido->token));
		}
		else
		{
			$resultado = array('exito' => FALSE, 'mensaje' => 'Elige una forma de pago disponible.');
		}

		if ( ! $resultado['exito'])
		{
			$this->_volver_con_aviso($pedido, $resultado['mensaje']);
		}

		// 303: recargar la página no vuelve a iniciar el pago.
		// El enlace, si hay, lleva a Mercado Pago; ya se comprobó que es suyo
		redirect(isset($resultado['enlace']) ? $resultado['enlace'] : 'pedido/ver/'.$pedido->token, 'location', 303);
	}

	// Cancela el pago en Mercado Pago para elegir otra forma
	public function cancelar()
	{
		$pedido = $this->_pedido_enviado();
		$resultado = $this->Pago_model->cancelar($pedido->id);

		if ( ! $resultado['exito'])
		{
			$this->_volver_con_aviso($pedido, $resultado['mensaje']);
		}

		redirect('pedido/ver/'.$pedido->token, 'location', 303);
	}

	// Panel de práctica: hace de cliente que paga desde su banco.
	// Solo avisa al banco simulado; no cambia el pedido ni el pago
	public function simular()
	{
		if ( ! $this->_en_simulador())
		{
			show_404();
		}

		$pedido = $this->_pedido_enviado();
		$pago = $this->Pago_model->ultimo($pedido->id);
		$importe = $this->input->post('importe');

		if ( ! $pago OR $pago->metodo !== 'QR' OR ! $pago->codigo_externo OR ! in_array($importe, array('correcto', 'distinto'), TRUE))
		{
			show_404();
		}

		$resultado = $this->banco_qr->simular_pago($pago->codigo_externo, $importe === 'correcto' ? $pago->monto : '1.00');

		if ( ! $resultado['exito'])
		{
			$this->_volver_con_aviso($pedido, $resultado['mensaje']);
		}

		redirect('pedido/ver/'.$pedido->token, 'location', 303);
	}

	// Pedido del formulario enviado. Solo acepta POST, que CodeIgniter revisa con CSRF
	private function _pedido_enviado()
	{
		$pedido = $this->input->method() === 'post'
			? $this->Pedido_model->obtener_por_token($this->input->post('token'))
			: NULL;

		if ($pedido === NULL)
		{
			show_404();
		}

		return $pedido;
	}

	// Tarjeta, Yape y Mercado Pago se ofrecen solo si están encendidos y con sus dos claves
	private function _tarjeta_activa()
	{
		return $this->config->item('modo_tarjeta') === 'PRUEBAS'
			&& $this->config->item('mp_public_key') && $this->config->item('mp_access_token');
	}

	private function _en_simulador()
	{
		return $this->config->item('modo_qr') === 'SIMULADOR';
	}

	// Muestra el aviso en la página del pedido. Se redirige para que recargar
	// no envíe el pago otra vez. La cookie dura lo justo y se borra al leerla
	private function _volver_con_aviso($pedido, $aviso)
	{
		$this->input->set_cookie('aviso_pago', $aviso, 60);
		redirect('pedido/ver/'.$pedido->token, 'location', 303);
	}

	private function _ver_pedido($pedido)
	{
		$aviso = (string) $this->input->cookie('aviso_pago');

		if ($aviso !== '')
		{
			$this->input->set_cookie('aviso_pago', '', '');
		}

		// Primero el pago: si ya se pagó, sus pares no deben volver a la venta.
		// Así también se confirma sin JavaScript o si el cliente vuelve después
		$this->Pago_model->actualizar($pedido->id);
		$this->Reserva_model->liberar_vencidas();
		$pedido = $this->Pedido_model->obtener_por_token($pedido->token);
		$pago = $this->Pago_model->ultimo($pedido->id);
		$banco = NULL;

		// Un aviso viejo no debe contradecir un pago confirmado
		if ($pedido->estado === 'PAGADO')
		{
			$aviso = '';
		}

		// Lo que sabe el banco simulado, solo para el panel de práctica
		if ($pago && $pago->metodo === 'QR' && $pago->codigo_externo && $this->_en_simulador())
		{
			$consulta = $this->banco_qr->consultar($pago->codigo_externo);
			$banco = $consulta['exito'] ? $consulta['datos'] : NULL;
		}

		$quedan_intentos = $this->Pago_model->quedan_intentos($pedido->id);

		// Explica por qué hay que pagar otra vez, también al volver más tarde
		if ($aviso === '' && $pago && ($pago->estado === 'RECHAZADO' OR ($pago->estado === 'ANULADO' && $pago->metodo === 'MERCADO_PAGO')))
		{
			$aviso = $pago->motivo;
		}

		$this->_proteger_pagina();

		$this->load->view('pedido/ver', array(
			'titulo'  => 'Pedido '.$pedido->codigo,
			// Con el pago confirmado, los tres pasos quedan terminados
			'paso'    => $pedido->estado === 'PAGADO' ? 4 : 3,
			'privada' => TRUE,
			'pedido'  => $pedido,
			'pago'    => $pago,
			'banco'   => $banco,
			'aviso'   => $aviso,
			// La Public Key puede verse en el navegador; el Access Token nunca sale del servidor
			'llave'   => $this->_tarjeta_activa() && $quedan_intentos ? $this->config->item('mp_public_key') : '',
			'sin_intentos' => ! $quedan_intentos,
			'detalle' => $this->Pedido_model->obtener_detalle($pedido->id)
		));
	}

	// El token va en la dirección: no se comparte, no se indexa ni se guarda
	private function _proteger_pagina()
	{
		$this->output
			->set_header('Referrer-Policy: no-referrer')
			->set_header('X-Robots-Tag: noindex, nofollow')
			->set_header('Cache-Control: no-store');
	}

	// Líneas del carro. Si está vacío o falta stock, vuelve al carro, que explica el problema
	private function _lineas_listas()
	{
		$lineas = $this->carro_compra->lineas($this->Producto_model->obtener_activos());

		if (empty($lineas) OR array_filter(array_column($lineas, 'problema')))
		{
			redirect('carro', 'location', 303);
		}

		return $lineas;
	}

	private function _ver_datos($lineas, $comprador, $aviso = '')
	{
		$this->load->view('pedido/datos', array(
			'titulo'    => 'Tus datos',
			'paso'      => 2,
			'lineas'    => $lineas,
			'comprador' => $comprador,
			'aviso'     => $aviso
		));
	}

	// Lee un campo de texto y quita los espacios de los extremos
	private function _leer_texto($campo)
	{
		$valor = $this->input->post($campo);
		return is_string($valor) ? trim($valor) : '';
	}

	// Copia los datos del momento para guardarlos en el detalle
	private function _armar_items($lineas)
	{
		$items = array();

		foreach ($lineas as $linea)
		{
			$items[] = array(
				'producto_talla_id' => $linea['talla']->id,
				'marca'             => $linea['producto']->marca,
				'nombre_producto'   => $linea['producto']->nombre,
				'genero'            => $linea['talla']->genero,
				'talla'             => $linea['talla']->talla,
				'cantidad'          => $linea['cantidad'],
				'precio'            => $linea['producto']->precio
			);
		}

		return $items;
	}

	// Revisa nombre, correo y celular
	private function _validar_comprador($comprador)
	{
		$this->load->library('form_validation');
		$this->form_validation->set_data($comprador);

		$this->form_validation->set_rules('nombre', 'nombre', 'required|min_length[3]|max_length[100]');
		$this->form_validation->set_rules('correo', 'correo', 'required|max_length[150]|valid_email');
		$this->form_validation->set_rules('telefono', 'celular',
			array('required', 'regex_match[/\A9[0-9]{8}\z/]'));

		$this->form_validation->set_message(array(
			'required'    => 'Escribe tu {field}.',
			'min_length'  => 'El {field} debe tener al menos {param} caracteres.',
			'max_length'  => 'El {field} no puede pasar de {param} caracteres.',
			'valid_email' => 'Escribe un correo válido, como nombre@correo.com.',
			'regex_match' => 'El celular debe tener 9 dígitos y empezar en 9.'
		));

		return $this->form_validation->run();
	}
}
