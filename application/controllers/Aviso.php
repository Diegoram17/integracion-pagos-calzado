<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Recibe los avisos (webhooks) de Mercado Pago. No lleva CSRF, porque no viene de
// un formulario de la tienda: en su lugar se comprueba la firma
class Aviso extends CI_Controller {

	public function mercado_pago()
	{
		if ($this->input->method() !== 'post')
		{
			return $this->_responder(405);
		}

		$this->load->library('firma_aviso');

		// PHP cambia el punto de data.id por un guion bajo
		$orden = $this->_texto($this->input->get('data_id'));
		$solicitud = $this->_texto($this->input->get_request_header('X-Request-Id'));

		if ( ! $this->firma_aviso->es_valida($this->input->get_request_header('X-Signature'), $solicitud, $orden))
		{
			log_message('error', 'Aviso de pago rechazado: la firma no es válida.');
			return $this->_responder(401);
		}

		$aviso = json_decode($this->input->raw_input_stream, TRUE);
		$accion = isset($aviso['action']) ? $this->_texto($aviso['action']) : '';

		// Con un error 500, Mercado Pago envía el aviso otra vez más tarde
		$this->load->model('Pago_model');
		$this->_responder($this->Pago_model->recibir_aviso($solicitud, $orden, $accion) ? 200 : 500);
	}

	// Solo textos cortos con los caracteres que usa Mercado Pago
	private function _texto($valor)
	{
		return is_string($valor) && preg_match('/\A[A-Za-z0-9._-]{1,100}\z/', $valor) ? $valor : '';
	}

	private function _responder($codigo)
	{
		$this->output->set_status_header($codigo)->set_content_type('text/plain')->set_output('');
	}
}
