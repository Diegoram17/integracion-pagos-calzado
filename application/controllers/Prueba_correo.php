<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Prueba_Controller.php';
require_once APPPATH.'libraries/Correo_pedido.php';

// Gmail de mentira: usa la clase real, pero no envía nada
class Correo_falso extends Correo_pedido {

	public $llamadas = array();
	public $permiso = 200;
	public $envio = 200;

	protected function _llamar($direccion, $cabeceras, $cuerpo)
	{
		$this->llamadas[] = array('direccion' => $direccion, 'cabeceras' => $cabeceras, 'cuerpo' => $cuerpo);

		if (strpos($direccion, 'https://oauth2.googleapis.com/') === 0)
		{
			return array('http' => $this->permiso, 'datos' => $this->permiso === 200 ? array('access_token' => 'TEMPORAL') : array('error' => 'invalid_grant'));
		}

		return array('http' => $this->envio, 'datos' => array('id' => 'MENSAJE'));
	}

	// Mensajes enviados, ya decodificados
	public function mensajes()
	{
		$mensajes = array();

		foreach ($this->llamadas as $llamada)
		{
			if (strpos($llamada['direccion'], 'https://gmail.googleapis.com/') === 0)
			{
				$mensajes[] = base64_decode(strtr(json_decode($llamada['cuerpo'], TRUE)['raw'], '-_', '+/'));
			}
		}

		return $mensajes;
	}
}

// Pruebas del correo del pedido, sin internet. Solo desde la consola: php index.php prueba_correo
class Prueba_correo extends Prueba_Controller {

