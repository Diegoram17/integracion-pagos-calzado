<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $this->load->view('plantilla/cabecera'); ?>
<?php
$nombre = $producto->marca.' '.$producto->nombre;
$foto = foto_producto($producto);
$vistas = vistas_producto($producto);
$pocas = array();
$pares = 0;

foreach ($producto->tallas as $talla)
{
	$pares += max($talla->disponible, 0);

	if ($talla->disponible === 1 OR $talla->disponible === 2)
	{
		$pocas[] = texto_talla($talla->genero, $talla->talla).': '.($talla->disponible === 1 ? 'queda 1 par' : 'quedan 2 pares');
	}
}
?>

<div class="container seccion">
	<nav class="ruta" aria-label="Ruta">
		<a href="<?= site_url() ?>#catalogo">Zapatillas</a> / <a href="<?= site_url().'?categoria='.rawurlencode(strtolower($producto->categoria)) ?>"><?= html_escape($producto->categoria) ?></a>
	</nav>

	<div class="row g-4 g-lg-5">
		<div class="col-md-6">
			<?php if ($foto !== ''): ?>
				<?php // Sin JavaScript, el enlace abre la foto en grande ?>
				<a class="ampliar" id="ampliar" href="<?= $foto ?>">
					<img class="foto" id="foto-principal" src="<?= $foto ?>" width="800" height="800" alt="<?= html_escape($nombre) ?> de lado, imagen referencial">
					<span>Ampliar</span>
				</a>
			<?php else: ?>
				<div class="foto foto-falta"><?= html_escape($nombre) ?></div>
			<?php endif; ?>
		</div>

		<div class="col-md-6">
			<p class="tarjeta-marca mb-1"><?= html_escape($producto->marca) ?></p>
			<h1 class="titulo mb-2"><?= html_escape($producto->nombre) ?></h1>
			<p class="precio"><?= soles($producto->precio) ?> <span>IGV incluido</span></p>
			<p class="mb-3"><?= html_escape($producto->descripcion) ?></p>

			<?php if (count($vistas) > 1): ?>
				<ul class="vistas" aria-label="Vistas de la zapatilla">
					<?php foreach ($vistas as $texto => $direccion): ?>
						<li>
							<?php // Sin JavaScript, el enlace abre la foto ?>
							<a href="<?= $direccion ?>" data-alt="<?= html_escape($nombre.' '.$texto) ?>, imagen referencial" <?= $direccion === $foto ? 'aria-current="true"' : '' ?>>
								<img src="<?= $direccion ?>" width="96" height="96" alt="Ver <?= $texto ?>">
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?= form_open('carro/agregar', array('id' => 'agregar'), array('producto_id' => $producto->id)) ?>

				<div class="alert alert-danger" id="error-agregar" role="alert" <?= $error === '' ? 'hidden' : '' ?>><?= html_escape($error) ?></div>

				<?php foreach (array('VARON', 'DAMA') as $genero): ?>
					<fieldset class="tallas">
						<legend>Talla <?= $genero === 'VARON' ? 'varón' : 'dama' ?></legend>
						<?php foreach ($producto->tallas as $talla): ?>
							<?php if ($talla->genero !== $genero) continue; ?>
							<?php $agotada = $talla->disponible < 1; ?>
							<input class="btn-check" type="radio" name="talla_id" id="talla-<?= (int) $talla->id ?>" value="<?= (int) $talla->id ?>"
								<?= $agotada ? 'disabled' : '' ?> <?= (int) $talla->id === $talla_id ? 'checked' : '' ?>>
							<label class="talla" for="talla-<?= (int) $talla->id ?>"><?= (int) $talla->talla ?><?= $agotada ? '<span class="visually-hidden"> agotada</span>' : '' ?></label>
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>

				<?php if ( ! empty($pocas)): ?>
					<p class="pocas"><?= html_escape(implode('. ', $pocas)) ?>.</p>
				<?php endif; ?>

				<?php if ($pares > 0): ?>
					<div class="d-flex gap-2 mt-4">
						<div>
							<label class="visually-hidden" for="cantidad">Cantidad</label>
							<select class="form-select form-select-lg" id="cantidad" name="cantidad">
								<?php for ($i = 1; $i <= Carro_compra::CANTIDAD_MAXIMA; $i++): ?>
									<option value="<?= $i ?>" <?= $i === $cantidad ? 'selected' : '' ?>><?= $i ?></option>
								<?php endfor; ?>
							</select>
						</div>
						<button class="btn btn-principal btn-lg flex-fill" type="submit">Agregar al carro</button>
					</div>
				<?php else: ?>
					<p class="fw-semibold mt-4">Este modelo está agotado.</p>
				<?php endif; ?>

			<?= form_close() ?>

			<?php if ( ! empty($producto->detalle)): ?>
				<h2 class="subtitulo mt-5 mb-2">Sobre este modelo</h2>
				<p><?= html_escape($producto->detalle) ?></p>
			<?php endif; ?>

			<dl class="ficha">
				<div><dt>Marca</dt><dd><?= html_escape($producto->marca) ?></dd></div>
				<div><dt>Categoría</dt><dd><?= html_escape($producto->categoria) ?></dd></div>
				<?php if ( ! empty($producto->superficie)): ?>
					<div><dt>Superficie</dt><dd><?= html_escape($producto->superficie) ?></dd></div>
				<?php endif; ?>
				<?php if ( ! empty($producto->amortiguacion)): ?>
					<div><dt>Amortiguación</dt><dd><?= html_escape($producto->amortiguacion) ?></dd></div>
				<?php endif; ?>
				<div><dt>Tallas</dt><dd>Varón 39 a 44, dama 35 a 39</dd></div>
				<div><dt>Pago</dt><dd>Tarjeta, Yape o Mercado Pago</dd></div>
			</dl>
		</div>
	</div>
</div>

<section class="container seccion pt-0">
	<h2 class="subtitulo">También te puede interesar</h2>
	<div class="row row-cols-2 row-cols-lg-4 g-3 g-md-4">
		<?php foreach ($relacionados as $otro): ?>
			<div class="col"><?php $this->load->view('tienda/tarjeta', array('producto' => $otro, 'nivel' => 'h3')); ?></div>
		<?php endforeach; ?>
	</div>
</section>

<dialog class="visor" id="visor" aria-label="Foto ampliada">
	<button class="btn btn-dark" type="button">Cerrar</button>
	<img src="" width="800" height="800" alt="">
</dialog>

<?php $this->load->view('plantilla/pie'); ?>
