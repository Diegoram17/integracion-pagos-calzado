<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Pruebas del banco simulado. Solo desde la consola: php index.php prueba_qr
class Prueba_qr extends CI_Controller {

	private $fallos = 0;
	private $codigos = array();

	public function __construct()
	{
		parent::__construct();

		if ( ! is_cli())
		{
			show_404();
		}

		$this->load->library('banco_qr');
	}

	public function index()
	{
		$banco = $this->banco_qr;
		$pedidos = $this->db->count_all('pedidos');
		$pagos = $this->db->count_all('pagos');

		// Crear y pagar
		$codigo = $this->_crear();
		$this->_ver('El QR nuevo queda PENDIENTE', $banco->consultar($codigo)['datos']['estado'] === 'PENDIENTE');
		$pago = $banco->simular_pago($codigo, '549.90');
		$this->_ver('Simular el pago lo deja PAGADO', $pago['exito'] && $pago['datos']['estado'] === 'PAGADO');
		$this->_ver('El pago guarda transacción y fecha', $pago['datos']['transaccion'] !== NULL && $pago['datos']['pagado_en'] !== NULL);

		// Lo que ya se pagó no cambia
		$repetido = $banco->simular_pago($codigo, '549.90');
		$this->_ver('Pagar dos veces devuelve un error', ! $repetido['exito']);
		$this->_ver('El segundo intento no cambia la transacción',
			$banco->consultar($codigo)['datos']['transaccion'] === $pago['datos']['transaccion']);
		$this->_ver('Un QR pagado no se puede anular', ! $banco->anular($codigo)['exito']);

		// Anular
		$codigo = $this->_crear();
		$this->_ver('Un QR pendiente se puede anular', $banco->anular($codigo)['datos']['estado'] === 'ANULADO');
		$this->_ver('Un QR anulado no se puede pagar', ! $banco->simular_pago($codigo, '549.90')['exito']);

		// Datos incorrectos
		$this->_ver('Un código que no existe devuelve un error', ! $banco->consultar('SIM-NO-EXISTE')['exito']);

		foreach (array('0', '-5', 'abc', '10.999') as $monto)
		{
			$this->_ver('Rechaza el importe '.$monto, ! $banco->crear('PRUEBA', $monto, 'PEN', '')['exito']);
		}

		// Otro modo: ninguna función trabaja
		$codigo = $this->_crear();
		$modo = $this->config->item('modo_qr');
		$this->config->set_item('modo_qr', 'PRUEBAS');
		$respuestas = array($banco->crear('PRUEBA', '10.00', 'PEN', ''), $banco->consultar($codigo),
			$banco->anular($codigo), $banco->simular_pago($codigo, '549.90'));
		$this->config->set_item('modo_qr', $modo);
		$this->_ver('Fuera del modo SIMULADOR nada funciona', ! in_array(TRUE, array_column($respuestas, 'exito'), TRUE));

		$this->_ver('No cambió la cantidad de pedidos ni pagos',
			$pedidos === $this->db->count_all('pedidos') && $pagos === $this->db->count_all('pagos'));

		// Borra solo los QR creados por esta prueba
		$this->db->where_in('codigo', $this->codigos)->delete('simulador_pasarela');

		echo PHP_EOL.($this->fallos === 0 ? 'TODO CORRECTO' : 'FALLARON: '.$this->fallos).PHP_EOL;
		exit($this->fallos === 0 ? 0 : 1);
	}

	private function _crear()
	{
		$qr = $this->banco_qr->crear('PRUEBA', '549.90', 'PEN', date('Y-m-d H:i:s', time() + 300));
		$this->codigos[] = $qr['datos']['codigo'];
		return $qr['datos']['codigo'];
	}

	private function _ver($nombre, $correcto)
	{
		$this->fallos += $correcto ? 0 : 1;
		echo ($correcto ? 'OK     ' : 'FALLA  ').$nombre.PHP_EOL;
	}
}
