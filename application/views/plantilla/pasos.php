<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<ol class="pasos container" aria-label="Pasos de la compra">
	<?php foreach (array(1 => 'Carro', 2 => 'Datos', 3 => 'Pago') as $numero => $texto): ?>
		<li class="<?= $numero < $paso ? 'hecho' : '' ?>" <?= $numero === $paso ? 'aria-current="step"' : '' ?>>
			<span><?= $numero ?></span> <?= $texto ?>
		</li>
	<?php endforeach; ?>
</ol>
