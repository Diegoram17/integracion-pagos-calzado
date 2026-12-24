<?php defined('BASEPATH') OR exit('No direct script access allowed');
// Los correos no cargan la hoja de estilos de la tienda: van dentro de cada etiqueta ?>
<!DOCTYPE html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Pago confirmado</title>
</head>
<body style="margin:0; padding:24px 12px; background:#f3f4f6; color:#14161f; font-family:Arial, sans-serif; font-size:16px; line-height:1.5">
<div style="max-width:560px; margin:0 auto; background:#ffffff">
	<div style="padding:20px 24px; background:#14161f; color:#ffffff; font-size:20px; font-weight:bold; font-style:italic">IMPULSO <span style="color:#ff6b4a">90</span></div>
	<div style="padding:24px">
		<h1 style="margin:0 0 8px; font-size:22px">Pago confirmado</h1>
		<p style="margin:0 0 20px">Gracias por tu compra. Este es el resumen de tu pedido <strong><?= html_escape($pedido->codigo) ?></strong>.</p>
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">
			<?php foreach ($detalle as $linea): ?>
				<tr>
					<td style="padding:12px 0; border-top:1px solid #e5e7eb">
						<strong><?= html_escape($linea->marca.' '.$linea->nombre_producto) ?></strong><br>
						<span style="color:#5b6170; font-size:14px"><?= texto_talla($linea->genero, $linea->talla) ?>, <?= (int) $linea->cantidad ?> × <?= soles($linea->precio) ?></span>
					</td>
					<td align="right" valign="top" style="padding:12px 0; border-top:1px solid #e5e7eb; white-space:nowrap"><?= soles($linea->subtotal) ?></td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<td style="padding:12px 0 0; border-top:1px solid #e5e7eb">Productos, sin IGV</td>
				<td align="right" style="padding:12px 0 0; border-top:1px solid #e5e7eb"><?= soles($pedido->total - $pedido->igv) ?></td>
			</tr>
			<tr><td>IGV (18 %)</td><td align="right"><?= soles($pedido->igv) ?></td></tr>
			<tr style="font-size:18px; font-weight:bold"><td style="padding-top:8px">Total</td><td align="right" style="padding-top:8px"><?= soles($pedido->total) ?></td></tr>
		</table>
		<p style="margin:24px 0"><a href="<?= html_escape($enlace) ?>" style="display:inline-block; padding:12px 20px; background:#1d4ed8; color:#ffffff; text-decoration:none; font-weight:bold; border-radius:6px">Ver mi pedido</a></p>
		<p style="margin:0; color:#5b6170; font-size:14px">Guarda este correo: el enlace es la forma de volver a tu pedido. No lo compartas.</p>
	</div>
</div>
</body>
</html>
