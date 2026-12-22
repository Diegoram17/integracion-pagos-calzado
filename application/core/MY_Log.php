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

		return error_log($level.' --> '.$msg);
	}
}
