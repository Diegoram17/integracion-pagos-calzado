<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Base de los controladores de la tienda
class MY_Controller extends CI_Controller {

	public function __construct()
	{
		parent::__construct();

		// En producción CodeIgniter sigue aunque la base no responda.
		// Se corta aquí, con un mensaje general y sin detalles técnicos
		if ( ! $this->db->conn_id)
		{
			show_error('La tienda no está disponible por el momento. Intenta de nuevo en unos minutos.',
				503, 'Volvemos pronto');
		}
	}
}
