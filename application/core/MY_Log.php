<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// En producción envía los errores a los registros del servidor (en Railway,
// la pestaña de registros). Un archivo se perdería en cada despliegue.
class MY_Log extends CI_Log {

	public function write_log($level, $msg)
	{
		if (ENVIRONMENT !== 'production')
		{
			return parent::write_log($level, $msg);
		}

		$level = strtoupper($level);

		// Solo registra lo que permite log_threshold
		if ( ! isset($this->_levels[$level]) OR $this->_levels[$level] > $this->_threshold)
		{
			return FALSE;
		}

		return error_log($level.' --> '.$this->_sin_datos($msg));
	}

	// Una consulta fallida puede traer nombre, correo o celular del cliente.
	// Se conserva el motivo del error y se quitan la consulta y los valores
	private function _sin_datos($msg)
	{
		$msg = (string) $msg;

		if (strpos($msg, 'Query error: ') !== 0)
		{
			return $msg;
		}

		$msg = explode(' - Invalid query: ', $msg, 2)[0];

		return preg_replace("/(entry|value:?) '.*'(?= for )/s", "$1 '...'", $msg);
	}
}
