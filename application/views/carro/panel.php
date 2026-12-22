<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $total_pares = array_sum(array_column($lineas, 'cantidad')); ?>
<div class="panel-cabecera" data-pares="<?= $total_pares ?>">
	<h2 class="subtitulo mb-0">Tu carro (<?= $total_pares ?>)</h2>
	<button class="btn-close" type="button" data-cerrar aria-label="Cerrar"></button>
</div>

<?php if (empty($lineas)): ?>
	<p class="panel-lista">Todavía está vacío. Elige una zapatilla y tu talla para empezar.</p>
	<div class="panel-pie">
		<button class="btn btn-principal btn-lg w-100" type="button" data-cerrar>Seguir comprando</button>
	</div>
<?php else: ?>
	<ul class="list-unstyled carro panel-lista">
		<?php foreach ($lineas as $linea) $this->load->view('carro/linea', array('linea' => $linea)); ?>
	</ul>
	<div class="panel-pie">
		<p class="carro-total"><span>Total <small>IGV incluido</small></span> <strong><?= soles(array_sum(array_column($lineas, 'subtotal')) / 100) ?></strong></p>
		<div class="d-flex gap-2">
			<button class="btn btn-lg flex-fill" type="button" data-cerrar>Seguir comprando</button>
			<a class="btn btn-principal btn-lg flex-fill" href="<?= site_url('carro') ?>">Ir al carro</a>
		</div>
	</div>
<?php endif; ?>
