<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Envía el correo de un pedido pagado, con la API de Gmail.
// Si falla, solo queda registrado: el pedido sigue PAGADO
class Correo_pedido {

	const PERMISO = 'https://oauth2.googleapis.com/token';
	const ENVIAR = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

	private $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->config->load('pagos');
	}

	public function enviar($pedido_id)
	{
		if ( ! $this->_configurado())
		{
			return;
		}

		// Un solo proceso logra este cambio: un aviso repetido no envía otro correo
		$this->CI->db
			->where(array('id' => (int) $pedido_id, 'estado' => 'PAGADO', 'correo_estado' => 'SIN_ENVIAR'))
			->update('pedidos', array('correo_estado' => 'ENVIANDO'));

		if ($this->CI->db->affected_rows() !== 1)
		{
			return;
		}

		$pedido = $this->CI->db->where('id', (int) $pedido_id)->get('pedidos')->row();
		$error = $this->_entregar($pedido);

		$this->CI->db->where('id', $pedido->id)->update('pedidos', array(
			'correo_estado' => $error === '' ? 'ENVIADO' : 'ERROR',
			'correo_en'     => date('Y-m-d H:i:s')
		));

		if ($error !== '')
		{
			// Sin el correo del cliente ni el enlace secreto
			log_message('error', 'Correo del pedido '.$pedido->codigo.' no enviado: '.$error);
		}
	}

	// Devuelve texto vacío si salió, o el motivo del fallo
	private function _entregar($pedido)
	{
		// También evita que un salto de línea agregue otros destinatarios
		if ( ! filter_var($pedido->correo, FILTER_VALIDATE_EMAIL))
		{
			return 'la dirección no es válida.';
		}

		// Google cambia el permiso guardado por uno temporal, de una hora
		$permiso = $this->_llamar(self::PERMISO, array('Content-Type: application/x-www-form-urlencoded'), http_build_query(array(
			'grant_type'    => 'refresh_token',
			'client_id'     => $this->CI->config->item('gmail_cliente_id'),
			'client_secret' => $this->CI->config->item('gmail_cliente_secreto'),
			'refresh_token' => $this->CI->config->item('gmail_permiso')
		)));

		if ($permiso['http'] !== 200 OR empty($permiso['datos']['access_token']))
		{
			$detalle = isset($permiso['datos']['error']) && is_string($permiso['datos']['error']) ? $permiso['datos']['error'] : 'sin detalle';
			return 'Google no dio el permiso, HTTP '.$permiso['http'].', '.$detalle.'.';
		}

		// Gmail pide el mensaje en Base64, con - y _ en lugar de + y /
		$envio = $this->_llamar(self::ENVIAR,
			array('Content-Type: application/json', 'Authorization: Bearer '.$permiso['datos']['access_token']),
			json_encode(array('raw' => rtrim(strtr(base64_encode($this->_mensaje($pedido)), '+/', '-_'), '='))));

		return $envio['http'] === 200 ? '' : 'Gmail respondió HTTP '.$envio['http'].'.';
	}

	// El mensaje lleva dos versiones: texto simple y con formato
	private function _mensaje($pedido)
	{
		$enlace = site_url('pedido/ver/'.$pedido->token);
		$detalle = $this->CI->db->where('pedido_id', $pedido->id)->order_by('id', 'ASC')->get('detalle_pedido')->result();
		$html = $this->CI->load->view('correo/pedido', array('pedido' => $pedido, 'detalle' => $detalle, 'enlace' => $enlace), TRUE);
		$texto = 'Pago confirmado. Pedido '.$pedido->codigo.', total '.soles($pedido->total).".\r\n\r\nVer tu pedido: ".$enlace."\r\n";
		$limite = 'parte-'.bin2hex(random_bytes(12));

		$mensaje = 'From: Impulso 90 <'.$this->CI->config->item('gmail_remitente').">\r\n"
			.'To: '.$pedido->correo."\r\n"
			.'Subject: =?UTF-8?B?'.base64_encode('Pago confirmado: pedido '.$pedido->codigo)."?=\r\n"
			."MIME-Version: 1.0\r\n"
			.'Content-Type: multipart/alternative; boundary="'.$limite."\"\r\n\r\n";

		foreach (array('text/plain' => $texto, 'text/html' => $html) as $tipo => $contenido)
		{
			$mensaje .= '--'.$limite."\r\nContent-Type: ".$tipo."; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
				.chunk_split(base64_encode($contenido));
		}

		return $mensaje.'--'.$limite."--\r\n";
	}

	private function _configurado()
	{
		foreach (array('gmail_cliente_id', 'gmail_cliente_secreto', 'gmail_permiso', 'gmail_remitente') as $clave)
		{
			if ((string) $this->CI->config->item($clave) === '')
			{
				return FALSE;
			}
		}

		return TRUE;
	}

	// Es protected para que las pruebas la reemplacen y no envíen nada.
	// Espera poco: el cliente o Mercado Pago están esperando la respuesta
	protected function _llamar($direccion, $cabeceras, $cuerpo)
	{
		$curl = curl_init($direccion);
		curl_setopt_array($curl, array(
			CURLOPT_HTTPHEADER     => $cabeceras,
			CURLOPT_POSTFIELDS     => $cuerpo,
			CURLOPT_RETURNTRANSFER => TRUE,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT        => 6
		));
		$texto = curl_exec($curl);
		$resultado = array(
			'http'  => $texto === FALSE ? 0 : (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
			'datos' => json_decode((string) $texto, TRUE)
		);
		curl_close($curl);

		return $resultado;
	}
}
