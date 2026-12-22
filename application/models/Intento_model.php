<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Limita cuántos pedidos puede crear una misma conexión
class Intento_model extends CI_Model {

	const MAXIMO = 10;
	const MINUTOS = 10;

	// Anota el intento. Devuelve FALSE si la conexión superó el límite
	public function permitir()
	{
		$huella = $this->_huella();
		$desde = date('Y-m-d H:i:s', time() - self::MINUTOS * 60);

		// Los intentos antiguos ya no cuentan ni se conservan
		$this->db->where('creado_en <', $desde)->delete('intentos_pedido');

		// Primero anota y luego cuenta: así dos envíos a la vez no se saltan el límite
		$anotado = $this->db->insert('intentos_pedido', array(
			'huella'    => $huella,
			'creado_en' => date('Y-m-d H:i:s')
		));

		// Si esta tabla falla, la tienda sigue vendiendo; el error queda registrado
		if ( ! $anotado)
		{
			return TRUE;
		}

		$id = $this->db->insert_id();
		$cantidad = $this->db
			->where('huella', $huella)
			->where('creado_en >=', $desde)
			->count_all_results('intentos_pedido');

		if ($cantidad > self::MAXIMO)
		{
			// Un intento rechazado no alarga la espera
			$this->db->where('id', $id)->delete('intentos_pedido');
			return FALSE;
		}

		return TRUE;
	}

	// Resumen de la IP con una clave secreta: permite comparar sin guardar la IP
	private function _huella()
	{
		$ip = $_SERVER['REMOTE_ADDR'];

		// En Railway, REMOTE_ADDR es su intermediario; la IP real llega en X-Real-IP.
		// En XAMPP no se usa, porque el navegador podría inventarla
		if (ENVIRONMENT === 'production' && ! empty($_SERVER['HTTP_X_REAL_IP']))
		{
			$ip = $_SERVER['HTTP_X_REAL_IP'];
		}

		return hash_hmac('sha256', $ip, (string) config_item('encryption_key'));
	}
}
