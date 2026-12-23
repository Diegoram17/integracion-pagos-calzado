<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Comprueba la conexión con Mercado Pago, con claves de prueba y sin tocar la base.
// Solo desde la consola: php index.php prueba_mercado_pago
// No está en GitHub Actions, porque necesita tus claves
class Prueba_mercado_pago extends CI_Controller {

	private $fallos = 0;

	public function __construct()
	{
		parent::__construct();

		if ( ! is_cli())
		{
			show_404();
		}

		$this->load->library('mercado_pago');
	}

	public function index()
	{
		foreach (array('mp_public_key', 'mp_access_token') as $clave)
		{
			$valor = (string) $this->config->item($clave);

			if ($valor === '' OR strpos($valor, 'PEGA_AQUI') === 0)
			{
				echo 'Falta '.$clave.' en application/config/pagos.php'.PHP_EOL;
				exit(1);
			}
		}

		// El nombre del titular decide el resultado
		foreach (array('APRO' => 'PAGADO', 'FUND' => 'RECHAZADO', 'CONT' => 'PENDIENTE') as $titular => $esperado)
		{
			$referencia = 'PRUEBA-'.bin2hex(random_bytes(8));
			$cobro = $this->_cobrar($referencia, $titular);
			$datos = $cobro['datos'];
			$codigo = isset($datos['codigo']) ? $datos['codigo'] : '';

			$this->_ver('Titular '.$titular.' queda '.$esperado, $cobro['exito'] && $datos['estado'] === $esperado, $cobro);
			$this->_ver('  La orden es de prueba', strpos($codigo, 'ORDTST') === 0, $cobro);

			if ($titular === 'APRO')
			{
				$this->_ver('  Cobró S/ 10.00 en PEN', $cobro['exito'] && $datos['monto'] === '10.00' && $datos['moneda'] === 'PEN', $cobro);
				$consulta = $this->mercado_pago->consultar($codigo);
				$this->_ver('  Al consultarla responde lo mismo', $consulta['datos'] === $datos, $consulta);

				// Mercado Pago tarda unos segundos en mostrar una orden nueva al buscarla
				for ($i = 0; $i < 10; $i++)
				{
					$busqueda = $this->mercado_pago->buscar($referencia, date('Y-m-d H:i:s'));
					if ($busqueda['exito'] && $busqueda['datos']['estado'] !== 'NO_EXISTE') break;
					sleep(1);
				}

				$this->_ver('  Se encuentra por la referencia', $busqueda['exito'] && $busqueda['datos']['estado'] === 'PAGADO'
					&& $busqueda['datos']['codigo'] === $codigo, $busqueda);
			}
		}

		// En Yape decide el celular; el código de prueba siempre es 123456
		foreach (array('111111111' => 'PAGADO', '111111113' => 'RECHAZADO') as $celular => $esperado)
		{
			$token = $this->_pedir_token('platforms/pci/yape/v1/payment', array('phoneNumber' => (string) $celular,
				'otp' => '123456', 'requestId' => bin2hex(random_bytes(16))));
			$cobro = $this->mercado_pago->crear('PRUEBA-'.bin2hex(random_bytes(8)), '10.00', 'PEN', NULL,
				array('token' => $token, 'marca' => 'yape', 'tipo' => 'debit_card', 'cuotas' => 1, 'correo' => 'prueba@example.com'));
			$this->_ver('Yape '.$celular.' queda '.$esperado, $cobro['exito'] && $cobro['datos']['estado'] === $esperado
				&& ($esperado === 'PAGADO' OR strpos($cobro['datos']['motivo'], 'Yape') !== FALSE), $cobro);
		}

		$nada = $this->mercado_pago->buscar('PRUEBA-'.bin2hex(random_bytes(8)), date('Y-m-d H:i:s'));
		$this->_ver('Una referencia sin orden responde NO_EXISTE', $nada['exito'] && $nada['datos']['estado'] === 'NO_EXISTE', $nada);

		echo PHP_EOL.($this->fallos === 0 ? 'TODO CORRECTO' : 'FALLARON: '.$this->fallos).PHP_EOL;
		exit($this->fallos === 0 ? 0 : 1);
	}

	// Pide un token para la tarjeta pública de la documentación y cobra S/ 10.00.
	// En la tienda, el token lo pide el navegador: el servidor nunca ve la tarjeta
	private function _cobrar($referencia, $titular)
	{
		$token = $this->_pedir_token('v1/card_tokens', array(
			'card_number'      => '5031755734530604',
			'security_code'    => '123',
			'expiration_month' => 11,
			'expiration_year'  => 2030,
			'cardholder'       => array('name' => $titular, 'identification' => array('type' => 'DNI', 'number' => '12345678'))
		));

		return $this->mercado_pago->crear($referencia, '10.00', 'PEN', NULL,
			array('token' => $token, 'marca' => 'master', 'tipo' => 'credit_card', 'cuotas' => 1, 'correo' => 'prueba@example.com'));
	}

	// Hace lo que hará el navegador: cambia los datos de prueba por un token
	private function _pedir_token($ruta, $datos)
	{
		$curl = curl_init('https://api.mercadopago.com/'.$ruta.'?public_key='.rawurlencode($this->config->item('mp_public_key')));
		curl_setopt_array($curl, array(
			CURLOPT_HTTPHEADER     => array('Content-Type: application/json'),
			CURLOPT_RETURNTRANSFER => TRUE,
			CURLOPT_TIMEOUT        => 20,
			CURLOPT_POSTFIELDS     => json_encode($datos)
		));
		$respuesta = json_decode((string) curl_exec($curl), TRUE);
		curl_close($curl);

		return isset($respuesta['id']) ? $respuesta['id'] : '';
	}

	// Si falla, muestra la respuesta, que no contiene claves ni tokens
	private function _ver($nombre, $correcto, $respuesta)
	{
		$this->fallos += $correcto ? 0 : 1;
		echo ($correcto ? 'OK     ' : 'FALLA  ').$nombre.PHP_EOL
			.($correcto ? '' : '       '.json_encode($respuesta, JSON_UNESCAPED_UNICODE).PHP_EOL);
	}
}
