<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Comprueba que un aviso lo envió Mercado Pago. Los dos conocen la misma clave
// secreta: si alguien más escribe el aviso, su firma no coincide
class Firma_aviso {

	private $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->config->load('pagos');
	}

	// $firma es la cabecera x-signature: "ts=1742505638683,v1=firma"
	public function es_valida($firma, $solicitud, $orden)
	{
		$clave = (string) $this->CI->config->item('mp_firma_secreta');

		if ($clave === '' OR ! $orden OR ! $solicitud
			OR ! preg_match('/\Ats=([0-9]{1,20}),\s*v1=([a-f0-9]{64})\z/', trim((string) $firma), $partes))
		{
			return FALSE;
		}

		// Su documentación no aclara si firman el número tal cual o en minúsculas
		foreach (array($orden, strtolower($orden)) as $numero)
		{
			$esperada = hash_hmac('sha256', 'id:'.$numero.';request-id:'.$solicitud.';ts:'.$partes[1].';', $clave);

			// hash_equals tarda siempre lo mismo, para no dar pistas de la firma correcta
			if (hash_equals($esperada, $partes[2]))
			{
				return TRUE;
			}
		}

		return FALSE;
	}
}
