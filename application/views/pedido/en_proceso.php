<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $en_mercado_pago = $pago->metodo === 'MERCADO_PAGO'; ?>
<h2 class="subtitulo"><?= array('QR' => 'Pago con QR', 'TARJETA' => 'Pago con tarjeta', 'YAPE' => 'Pago con Yape', 'MERCADO_PAGO' => 'Pago en Mercado Pago')[$pago->metodo] ?></h2>
<?php if ($pago->estado !== 'PENDIENTE'): ?>
	<div class="alert alert-warning">Este pago necesita revisión. No vuelvas a pagar.</div>
<?php elseif ($en_mercado_pago && $pago->respuesta && $pago->vence_en > date('Y-m-d H:i:s')): ?>
	<?php // La página pregunta por el estado y cambia sola ?>
	<div class="caja" data-estado="<?= site_url('pedido/estado/'.$pedido->token) ?>">
		<p>Termina tu pago en Mercado Pago antes de las <strong><?= date('H:i', strtotime($pago->vence_en)) ?></strong>. Tus pares están apartados hasta esa hora.</p>
		<p class="text-secondary">Si ya pagaste, espera aquí: esta página cambia sola.</p>
		<div class="d-flex flex-wrap gap-2">
			<a class="btn btn-principal" href="<?= html_escape($pago->respuesta) ?>">Continuar en Mercado Pago</a>
			<?= form_open('pedido/cancelar', '', array('token' => $pedido->token)) ?>
				<button class="btn btn-outline-dark">Elegir otra forma de pago</button>
			<?= form_close() ?>
		</div>
	</div>
<?php else: ?>
	<div class="alert alert-info" role="status" data-estado="<?= site_url('pedido/estado/'.$pedido->token) ?>">
		<strong>Estamos comprobando tu pago.</strong> No vuelvas a pagar. Esta página cambia sola cuando haya una respuesta.
	</div>
<?php endif; ?>
