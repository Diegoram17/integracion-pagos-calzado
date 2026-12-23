<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'core/Prueba_Controller.php';

// Pruebas del pago con QR. Solo desde la consola: php index.php prueba_pago
class Prueba_pago extends Prueba_Controller {

	protected function _probar()
	{
		$this->_probar_inicio();
		$this->_probar_errores();
		$this->_probar_vencido();
		$this->_probar_doble_clic();
	}

	// Un clic de la prueba simultánea
	public function cliente($accion, $pedido_id, $salida)
	{
		$this->_esperar($salida);
		echo $this->Pago_model->iniciar_qr($pedido_id)['exito'] ? 'SI' : 'NO';
	}

	private function _probar_inicio()
	{
		$this->_stock(5, 5);
		$id = $this->_pedido(array(0 => 2));
		$resultado = $this->Pago_model->iniciar_qr($id);
		$pago = $this->Pago_model->ultimo($id);
		$pedido = $this->_leer($id);
		$banco = $this->banco_qr->consultar($pago->codigo_externo)['datos'];

		$this->_ver('Iniciar crea un pago PENDIENTE', $resultado['exito'] && $pago->estado === 'PENDIENTE');
		$this->_ver('El importe es el total guardado en el pedido', $pago->monto === '1099.80' && $pago->monto === $pedido->total);
		$this->_ver('El banco recibió el mismo importe', $banco['monto'] === '1099.80' && $banco['moneda'] === 'PEN');
		$this->_ver('El QR vence a la misma hora que la reserva', $pago->vence_en === $pedido->reserva_vence_en);
		$this->_ver('Los pares quedan apartados', $this->_reservado(0) === 2);

		$this->Pago_model->iniciar_qr($id);
		$this->_ver('Iniciar otra vez conserva el mismo pago', $this->_cantidad($id) === 1);

		$this->banco_qr->simular_pago($pago->codigo_externo, $pago->monto);
		$this->_ver('Pagar en el banco no cambia el pedido por sí solo',
			$this->_leer($id)->estado === 'PENDIENTE' && $this->Pago_model->ultimo($id)->estado === 'PENDIENTE');
	}

	private function _probar_errores()
	{
		$this->_stock(0, 5);
		$id = $this->_pedido(array(0 => 1));
		$this->_ver('Sin stock avisa y no crea el pago',
			! $this->Pago_model->iniciar_qr($id)['exito'] && $this->_cantidad($id) === 0);

		// Con otro modo, el banco simulado responde con un error
		$id = $this->_pedido(array(1 => 1));
		$modo = $this->config->item('modo_qr');
		$this->config->set_item('modo_qr', 'PRUEBAS');
		$resultado = $this->Pago_model->iniciar_qr($id);
		$this->config->set_item('modo_qr', $modo);
		$this->_ver('Si el banco falla, se cierra el intento y se liberan los pares', ! $resultado['exito']
			&& $this->Pago_model->ultimo($id)->estado === 'ANULADO' && $this->_reservado(1) === 0);
		$this->_ver('Y después se puede intentar otra vez', $this->Pago_model->iniciar_qr($id)['exito']
			&& $this->_cantidad($id) === 2 && $this->_reservado(1) === 1);

		foreach (array('PAGADO', 'EN_REVISION', 'ERROR') as $estado)
		{
			$this->db->where('id', $this->Pago_model->ultimo($id)->id)->update('pagos', array('estado' => $estado));
			$this->_ver('Con un pago '.$estado.' no se inicia otro',
				! $this->Pago_model->iniciar_qr($id)['exito'] && $this->_cantidad($id) === 2);
		}
	}

	private function _probar_vencido()
	{
		$this->_stock(5, 0);
		$id = $this->_pedido(array(0 => 1));
		$this->Pago_model->iniciar_qr($id);
		$antes = date('Y-m-d H:i:s', time() - 1);
		$this->_cambiar_hora($id, $antes);
		$this->db->where('pedido_id', $id)->update('pagos', array('vence_en' => $antes));
		$this->Reserva_model->liberar_vencidas();

		$this->_ver('Un QR vencido no vuelve a apartar pares',
			! $this->Pago_model->iniciar_qr($id)['exito'] && $this->_reservado(0) === 0);
	}

	private function _probar_doble_clic()
	{
		$this->_stock(5, 0);
		$id = $this->_pedido(array(0 => 1));
		$antes = $this->db->count_all('simulador_pasarela');
		$exitos = $this->_lanzar('iniciar', array_fill(0, self::CLIENTES, $id));

		$this->_ver('Seis clics a la vez crean un solo pago y un solo QR', $exitos === self::CLIENTES
			&& $this->_cantidad($id) === 1 && $this->db->count_all('simulador_pasarela') === $antes + 1);
		$this->_ver('Y apartan un solo par', $this->_reservado(0) === 1);
	}

	private function _cantidad($pedido_id)
	{
		return $this->db->where('pedido_id', $pedido_id)->count_all_results('pagos');
	}
}
