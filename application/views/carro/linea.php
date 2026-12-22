<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
// Un producto del carro. Lo usan el panel y la página del carro
$zapatilla = $linea['producto'];
$id = (int) $linea['talla']->id;
$pares = $linea['cantidad'];
$nombre = $zapatilla->marca.' '.$zapatilla->nombre;
$foto = foto_producto($zapatilla);
$maximo = min(Carro_compra::CANTIDAD_MAXIMA, $linea['talla']->disponible);
?>
<li>
	<?php if ($foto !== ''): ?>
		<img src="<?= $foto ?>" width="96" height="96" alt="">
	<?php endif; ?>
	<div class="flex-fill">
		<a class="carro-nombre" href="<?= site_url('producto/'.$zapatilla->slug) ?>"><?= html_escape($nombre) ?></a>
		<p class="text-secondary small mb-2"><?= texto_talla($linea['talla']->genero, $linea['talla']->talla) ?>, <?= soles($zapatilla->precio) ?> cada par</p>

		<?= form_open('carro/cambiar', array('class' => 'd-flex flex-wrap align-items-center gap-3'), array('talla_id' => $id)) ?>
			<div class="cantidad">
				<button type="submit" id="menos-<?= $id ?>" name="cantidad" value="<?= $pares - 1 ?>" aria-label="Quitar un par de <?= html_escape($nombre) ?>" <?= $pares <= 1 ? 'disabled' : '' ?>>−</button>
				<span><span class="visually-hidden">Cantidad: </span><?= $pares ?></span>
				<button type="submit" id="mas-<?= $id ?>" name="cantidad" value="<?= $pares + 1 ?>" aria-label="Agregar un par de <?= html_escape($nombre) ?>" <?= $pares >= $maximo ? 'disabled' : '' ?>>+</button>
			</div>
			<button class="btn btn-link px-0" type="submit" name="quitar" value="1">Eliminar<span class="visually-hidden"> <?= html_escape($nombre) ?></span></button>
			<strong class="importe ms-auto"><?= soles($linea['subtotal'] / 100) ?></strong>
		<?= form_close() ?>

		<?php if ($linea['problema'] !== ''): ?>
			<p class="texto-error"><?= html_escape($linea['problema']) ?></p>
		<?php endif; ?>
	</div>
</li>
