<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Contrato común de las pasarelas de pago. La tienda solo usa estas funciones,
// así se puede cambiar el simulador por una pasarela real sin rehacer la tienda.
// Todas devuelven: array('exito' => bool, 'mensaje' => texto, 'datos' => arreglo)
interface Pasarela {

	// Pide un cobro. En datos devuelve 'codigo' y lo que haga falta para pagar
	public function crear($referencia, $monto, $moneda, $vence_en);

	// En datos devuelve codigo, estado, monto, moneda, transaccion y pagado_en
	public function consultar($codigo);

	// Cancela un cobro que todavía no se pagó
	public function anular($codigo);
}
