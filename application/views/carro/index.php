<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $this->load->view('plantilla/cabecera'); ?>
<?php $hay_problemas = count(array_filter(array_column($lineas, 'problema'))) > 0; ?>

<div class="container seccion pt-0">
	<?php if (empty($lineas)): ?>

		<h1 class="titulo">Tu carro</h1>
		<p>Todavía está vacío. Elige al menos un producto para continuar.</p>
		<a class="btn btn-principal btn-lg" href="<?= site_url() ?>#catalogo">Ver zapatillas</a>

	<?php else: ?>

	<div class="row g-4 g-lg-5">
		<div class="col-lg-8">
			<h1 class="subtitulo">Tu carro (<?= array_sum(array_column($lineas, 'cantidad')) ?>)</h1>
			<?php if ($hay_problemas): ?>
				<div class="alert alert-danger" role="alert">Algunos pares ya no están disponibles. Cambia la cantidad o elimínalos para continuar.</div>
			<?php endif; ?>
			<ul class="list-unstyled carro caja mb-0">
				<?php foreach ($lineas as $linea) $this->load->view('carro/linea', array('linea' => $linea)); ?>
			</ul>
		</div>

		<section class="col-lg-4">
			<h2 class="subtitulo">Resumen de la orden</h2>
			<div class="caja">
				<?php $this->load->view('carro/totales'); ?>
				<?php if ($hay_problemas): ?>
					<button class="btn btn-principal btn-lg w-100" type="button" disabled>Continuar</button>
				<?php else: ?>
					<a class="btn btn-principal btn-lg w-100" href="<?= site_url('pedido/datos') ?>">Continuar</a>
				<?php endif; ?>
			</div>
			<p class="mt-3 mb-0"><a href="<?= site_url() ?>#catalogo">Seguir comprando</a></p>
		</section>
	</div>

	<?php endif; ?>
</div>

<?php $this->load->view('plantilla/pie'); ?>
