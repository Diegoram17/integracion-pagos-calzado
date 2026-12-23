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
		$this->_probar_confirmar();
		$this->_probar_rechazos();
		$this->_probar_sin_reserva();
		$this->_probar_consulta();
		$this->_probar_confirmar_a_la_vez();
	}

	// Un clic, o un aviso del banco, de la prueba simultánea
	public function cliente($accion, $pedido_id, $salida)
	{
		$pago = $this->Pago_model->ultimo($pedido_id);
		$this->_esperar($salida);

		$resultado = $accion === 'confirmar'
			? $this->Pago_model->confirmar($pago->id, $this->_aviso($pago))
			: $this->Pago_model->iniciar_qr($pedido_id);

		echo $resultado['exito'] ? 'SI' : 'NO';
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
		$this->_ver('Guarda con qué pasarela se creó', $pago->pasarela === 'SIMULADOR');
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

	private function _probar_confirmar()
	{
		$this->_stock(5, 5);
		$pago = $this->_iniciado(array(0 => 2));
		$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$pagado = $this->Pago_model->ultimo($pago->pedido_id);

		$this->_ver('Confirmar deja el pago y el pedido en PAGADO',
			$resultado['exito'] && $this->_estados($pago) === 'PAGADO PAGADO');
		$this->_ver('Guarda la transacción y la fecha del banco',
			$pagado->transaccion === 'TRX-PRUEBA' && $pagado->pagado_en === '2026-01-02 03:04:05');
		$this->_ver('Descuenta los pares apartados', $this->_talla(0)->stock === '3' && $this->_reservado(0) === 0);

		$otra = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago, array('transaccion' => 'TRX-OTRA')));
		$this->_ver('Confirmar otra vez no cambia nada', $otra['exito'] && $this->_talla(0)->stock === '3'
			&& $this->Pago_model->ultimo($pago->pedido_id)->transaccion === 'TRX-PRUEBA');
	}

	private function _probar_rechazos()
	{
		$this->_stock(5, 5);

		foreach (array('Importe menor' => array('monto' => '1.00'), 'Importe mayor' => array('monto' => '549.91'),
			'Importe vacío' => array('monto' => NULL), 'Otra moneda' => array('moneda' => 'USD')) as $caso => $cambio)
		{
			$pago = $this->_iniciado(array(0 => 1));
			$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago, $cambio));
			$this->_ver($caso.': pago ERROR y pedido PENDIENTE', ! $resultado['exito']
				&& $this->_estados($pago) === 'ERROR PENDIENTE' && $this->_talla(0)->stock === '5');
		}

		$this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Un pago en ERROR no se confirma después', $this->_estados($pago) === 'ERROR PENDIENTE');

		foreach (array('otro código' => array('codigo' => 'SIM-OTRO'), 'estado PENDIENTE' => array('estado' => 'PENDIENTE'))
			as $caso => $cambio)
		{
			$pago = $this->_iniciado(array(1 => 1));
			$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago, $cambio));
			$this->_ver('Con '.$caso.' no cambia nada',
				! $resultado['exito'] && $this->_estados($pago) === 'PENDIENTE PENDIENTE');
		}
	}

	private function _probar_sin_reserva()
	{
		$this->_stock(2, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->Reserva_model->liberar($pago->pedido_id);
		$this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Pago tardío con stock: se confirma y descuenta', $this->_estados($pago) === 'PAGADO PAGADO'
			&& $this->_talla(0)->stock === '1' && $this->_reservado(0) === 0
			&& $this->_leer($pago->pedido_id)->reserva_estado === 'CONSUMIDA');

		$this->_stock(2, 1);
		$pago = $this->_iniciado(array(0 => 1, 1 => 1));
		$this->Reserva_model->liberar($pago->pedido_id);
		$this->Reserva_model->reservar($this->_pedido(array(1 => 1)));
		$resultado = $this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Pago tardío sin stock: queda EN_REVISION',
			! $resultado['exito'] && $this->_estados($pago) === 'EN_REVISION PENDIENTE');
		$this->_ver('Y no descuenta ningún par, ni quita el del otro cliente',
			$this->_talla(0)->stock === '2' && $this->_talla(1)->stock === '1' && $this->_reservado(1) === 1);

		$this->_stock(5, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->db->where('id', $pago->pedido_id)->update('pedidos', array('estado' => 'PAGADO'));
		$this->Pago_model->confirmar($pago->id, $this->_aviso($pago));
		$this->_ver('Un segundo cobro del mismo pedido queda EN_REVISION',
			$this->_estados($pago) === 'EN_REVISION PAGADO' && $this->_talla(0)->stock === '5');
	}

	private function _probar_consulta()
	{
		$this->_stock(5, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Consultar un QR sin pagar no cambia nada', $this->_estados($pago) === 'PENDIENTE PENDIENTE');

		$this->banco_qr->simular_pago($pago->codigo_externo, $pago->monto);

		// Con otro modo, el banco no responde
		$modo = $this->config->item('modo_qr');
		$this->config->set_item('modo_qr', 'PRUEBAS');
		$this->Pago_model->actualizar($pago->pedido_id);
		$this->config->set_item('modo_qr', $modo);
		$this->_ver('Si el banco no responde, no se marca como pagado', $this->_estados($pago) === 'PENDIENTE PENDIENTE');

		$this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Consultar un QR pagado lo confirma', $this->_estados($pago) === 'PAGADO PAGADO');

		$pago = $this->_iniciado(array(0 => 1));
		$this->banco_qr->simular_pago($pago->codigo_externo, '1.00');
		$this->Pago_model->actualizar($pago->pedido_id);
		$this->_ver('Consultar un QR pagado con S/ 1.00 lo deja en ERROR', $this->_estados($pago) === 'ERROR PENDIENTE');
	}

	private function _probar_confirmar_a_la_vez()
	{
		$this->_stock(5, 0);
		$pago = $this->_iniciado(array(0 => 1));
		$this->_lanzar('confirmar', array_fill(0, self::CLIENTES, $pago->pedido_id));
		$this->_ver('Seis avisos a la vez descuentan una sola vez',
			$this->_estados($pago) === 'PAGADO PAGADO' && $this->_talla(0)->stock === '4');

		// Dos clientes pagaron tarde y queda un par
		$this->_stock(2, 0);
		$uno = $this->_iniciado(array(0 => 1));
		$dos = $this->_iniciado(array(0 => 1));
		$this->_stock(1, 0);
		$ganan = $this->_lanzar('confirmar', array($uno->pedido_id, $dos->pedido_id));
		$estados = array($this->_estados($uno), $this->_estados($dos));
		sort($estados);
		$this->_ver('Dos pagos tardíos por el último par: uno PAGADO y otro EN_REVISION', $ganan === 1
			&& $estados === array('EN_REVISION PENDIENTE', 'PAGADO PAGADO') && $this->_talla(0)->stock === '0');
	}

	// Pedido con su QR ya creado. Devuelve el pago
	private function _iniciado($cantidades)
	{
		$id = $this->_pedido($cantidades);
		$this->Pago_model->iniciar_qr($id);
		return $this->Pago_model->ultimo($id);
	}

	// Lo que responde el banco cuando el pago está completo
	private function _aviso($pago, $cambios = array())
	{
		return array_merge(array('codigo' => $pago->codigo_externo, 'estado' => 'PAGADO', 'monto' => $pago->monto,
			'moneda' => $pago->moneda, 'transaccion' => 'TRX-PRUEBA', 'pagado_en' => '2026-01-02 03:04:05'), $cambios);
	}

	// Estado del pago y del pedido, juntos
	private function _estados($pago)
	{
		return $this->db->where('id', $pago->id)->get('pagos')->row()->estado.' '.$this->_leer($pago->pedido_id)->estado;
	}

	private function _cantidad($pedido_id)
	{
		return $this->db->where('pedido_id', $pedido_id)->count_all_results('pagos');
	}
}
