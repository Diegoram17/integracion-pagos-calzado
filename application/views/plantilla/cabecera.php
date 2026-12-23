<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $en_carro = $this->carro_compra->contar(); ?>
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php if ( ! empty($privada)): ?>
	<meta name="robots" content="noindex, nofollow">
	<?php endif; ?>
	<title><?= html_escape($titulo) ?> | Impulso 90</title>
	<link rel="stylesheet" href="<?= base_url('assets/css/bootstrap.min.css') ?>">
	<link rel="stylesheet" href="<?= base_url('assets/css/tienda.css?v='.filemtime(FCPATH.'assets/css/tienda.css')) ?>">
</head>
<body>
	<a class="visually-hidden-focusable" href="#contenido">Saltar al contenido</a>

	<header class="barra">
		<div class="container d-flex justify-content-between align-items-center">
			<a class="logo" href="<?= site_url() ?>">IMPULSO <span>90</span></a>
			<nav class="d-flex align-items-center" aria-label="Principal">
				<a class="barra-enlace" href="<?= site_url() ?>?genero=varon">Varón</a>
				<a class="barra-enlace" href="<?= site_url() ?>?genero=dama">Dama</a>
				<a class="barra-enlace d-none d-md-block" href="<?= site_url() ?>?categoria=running">Running</a>
				<a class="barra-enlace d-none d-md-block" href="<?= site_url() ?>?categoria=trail">Trail</a>
				<a class="barra-enlace d-none d-md-block" href="<?= site_url() ?>?categoria=urbana">Urbana</a>
				<a class="barra-enlace barra-carro" id="abrir-carro" href="<?= site_url('carro') ?>" data-panel="<?= site_url('carro/panel') ?>">
					<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="9" cy="20" r="1.25"/><circle cx="18" cy="20" r="1.25"/><path d="M2 3h3l2.7 12.2h10.6L21 7H6"/>
					</svg>
					<span class="visually-hidden">Carro, pares:</span>
					<span class="barra-numero" id="numero-carro"><?= $en_carro ?></span>
				</a>
			</nav>
		</div>
	</header>

	<main id="contenido">
	<?php if (isset($paso)) $this->load->view('plantilla/pasos'); ?>
