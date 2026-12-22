<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $this->load->view('plantilla/cabecera'); ?>

<?php if ($con_portada): ?>
	<?php
	// Zapatilla de la portada: la Novablast, o la primera si no está activa
	$portada = reset($productos);

	foreach ($productos as $producto)
	{
		if ($producto->slug === 'asics-novablast-4') $portada = $producto;
	}
	?>
	<section class="portada">
		<div class="portada-texto">
			<h1>Zapatillas para tu próximo kilómetro</h1>
			<p>En Impulso 90 encuentras modelos para correr en asfalto, subir cerros o caminar por la ciudad, con tallas para varón y dama.</p>
			<a class="btn btn-principal btn-lg" href="#catalogo">Ver zapatillas</a>
		</div>
		<?php if ($portada && foto_producto($portada) !== ''): ?>
			<div class="portada-foto">
				<img src="<?= foto_producto($portada) ?>" width="800" height="800" alt="Zapatilla <?= html_escape($portada->marca.' '.$portada->nombre) ?>, imagen referencial">
				<a href="<?= site_url('producto/'.$portada->slug) ?>"><?= html_escape($portada->marca.' '.$portada->nombre) ?></a>
			</div>
		<?php endif; ?>
	</section>
<?php endif; ?>

<section class="container seccion" id="catalogo">
	<div class="catalogo-barra">
		<?php $etiqueta = $con_portada ? 'h2' : 'h1'; ?>
		<<?= $etiqueta ?> class="titulo mb-0"><?= html_escape($encabezado) ?> <span>(<?= count($productos) ?>)</span></<?= $etiqueta ?>>

		<div class="catalogo-controles">
			<?php if ($hay_filtros): ?>
				<a href="<?= site_url() ?>#catalogo">Quitar filtros</a>
			<?php endif; ?>
			<button class="btn btn-outline-dark" id="boton-filtros" type="button" aria-controls="filtros" hidden>Ocultar filtros</button>
			<label class="visually-hidden" for="orden">Ordenar por</label>
			<select class="form-select w-auto" id="orden" name="orden" form="filtros">
				<?php foreach ($opciones['orden'] as $valor => $texto): ?>
					<option value="<?= $valor ?>" <?= $orden === $valor ? 'selected' : '' ?>><?= $texto ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="catalogo">
		<?php $this->load->view('tienda/filtros'); ?>

		<div class="catalogo-productos">
			<?php if (empty($productos)): ?>
				<p>No hay zapatillas disponibles con esos filtros.</p>
				<a class="btn btn-principal" href="<?= site_url() ?>#catalogo">Ver todas</a>
			<?php else: ?>
				<div class="rejilla">
					<?php foreach ($productos as $producto): ?>
						<?php $this->load->view('tienda/tarjeta', array('producto' => $producto, 'nivel' => $con_portada ? 'h3' : 'h2')); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>

<?php $this->load->view('plantilla/pie'); ?>