	protected function _probar()
	{
		$this->_stock(9, 9);
		$gmail = $this->_usar_falso();
		$pago = $this->_pagado(array(0 => 2));
		$pedido = $this->_leer($pago->pedido_id);
		$mensajes = $gmail->mensajes();
		$mensaje = $mensajes ? $mensajes[0] : '';
		$texto = $this->_parte($mensaje, 'text/html');

		$this->_ver('Al quedar PAGADO sale un solo correo', count($mensajes) === 1 && $pedido->estado === 'PAGADO');
		$this->_ver('Queda registrado como ENVIADO, con su fecha', $pedido->correo_estado === 'ENVIADO' && $pedido->correo_en !== NULL);
		$this->_ver('Va al correo del pedido, desde la tienda', strpos($mensaje, "To: prueba@example.com\r\n") !== FALSE
			&& strpos($mensaje, '<tienda@example.com>') !== FALSE);
		$this->_ver('Lleva el código, los pares, el total y el IGV', strpos($texto, $pedido->codigo) !== FALSE && strpos($texto, 'Varón 41') !== FALSE
			&& strpos($texto, 'S/ 1,099.80') !== FALSE && strpos($texto, soles($pedido->igv)) !== FALSE);
		$this->_ver('Lleva el enlace del pedido, también en texto simple', strpos($texto, site_url('pedido/ver/'.$pedido->token)) !== FALSE
			&& strpos($this->_parte($mensaje, 'text/plain'), site_url('pedido/ver/'.$pedido->token)) !== FALSE);
		$this->_ver('La clave de Google solo va a pedir el permiso', strpos($gmail->llamadas[0]['cuerpo'], 'SECRETO-FALSO') !== FALSE
			&& strpos(json_encode($gmail->llamadas[1]), 'SECRETO-FALSO') === FALSE);

		$this->Pago_model->confirmar($pago->id, $this->_cobrado($pago));
		$this->correo_pedido->enviar($pago->pedido_id);
		$this->_ver('Un aviso repetido no envía otro', count($gmail->mensajes()) === 1);

		$id = $this->_pedido(array(0 => 1));
		$this->correo_pedido->enviar($id);
		$this->_ver('Un pedido sin pagar no envía correo', count($gmail->mensajes()) === 1 && $this->_leer($id)->correo_estado === 'SIN_ENVIAR');

		$this->_probar_fallos();
		$this->_probar_datos_raros();

		// Seis avisos del mismo pago a la vez
		$this->_stock(5, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$enviados = $this->_lanzar('confirmar', array_fill(0, self::CLIENTES, $pago->pedido_id));
		$this->_ver('Seis avisos a la vez envían un solo correo', $enviados === 1 && $this->_leer($pago->pedido_id)->correo_estado === 'ENVIADO');
	}

	// Un aviso de la prueba simultánea. Responde SI solo quien envió el correo
	public function cliente($accion, $pedido_id, $salida)
	{
		$gmail = $this->_usar_falso();
		$pago = $this->Pago_model->ultimo($pedido_id);
		$this->_esperar($salida);
		$this->Pago_model->confirmar($pago->id, $this->_cobrado($pago));
		echo count($gmail->mensajes()) === 1 ? 'SI' : 'NO';
	}

	private function _probar_fallos()
	{
		foreach (array('Si Google anuló el permiso' => array('permiso', 400), 'Si Gmail falla' => array('envio', 500),
			'Si no hay conexión' => array('permiso', 0)) as $caso => $fallo)
		{
			$gmail = $this->_usar_falso();
			$gmail->{$fallo[0]} = $fallo[1];
			$pedido = $this->_leer($this->_pagado(array(1 => 1))->pedido_id);
			$this->_ver($caso.': el pedido sigue PAGADO y se registra el error', $pedido->estado === 'PAGADO' && $pedido->correo_estado === 'ERROR');
		}

		$gmail = $this->_usar_falso();
		$this->config->set_item('gmail_permiso', '');
		$pedido = $this->_leer($this->_pagado(array(1 => 1))->pedido_id);
		$this->_ver('Sin configurar, no intenta enviar y el pedido queda PAGADO', $pedido->estado === 'PAGADO'
			&& $pedido->correo_estado === 'SIN_ENVIAR' && count($gmail->llamadas) === 0);
	}

	private function _probar_datos_raros()
	{
		$gmail = $this->_usar_falso();
		$pago = $this->_iniciado(array(1 => 1));
		$this->db->where('pedido_id', $pago->pedido_id)->update('detalle_pedido', array('nombre_producto' => '<script>x</script>'));
		$this->db->where('id', $pago->pedido_id)->update('pedidos', array('nombre' => 'Entra a sitio-malo.com'));
		$this->Pago_model->confirmar($pago->id, $this->_cobrado($pago));
		$mensajes = $gmail->mensajes();
		$texto = $mensajes ? $this->_parte($mensajes[0], 'text/html') : '';
		$this->_ver('Los datos se escapan', strpos($texto, '&lt;script&gt;') !== FALSE && strpos($texto, '<script>') === FALSE);
		$this->_ver('El nombre no se incluye: serviría para enviar mensajes a otros', $texto !== '' && strpos($texto, 'sitio-malo') === FALSE);

		$gmail = $this->_usar_falso();
		$pago = $this->_iniciado(array(1 => 1));
		$this->db->where('id', $pago->pedido_id)->update('pedidos', array('correo' => "a@example.com\r\nBcc: otro@example.com"));
		$this->Pago_model->confirmar($pago->id, $this->_cobrado($pago));
		$this->_ver('Un correo con líneas agregadas no se envía', count($gmail->mensajes()) === 0
			&& $this->_leer($pago->pedido_id)->correo_estado === 'ERROR');
	}

	private function _usar_falso()
	{
		foreach (array('gmail_cliente_id' => 'CLIENTE-FALSO', 'gmail_cliente_secreto' => 'SECRETO-FALSO',
			'gmail_permiso' => 'PERMISO-FALSO', 'gmail_remitente' => 'tienda@example.com') as $clave => $valor)
		{
			$this->config->set_item($clave, $valor);
		}

		return $this->correo_pedido = new Correo_falso();
	}

	// Pedido con un pago en curso, como si la orden ya existiera
	private function _iniciado($cantidades)
	{
		$id = $this->_pedido($cantidades);
		$this->Reserva_model->reservar($id);
		$this->db->insert('pagos', array('pedido_id' => $id, 'metodo' => 'YAPE', 'pasarela' => 'MERCADO_PAGO',
			'referencia' => 'PAG-'.strtoupper(bin2hex(random_bytes(12))), 'codigo_externo' => 'ORDTST'.strtoupper(bin2hex(random_bytes(8))),
			'monto' => $this->_leer($id)->total, 'moneda' => 'PEN', 'estado' => 'PENDIENTE', 'creado_en' => date('Y-m-d H:i:s')));

		return $this->Pago_model->ultimo($id);
	}

	private function _pagado($cantidades)
	{
		$pago = $this->_iniciado($cantidades);
		$this->Pago_model->confirmar($pago->id, $this->_cobrado($pago));
		return $pago;
	}

	private function _cobrado($pago)
	{
		return array('codigo' => $pago->codigo_externo, 'estado' => 'PAGADO', 'monto' => $pago->monto,
			'moneda' => 'PEN', 'transaccion' => 'TRX-PRUEBA', 'pagado_en' => date('Y-m-d H:i:s'));
	}

	// Una de las dos versiones del mensaje, ya decodificada
	private function _parte($mensaje, $tipo)
	{
		$partes = explode('Content-Type: '.$tipo, $mensaje);
		$cuerpo = isset($partes[1]) ? explode("\r\n\r\n", $partes[1], 2) : array();
		return isset($cuerpo[1]) ? base64_decode(explode("\r\n--", $cuerpo[1])[0]) : '';
	}
}
