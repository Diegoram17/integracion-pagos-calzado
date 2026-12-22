<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Carro de compra guardado en una cookie, sin sesiones.
// La cookie solo lleva "talla_id:cantidad". El cliente puede modificarla,
// así que nombres, precios y stock siempre se leen de la base de datos.
class Carro_compra {

	const COOKIE = 'carro90';
	const DIAS = 7;
	const CANTIDAD_MAXIMA = 5;
	const LINEAS_MAXIMAS = 20;

	private $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
	}

	// Devuelve talla_id => cantidad. Una cookie con otro formato cuenta como vacío
	public function leer()
	{
		$texto = $this->CI->input->cookie(self::COOKIE);
		$carro = array();

		if ( ! is_string($texto) OR ! preg_match('/\A\d{1,9}:[1-5](,\d{1,9}:[1-5])*\z/', $texto))
		{
			return $carro;
		}

		foreach (array_slice(explode(',', $texto), 0, self::LINEAS_MAXIMAS) as $linea)
		{
			list($talla_id, $cantidad) = explode(':', $linea);
			$carro[(int) $talla_id] = (int) $cantidad;
		}

		return $carro;
	}

	// Cambia la cantidad de una talla. Con 0 la quita
	public function poner($talla_id, $cantidad)
	{
		$carro = $this->leer();
		$carro[$talla_id] = min($cantidad, self::CANTIDAD_MAXIMA);

		if ($carro[$talla_id] < 1)
		{
			unset($carro[$talla_id]);
		}

		$partes = array();

		foreach ($carro as $id => $pares)
		{
			$partes[] = $id.':'.$pares;
		}

		$this->_guardar(implode(',', $partes));
	}

	public function vaciar()
	{
		$this->_guardar('');
	}

	// Pares en el carro, para el número de la cabecera
	public function contar()
	{
		return array_sum($this->leer());
	}

	// Une el carro con los datos actuales de la base.
	// Cada línea: producto, talla, cantidad, subtotal (céntimos) y problema.
	public function lineas($productos)
	{
		$lineas = array();

		foreach ($this->leer() as $talla_id => $cantidad)
		{
			foreach ($productos as $producto)
			{
				// Una talla que no existe o de un producto inactivo se ignora
				if (isset($producto->tallas[$talla_id]))
				{
					$talla = $producto->tallas[$talla_id];
					$lineas[] = array(
						'producto' => $producto,
						'talla'    => $talla,
						'cantidad' => $cantidad,
						'subtotal' => (int) round($producto->precio * 100) * $cantidad,
						'problema' => $this->problema($talla, $cantidad)
					);
					break;
				}
			}
		}

		return $lineas;
	}

	// Mensaje si no alcanzan los pares, o texto vacío si todo está bien
	public function problema($talla, $cantidad)
	{
		$nombre = texto_talla($talla->genero, $talla->talla);

		if ($talla->disponible < 1)
		{
			return 'La talla '.$nombre.' está agotada.';
		}

		if ($cantidad > $talla->disponible)
		{
			return ($talla->disponible === 1)
				? 'Solo queda 1 par en '.$nombre.'.'
				: 'Solo quedan '.$talla->disponible.' pares en '.$nombre.'.';
		}

		return '';
	}

	private function _guardar($texto)
	{
		// La cookie nueva llega en la próxima visita. Esto la deja lista desde ahora
		$_COOKIE[self::COOKIE] = $texto;

		// Con un tiempo vacío, CodeIgniter borra la cookie
		$this->CI->input->set_cookie(self::COOKIE, $texto, $texto === '' ? '' : self::DIAS * 86400);
	}
}
