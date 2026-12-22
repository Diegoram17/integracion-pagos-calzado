<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Puede mostrarse antes de que exista un controlador. Por eso no usa la base,
// el carro ni la plantilla general, y arma las direcciones con config_item()
$base = config_item('base_url');
$inicio = $base.config_item('index_page');
?><!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex">
	<title>Página no encontrada | Impulso 90</title>
	<link rel="stylesheet" href="<?= html_escape($base) ?>assets/css/bootstrap.min.css">
	<link rel="stylesheet" href="<?= html_escape($base) ?>assets/css/tienda.css">
</head>
<body>
	<header class="barra">
		<div class="container d-flex align-items-center">
			<a class="logo" href="<?= html_escape($inicio) ?>">IMPULSO <span>90</span></a>
		</div>
	</header>

	<main class="container py-5">
		<h1 class="titulo">No encontramos esta página</h1>
		<p>La dirección puede estar mal escrita o el producto ya no está disponible.</p>
		<a class="btn btn-principal btn-lg" href="<?= html_escape($inicio) ?>">Ver zapatillas</a>
	</main>
</body>
</html>
