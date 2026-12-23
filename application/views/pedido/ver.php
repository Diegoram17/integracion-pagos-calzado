<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $this->load->view('plantilla/cabecera'); ?>
<?php
$pendiente = $pedido->estado === 'PENDIENTE';
// Un intento anulado o rechazado permite elegir otra vez
$en_curso = $pendiente && $pago && ! in_array($pago->estado, array('ANULADO', 'RECHAZADO'), TRUE);
// Tras un intento fallido, se deja elegida la misma forma de pago
$elegido = $llave !== '' && $pago ? $pago->metodo : 'QR';
$yape_disponible = $pedido->total <= Pago_model::LIMITE_YAPE;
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
				<?php $this->load->view($pago->metodo === 'QR' ? 'pedido/qr' : 'pedido/en_proceso'); ?>
			<?php elseif ($pendiente): ?>
				<?php // Las opciones van fuera del formulario, unidas con form="form-pago": el de Mercado Pago
				// trae su propio <form>, y uno no puede ir dentro de otro ?>
				<?= form_open('pedido/pagar', array('id' => 'form-pago'), array('token' => $pedido->token)) ?>
					<?php // Los llena tienda.js con lo que devuelve Mercado Pago ?>
					<input type="hidden" name="token_pago">
					<input type="hidden" name="marca">
					<input type="hidden" name="tipo">
					<input type="hidden" name="cuotas">
				<?= form_close() ?>
				<fieldset class="medios">
					<legend class="subtitulo">Elige cómo pagar</legend>
					<div class="caja medio">
						<label class="medio-titulo">
							<input class="form-check-input" type="radio" name="medio" value="QR" form="form-pago" required <?= $elegido === 'QR' ? 'checked' : '' ?>>
							<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM21 14v3M18 21h3M14 20v1"/></svg>
							<span><strong>Pago con QR</strong><small>Escanea el código desde tu celular</small></span>
						</label>
						<div class="medio-cuerpo">
							<p>Al tocar Pagar verás un QR con el importe exacto. Tendrás <?= (int) $this->config->item('minutos_reserva') ?> minutos para escanearlo.</p>
							<button class="btn btn-principal btn-lg" type="submit" form="form-pago">Pagar <?= soles($pedido->total) ?></button>
						</div>
					</div>
					<div class="caja medio <?= $llave === '' ? 'medio-inactivo' : '' ?>">
						<label class="medio-titulo">
							<input class="form-check-input" type="radio" name="medio" value="TARJETA" form="form-pago" <?= $llave === '' ? 'disabled' : '' ?> <?= $elegido === 'TARJETA' ? 'checked' : '' ?>>
							<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>
							<span><strong>Tarjeta de crédito o débito</strong><small><?php
								if ($sin_intentos) echo 'Llegaste al máximo de intentos. Paga con QR';
								elseif ($llave === '') echo 'Disponible pronto';
								else echo 'Crédito hasta en '.Pago_model::CUOTAS_MAXIMAS.' cuotas, o débito';
							?></small></span>
						</label>
						<?php if ($llave !== ''): ?>
							<div class="medio-cuerpo" id="tarjeta" data-llave="<?= html_escape($llave) ?>" data-importe="<?= html_escape($pedido->total) ?>"
								data-cuotas="<?= Pago_model::CUOTAS_MAXIMAS ?>" data-texto="Pagar <?= soles($pedido->total) ?>" data-correo="<?= html_escape($pedido->correo) ?>">
								<noscript><p>Para pagar con tarjeta, activa JavaScript en tu navegador.</p></noscript>
								<p class="mb-0" id="aviso-tarjeta" role="status" hidden>Cargando el formulario de Mercado Pago.</p>
								<div id="formulario-tarjeta"></div>
								<p class="text-secondary small mb-0">Con tarjeta de crédito, las cuotas aparecen al escribir el número.</p>
							</div>
						<?php endif; ?>
					</div>
					<?php if ($llave !== ''): ?>
						<div class="caja medio <?= $yape_disponible ? '' : 'medio-inactivo' ?>">
							<label class="medio-titulo">
								<input class="form-check-input" type="radio" name="medio" value="YAPE" form="form-pago" <?= $yape_disponible ? '' : 'disabled' ?> <?= $elegido === 'YAPE' ? 'checked' : '' ?>>
								<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
								<span><strong>Yape</strong><small><?= $yape_disponible ? 'Con tu celular y el código de aprobación de la app' : 'Disponible hasta S/ '.Pago_model::LIMITE_YAPE.' por pago' ?></small></span>
							</label>
							<?php // Estos campos no llevan name ni form: el celular y el código no se envían a la tienda ?>
							<div class="medio-cuerpo" id="yape" data-prueba="<?= $this->config->item('modo_tarjeta') === 'PRUEBAS' ? '1' : '' ?>">
								<noscript><p>Para pagar con Yape, activa JavaScript en tu navegador.</p></noscript>
								<p>Abre Yape, busca <strong>Código de aprobación</strong> y escríbelo aquí.</p>
								<div class="row g-3">
									<div class="col-sm-6">
										<label class="form-label" for="yape-celular">Celular de Yape</label>
										<input class="form-control form-control-lg" id="yape-celular" type="tel" inputmode="numeric" maxlength="9" autocomplete="tel-national" aria-describedby="yape-error">
									</div>
									<div class="col-sm-6">
										<label class="form-label" for="yape-codigo">Código de aprobación</label>
										<input class="form-control form-control-lg" id="yape-codigo" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code" aria-describedby="yape-error">
									</div>
								</div>
								<p class="texto-error" id="yape-error" role="alert" hidden></p>
								<button class="btn btn-principal btn-lg mt-3" id="yape-pagar" type="button">Pagar <?= soles($pedido->total) ?></button>
							</div>
						</div>
						<div class="caja medio">
							<label class="medio-titulo">
								<input class="form-check-input" type="radio" name="medio" value="MERCADO_PAGO" form="form-pago" <?= $elegido === 'MERCADO_PAGO' ? 'checked' : '' ?>>
								<svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
								<span><strong>Mercado Pago</strong><small>Te llevamos a su página para pagar con tu cuenta, saldo o Yape</small></span>
							</label>
							<div class="medio-cuerpo">
								<p>Al tocar Pagar irás a la página de Mercado Pago. Al terminar, vuelves aquí.</p>
								<button class="btn btn-principal btn-lg" type="submit" form="form-pago">Pagar <?= soles($pedido->total) ?></button>
							</div>
						</div>
					<?php endif; ?>
				</fieldset>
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
			</div>
			<p class="mt-3 mb-0"><a href="<?= site_url() ?>">Volver a la tienda</a></p>
		</section>
	</div>
</div>

<?php $this->load->view('plantilla/pie'); ?>
