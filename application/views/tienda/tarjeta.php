<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
// Tarjeta de un producto. Recibe $producto y $nivel (h2 o h3)
$foto = foto_producto($producto);
$pares = 0;

foreach ($producto->tallas as $talla)
{
	$pares += max($talla->disponible, 0);
}
?>
<a class="tarjeta" href="<?= site_url('producto/'.$producto->slug) ?>">
	<?php if ($foto !== ''): ?>
		<img class="foto" src="<?= $foto ?>" width="800" height="800" loading="lazy" alt="">
	<?php else: ?>
		<span class="foto foto-falta"><?= html_escape($producto->marca.' '.$producto->nombre) ?></span>
	<?php endif; ?>
	<<?= $nivel ?> class="tarjeta-nombre"><?= html_escape($producto->marca.' '.$producto->nombre) ?></<?= $nivel ?>>
	<span class="tarjeta-texto"><?= html_escape($producto->descripcion) ?></span>
	<span class="tarjeta-precio"><?= soles($producto->precio) ?></span>
	<?php if ($pares < 1): ?><span class="tarjeta-texto">Agotado</span><?php endif; ?>
</a>
