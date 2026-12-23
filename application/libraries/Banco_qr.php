<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Pasarela.php';

// Banco simulado para cobrar con QR. Usa solo su tabla, simulador_pasarela:
// no conoce ni modifica los pedidos y pagos de la tienda, igual que uno real
class Banco_qr implements Pasarela {

	private $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->config->load('pagos');
	}

	// Crea un QR pendiente y devuelve su código y su imagen.
	// La referencia y el vencimiento son parte del contrato, pero este
	// simulador no los guarda: el vencimiento lo controla la tienda
	public function crear($referencia, $monto, $moneda, $vence_en)
	{
		if ( ! $this->_activo())
		{
			return $this->_sin_configurar();
		}

		if ( ! $this->_monto_valido($monto) OR ! preg_match('/\A[A-Z]{3}\z/', (string) $moneda))
		{
			return $this->_respuesta(FALSE, 'El importe o la moneda no son válidos.');
		}

		$codigo = 'SIM-'.strtoupper(bin2hex(random_bytes(12)));
		$guardado = $this->CI->db->insert('simulador_pasarela', array(
			'metodo' => 'QR',
			'codigo' => $codigo,
			'monto'  => $monto,
			'moneda' => $moneda,
			'estado' => 'PENDIENTE'
		));

		if ( ! $guardado)
		{
			return $this->_respuesta(FALSE, 'El banco no pudo crear el QR.');
		}

		return $this->_respuesta(TRUE, 'QR creado.', array(
			'codigo' => $codigo,
			'imagen' => $this->_imagen($monto, $moneda)
		));
	}

	public function consultar($codigo)
	{
		if ( ! $this->_activo())
		{
			return $this->_sin_configurar();
		}

		$qr = $this->_buscar($codigo);

		if ($qr === NULL)
		{
			return $this->_respuesta(FALSE, 'El QR no existe.');
		}

		return $this->_respuesta(TRUE, 'Consulta correcta.', $qr);
	}

	public function anular($codigo)
	{
		return $this->_cambiar($codigo, array('estado' => 'ANULADO'), 'QR anulado.');
	}

	// Hace de cliente que paga. No está en el contrato: una pasarela real no lo tiene.
	// Permite otro importe para probar que la tienda rechaza un pago que no coincide
	public function simular_pago($codigo, $monto)
	{
		if ( ! $this->_monto_valido($monto))
		{
			return $this->_respuesta(FALSE, 'El importe no es válido.');
		}

		return $this->_cambiar($codigo, array(
			'estado'      => 'PAGADO',
			'monto'       => $monto,
			'transaccion' => 'TRX-'.strtoupper(bin2hex(random_bytes(8))),
			'pagado_en'   => date('Y-m-d H:i:s')
		), 'Pago simulado.');
	}

	// Cambia un QR solo si sigue PENDIENTE. La condición va en el mismo UPDATE:
	// si llegan dos pagos a la vez, solo uno cambia la fila
	private function _cambiar($codigo, $cambios, $mensaje)
	{
		if ( ! $this->_activo())
		{
			return $this->_sin_configurar();
		}

		$hecho = $this->CI->db
			->where(array('metodo' => 'QR', 'codigo' => (string) $codigo, 'estado' => 'PENDIENTE'))
			->update('simulador_pasarela', $cambios);

		if ($hecho && $this->CI->db->affected_rows() === 1)
		{
			return $this->_respuesta(TRUE, $mensaje, $this->_buscar($codigo));
		}

		$qr = $this->_buscar($codigo);

		return $this->_respuesta(FALSE, $qr === NULL
			? 'El QR no existe.'
			: 'El QR ya no está pendiente. Su estado es '.$qr['estado'].'.');
	}

	// Devuelve los datos del QR, o NULL si no existe
	private function _buscar($codigo)
	{
		$consulta = $this->CI->db
			->select('codigo, estado, monto, moneda, transaccion, pagado_en')
			->where(array('metodo' => 'QR', 'codigo' => (string) $codigo))
			->get('simulador_pasarela');

		return $consulta ? $consulta->row_array() : NULL;
	}

	// Mayor que cero y con dos decimales como máximo
	private function _monto_valido($monto)
	{
		return (bool) preg_match('/\A[0-9]{1,8}(\.[0-9]{1,2})?\z/', (string) $monto) && $monto > 0;
	}

	private function _activo()
	{
		return $this->CI->config->item('modo_qr') === 'SIMULADOR';
	}

	private function _sin_configurar()
	{
		return $this->_respuesta(FALSE, 'El banco todavía no está configurado.');
	}

	private function _respuesta($exito, $mensaje, $datos = array())
	{
		return array('exito' => $exito, 'mensaje' => $mensaje, 'datos' => $datos);
	}

	// Dibujo que recuerda a un QR, pero no se puede escanear.
	// Se devuelve listo para usar en el src de una etiqueta img
	private function _imagen($monto, $moneda)
	{
		$importe = $moneda === 'PEN' ? soles($monto) : $moneda.' '.number_format((float) $monto, 2);
		$esquinas = '';

		foreach (array(array(20, 20), array(210, 20), array(20, 210)) as $punto)
		{
			$esquinas .= '<g transform="translate('.$punto[0].' '.$punto[1].')">'
				.'<path d="M5 5h60v60H5z" fill="none" stroke="#14171f" stroke-width="10"/>'
				.'<path d="M22 22h26v26H22z" fill="#14171f"/></g>';
		}

		$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300" viewBox="0 0 300 300">'
			.'<path d="M0 0h300v300H0z" fill="#fff"/>'.$esquinas
			.'<g font-family="Arial, sans-serif" font-weight="bold" text-anchor="middle" fill="#14171f">'
			.'<text x="150" y="143" font-size="26">QR SIMULADO</text>'
			.'<text x="150" y="178" font-size="26">'.$importe.'</text>'
			.'<text x="195" y="250" font-size="14">No se puede escanear</text></g></svg>';

		return 'data:image/svg+xml;base64,'.base64_encode($svg);
	}
}
