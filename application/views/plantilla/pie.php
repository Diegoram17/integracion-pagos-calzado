<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
	</main>

	<footer class="pie">
		<div class="container d-flex flex-wrap justify-content-between align-items-center gap-3">
			<a class="logo" href="<?= site_url() ?>">IMPULSO <span>90</span></a>
			<nav class="d-flex flex-wrap" aria-label="Pie de página">
				<a href="<?= site_url() ?>?categoria=running">Running</a>
				<a href="<?= site_url() ?>?categoria=trail">Trail</a>
				<a href="<?= site_url() ?>?categoria=urbana">Urbana</a>
				<a href="<?= site_url('carro') ?>">Carro</a>
				<a href="<?= site_url('privacidad') ?>">Privacidad</a>
			</nav>
		</div>
	</footer>
	<?php // El panel no hace falta en los pasos de la compra: ahí ya se ve el resumen ?>
	<?php if ( ! isset($paso)): ?>
	<dialog class="panel-carro" id="panel-carro" aria-label="Tu carro"></dialog>
	<?php endif; ?>
	<?php // La fecha del archivo evita que el navegador use una versión vieja guardada ?>
	<script src="<?= base_url('assets/js/tienda.js?v='.filemtime(FCPATH.'assets/js/tienda.js')) ?>"></script>
</body>
</html>
