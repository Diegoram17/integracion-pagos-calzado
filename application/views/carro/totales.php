<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
// Totales del carro. Se calculan en céntimos con los precios de la base
$total = array_sum(array_column($lineas, 'subtotal'));
$igv = igv_incluido($total);
?>
<dl class="totales">
	<div><dt>Productos (<?= array_sum(array_column($lineas, 'cantidad')) ?>), sin IGV</dt><dd><?= soles(($total - $igv) / 100) ?></dd></div>
	<div><dt>IGV (18 %)</dt><dd><?= soles($igv / 100) ?></dd></div>
	<div class="total"><dt>Total</dt><dd><?= soles($total / 100) ?></dd></div>
</dl>
