<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="alert alert-success" role="status">
	<h2 class="h5 mb-1">Pago confirmado</h2>
	<p class="mb-0">Gracias por tu compra. Tus pares ya están separados para ti.</p>
</div>
<?php if ($pago && $pago->estado === 'PAGADO'): ?>
	<dl class="ficha">
		<div><dt>Forma de pago</dt><dd><?= array('QR' => 'QR', 'TARJETA' => 'Tarjeta', 'YAPE' => 'Yape', 'MERCADO_PAGO' => 'Mercado Pago')[$pago->metodo] ?></dd></div>
		<?php if ($pago->cuotas > 1): ?>
			<div><dt>Cuotas</dt><dd><?= (int) $pago->cuotas ?> de <?= soles(round($pago->monto / $pago->cuotas, 2)) ?>, más los intereses de tu banco, si corresponden</dd></div>
		<?php endif; ?>
		<div><dt>Importe</dt><dd><?= soles($pago->monto) ?></dd></div>
		<div><dt>Fecha</dt><dd><?= date('d/m/Y H:i', strtotime($pago->pagado_en)) ?></dd></div>
		<div><dt>Transacción</dt><dd class="text-break"><?= html_escape($pago->transaccion) ?></dd></div>
	</dl>
<?php endif; ?>
