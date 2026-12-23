<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<h2 class="subtitulo">Pago con tarjeta</h2>
<?php if ($pago->estado === 'PENDIENTE'): ?>
	<?php // La página pregunta por el estado y cambia sola ?>
	<div class="alert alert-info" role="status" data-estado="<?= site_url('pedido/estado/'.$pedido->token) ?>">
		<strong>Estamos comprobando tu pago.</strong> No vuelvas a pagar. Esta página cambia sola cuando haya una respuesta.
	</div>
<?php else: ?>
	<div class="alert alert-warning">Este pago necesita revisión. No vuelvas a pagar.</div>
<?php endif; ?>
