<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $this->load->view('plantilla/cabecera'); ?>
<?php
$pendiente = $pedido->estado === 'PENDIENTE';
// Un intento anulado o rechazado permite elegir otra vez
$en_curso = $pendiente && $pago && ! in_array($pago->estado, array('ANULADO', 'RECHAZADO'), TRUE);
?>

<div class="container seccion pt-0">
	<div class="row g-4 g-lg-5">
		<section class="col-lg-8">
			<div class="d-flex flex-wrap align-items-center gap-3 mb-1">
				<h1 class="subtitulo mb-0">Pedido <?= html_escape($pedido->codigo) ?></h1>
				<span class="estado estado-<?= html_escape(strtolower($pedido->estado)) ?>"><?= html_escape($pedido->estado) ?></span>
			</div>
			<p class="text-secondary"><?= html_escape($pedido->nombre) ?>, <?= date('d/m/Y H:i', strtotime($pedido->creado_en)) ?></p>

			<?php if ($aviso !== ''): ?>
				<div class="alert alert-warning" role="alert"><?= html_escape($aviso) ?></div>
			<?php endif; ?>

			<?php if ($pedido->estado === 'PAGADO'): ?>
				<?php $this->load->view('pedido/pagado'); ?>
			<?php elseif ($en_curso): ?>
				<?php $this->load->view('pedido/qr'); ?>
			<?php elseif ($pendiente): ?>
				<?= form_open('pedido/pagar', array('id' => 'form-pago'), array('token' => $pedido->token)) ?>
					<fieldset class="medios">
						<legend class="subtitulo">Elige cómo pagar</legend>
						<label class="caja medio">
							<input class="form-check-input" type="radio" name="medio" value="QR" required checked>
							<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM21 14v3M18 21h3M14 20v1"/></svg>
							<span><strong>Pago con QR</strong><small>Escanea el código desde tu celular</small></span>
						</label>
						<label class="caja medio medio-inactivo">
							<input class="form-check-input" type="radio" name="medio" value="TARJETA" disabled>
							<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>
							<span><strong>Tarjeta de crédito o débito</strong><small>Disponible pronto</small></span>
						</label>
					</fieldset>
				<?= form_close() ?>
				<p class="text-secondary mt-3 mb-0">Al tocar Pagar, apartamos tus pares por <?= (int) $this->config->item('minutos_reserva') ?> minutos.</p>
			<?php endif; ?>
		</section>

		<section class="col-lg-4">
			<h2 class="subtitulo">Resumen de la compra</h2>
			<div class="caja">
				<ul class="list-unstyled detalle mb-0">
					<?php foreach ($detalle as $fila): ?>
						<li>
							<div>
								<div class="fw-semibold"><?= html_escape($fila->marca.' '.$fila->nombre_producto) ?></div>
								<div class="text-secondary small"><?= texto_talla($fila->genero, $fila->talla) ?>, <?= (int) $fila->cantidad ?> × <?= soles($fila->precio) ?></div>
							</div>
							<div class="importe"><?= soles($fila->subtotal) ?></div>
						</li>
					<?php endforeach; ?>
				</ul>
				<dl class="totales">
					<div><dt>Productos (<?= array_sum(array_column($detalle, 'cantidad')) ?>), sin IGV</dt><dd><?= soles($pedido->total - $pedido->igv) ?></dd></div>
					<div><dt>IGV (18 %)</dt><dd><?= soles($pedido->igv) ?></dd></div>
					<div class="total"><dt>Total</dt><dd><?= soles($pedido->total) ?></dd></div>
				</dl>
				<?php if ($pendiente && ! $en_curso): ?>
					<button class="btn btn-principal btn-lg w-100" type="submit" form="form-pago">Pagar <?= soles($pedido->total) ?></button>
				<?php endif; ?>
			</div>
			<p class="mt-3 mb-0"><a href="<?= site_url() ?>">Volver a la tienda</a></p>
		</section>
	</div>
</div>

<?php $this->load->view('plantilla/pie'); ?>
