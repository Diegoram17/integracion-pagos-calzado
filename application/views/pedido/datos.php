<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $this->load->view('plantilla/cabecera'); ?>
<?php
// Campo => etiqueta, tipo, largo máximo y autocompletado
$campos = array(
	'nombre'   => array('Nombre completo', 'text', 100, 'name'),
	'correo'   => array('Correo', 'email', 150, 'email'),
	'telefono' => array('Celular', 'tel', 11, 'tel-national')
);
?>

<div class="container seccion pt-0">
	<div class="row g-4 g-lg-5">
		<section class="col-lg-8">
			<h1 class="subtitulo">Ingresa tus datos para continuar</h1>
			<?php if ($aviso !== ''): ?>
				<div class="alert alert-danger" role="alert"><?= html_escape($aviso) ?></div>
			<?php endif; ?>
			<?= form_open('pedido/crear', array('class' => 'caja', 'novalidate' => 'novalidate')) ?>
				<?php foreach ($campos as $campo => $info): ?>
					<?php $error = form_error($campo, '<div class="invalid-feedback" id="error-'.$campo.'">', '</div>'); ?>
					<div class="mb-3">
						<label class="form-label" for="<?= $campo ?>"><?= $info[0] ?></label>
						<input class="form-control form-control-lg <?= $error !== '' ? 'is-invalid' : '' ?>" type="<?= $info[1] ?>"
							id="<?= $campo ?>" name="<?= $campo ?>" maxlength="<?= $info[2] ?>" autocomplete="<?= $info[3] ?>"
							<?= $error !== '' ? 'aria-describedby="error-'.$campo.'"' : '' ?>
							value="<?= html_escape($comprador[$campo]) ?>">
						<?= $error ?>
					</div>
				<?php endforeach; ?>

				<button class="btn btn-principal btn-lg w-100 mt-2" type="submit">Continuar al pago</button>
			<?= form_close() ?>
			<p class="mt-3 mb-0"><a href="<?= site_url('carro') ?>">Volver al carro</a></p>
		</section>

		<section class="col-lg-4">
			<h2 class="subtitulo">Resumen de la orden</h2>
			<div class="caja">
				<ul class="list-unstyled detalle mb-0">
					<?php foreach ($lineas as $linea): ?>
						<li>
							<div>
								<div class="fw-semibold"><?= html_escape($linea['producto']->marca.' '.$linea['producto']->nombre) ?></div>
								<div class="text-secondary small"><?= texto_talla($linea['talla']->genero, $linea['talla']->talla) ?>, <?= $linea['cantidad'] ?> × <?= soles($linea['producto']->precio) ?></div>
							</div>
							<div class="importe"><?= soles($linea['subtotal'] / 100) ?></div>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php $this->load->view('carro/totales'); ?>
			</div>
		</section>
	</div>
</div>

<?php $this->load->view('plantilla/pie'); ?>
