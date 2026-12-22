<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// 1549.9 => "S/ 1,549.90"
function soles($monto)
{
	return 'S/ '.number_format((float) $monto, 2);
}

// "VARON", 42 => "Varón 42". Nunca se muestra el número solo: hay dos tallas 39
function texto_talla($genero, $talla)
{
	return ($genero === 'VARON' ? 'Varón ' : 'Dama ').(int) $talla;
}

// Dirección de la foto de un producto, o texto vacío si falta el archivo
function foto_producto($producto)
{
	// basename() evita que el nombre apunte a otra carpeta
	$archivo = 'assets/img/productos/'.basename((string) $producto->imagen);

	return ( ! empty($producto->imagen) && is_file(FCPATH.$archivo)) ? base_url($archivo) : '';
}

// Todas las vistas de un producto: texto => dirección. Las adicionales usan el
// mismo nombre con un final fijo (nike-pegasus-41-frente.webp), sin tocar la base
function vistas_producto($producto)
{
	$principal = foto_producto($producto);

	if ($principal === '')
	{
		return array();
	}

	$vistas = array('de lado' => $principal);
	$base = pathinfo(basename($producto->imagen), PATHINFO_FILENAME);

	foreach (array('frente' => 'en diagonal', 'arriba' => 'desde arriba') as $final => $texto)
	{
		$archivo = 'assets/img/productos/'.$base.'-'.$final.'.webp';

		if (is_file(FCPATH.$archivo))
		{
			$vistas[$texto] = base_url($archivo);
		}
	}

	return $vistas;
}

// IGV contenido en un total, en céntimos: de cada 118 partes, 18 son IGV
function igv_incluido($centimos)
{
	return (int) round($centimos * 18 / 118);
}
