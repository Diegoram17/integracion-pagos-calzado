<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $this->load->view('plantilla/cabecera'); ?>

<div class="container seccion texto-largo">
	<h1>Política de privacidad</h1>
	<p>Esta página explica qué datos usa Impulso 90 cuando compras y para qué.</p>

	<h2 class="subtitulo">Qué datos pedimos</h2>
	<p>Tu nombre, tu correo y tu celular, que escribes al hacer un pedido. También guardamos lo que compraste, el importe y el resultado del pago.</p>

	<h2 class="subtitulo">Para qué los usamos</h2>
	<ul>
		<li>Para registrar tu pedido y mostrártelo.</li>
		<li>Para cobrar y confirmar tu pago.</li>
		<li>Para enviarte un correo con el resumen y el enlace de tu pedido.</li>
	</ul>
	<p>No enviamos publicidad ni vendemos tus datos.</p>

	<h2 class="subtitulo">Datos de pago</h2>
	<p>Los datos de tu tarjeta, o el celular y el código de Yape, van directamente a Mercado Pago. No pasan por nuestro servidor ni los guardamos.</p>

	<h2 class="subtitulo">Con quién los compartimos</h2>
	<ul>
		<li><strong>Mercado Pago</strong> recibe tu correo, el código del pedido y el importe para procesar el pago. Aplica su propia política de privacidad.</li>
		<li><strong>Google</strong> entrega el correo de tu pedido por medio de Gmail. Usamos ese acceso solo para enviar.</li>
		<li><strong>Railway</strong> aloja la tienda y su base de datos.</li>
	</ul>

	<h2 class="subtitulo">Cookies</h2>
	<p>Usamos una cookie que recuerda las tallas y cantidades de tu carro por <?= Carro_compra::DIAS ?> días, y otras de corta duración para proteger los formularios y mostrar avisos. No usamos cookies de publicidad. Al pagar, Mercado Pago puede usar las suyas.</p>

	<h2 class="subtitulo">Protección contra abusos</h2>
	<p>Para limitar los pedidos automáticos, guardamos un código calculado a partir de tu dirección de internet, no la dirección. Se borra con los pedidos siguientes, pasados 10 minutos.</p>

	<h2 class="subtitulo">Tus datos</h2>
	<p>Los pedidos no se borran de forma automática.<?php if ($contacto !== ''): ?> Para consultar, corregir o eliminar tus datos, escríbenos a <a href="mailto:<?= html_escape($contacto) ?>"><?= html_escape($contacto) ?></a>.<?php endif; ?></p>

	<p class="text-secondary mb-0">Actualizada el 23 de diciembre de 2026.</p>
</div>

<?php $this->load->view('plantilla/pie'); ?>
