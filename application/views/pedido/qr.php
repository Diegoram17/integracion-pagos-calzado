<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
// Pago con QR en curso, dentro del paso Pago
$segundos = strtotime($pago->vence_en) - time();
$vigente = $pago->estado === 'PENDIENTE' && $segundos > 0;
$pagado_en_banco = $banco && $banco['estado'] === 'PAGADO';
?>
<h2 class="subtitulo">Pago con QR</h2>

<?php if ($vigente && $pago->codigo_externo): ?>
	<div class="caja pago-qr" id="pago-qr" data-estado="<?= site_url('pedido/estado/'.$pedido->token) ?>">
		<img src="<?= html_escape($pago->respuesta) ?>" width="300" height="300" alt="Código QR de práctica por <?= soles($pago->monto) ?>">
		<dl>
			<dt>Importe</dt>
			<dd class="monto"><?= soles($pago->monto) ?></dd>
			<dt>Estado del pago</dt>
			<dd><span class="estado estado-pendiente"><?= html_escape($pago->estado) ?></span></dd>
			<dt>Vence a las</dt>
			<dd><?= date('H:i:s', strtotime($pago->vence_en)) ?></dd>
			<dt>Tiempo restante</dt>
			<dd class="mb-0" id="tiempo-qr" data-segundos="<?= (int) $segundos ?>"><?= sprintf('%d:%02d', intdiv($segundos, 60), $segundos % 60) ?></dd>
		</dl>
	</div>
	<p class="text-secondary mt-3 mb-0">Tus pares están apartados hasta esa hora. Al pagar, esta página cambia sola.</p>
<?php elseif ($vigente): ?>
	<div class="alert alert-info">Estamos preparando tu QR. Recarga la página en unos segundos.</div>
<?php elseif ($pago->estado === 'PENDIENTE'): ?>
	<div class="alert alert-warning">Este QR venció a las <?= date('H:i', strtotime($pago->vence_en)) ?> y tus pares volvieron a la venta. No lo pagues.</div>
<?php else: ?>
	<div class="alert alert-warning">Este pago necesita revisión. No vuelvas a pagar.</div>
<?php endif; ?>

<?php if ($banco && ($vigente OR $pagado_en_banco)): ?>
	<section class="caja practica" aria-labelledby="titulo-practica">
		<h3 class="h6" id="titulo-practica">Panel de práctica</h3>
		<?php if ($pagado_en_banco): ?>
			<p class="mb-0">El banco simulado registró un pago de <strong><?= soles($banco['monto']) ?></strong>. El importe del pedido es <?= soles($pago->monto) ?>.</p>
		<?php else: ?>
			<p>Haz de cliente y paga desde el banco simulado. No se mueve dinero.</p>
			<?= form_open('pedido/simular', array('class' => 'd-flex flex-wrap gap-2'), array('token' => $pedido->token)) ?>
				<button class="btn btn-dark" name="importe" value="correcto">Pagar <?= soles($pago->monto) ?></button>
				<button class="btn btn-outline-dark" name="importe" value="distinto">Pagar S/ 1.00</button>
			<?= form_close() ?>
		<?php endif; ?>
	</section>
<?php endif; ?>
