<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
// Panel izquierdo. Cada grupo: nombre en la dirección => título
$grupos = array('categoria' => 'Categoría', 'talla' => 'Talla', 'marca' => 'Marca', 'precio' => 'Precio');
?>
<form class="panel" id="filtros" method="get" action="<?= site_url() ?>" aria-label="Filtros">
	<details open>
		<summary>Género</summary>
		<div class="panel-opciones">
			<?php foreach (array('' => 'Todos') + $opciones['genero'] as $valor => $texto): ?>
				<label class="opcion">
					<input class="form-check-input" type="radio" name="genero" value="<?= $valor ?>" <?= $filtros['genero'] === $valor ? 'checked' : '' ?>>
					<?= $texto ?>
				</label>
			<?php endforeach; ?>
		</div>
	</details>

	<?php foreach ($grupos as $grupo => $nombre): ?>
		<details open>
			<summary><?= $nombre ?></summary>
			<div class="<?= $grupo === 'talla' ? 'panel-tallas' : 'panel-opciones' ?>">
				<?php foreach ($opciones[$grupo] as $valor => $texto): ?>
					<?php $marcado = in_array((string) $valor, $filtros[$grupo], TRUE) ? 'checked' : ''; ?>
					<?php if ($grupo === 'talla'): ?>
						<input class="btn-check" type="checkbox" name="talla[]" id="filtro-talla-<?= (int) $valor ?>" value="<?= (int) $valor ?>" <?= $marcado ?>>
						<label class="talla" for="filtro-talla-<?= (int) $valor ?>"><?= (int) $texto ?></label>
					<?php else: ?>
						<label class="opcion">
							<input class="form-check-input" type="checkbox" name="<?= $grupo ?>[]" value="<?= html_escape($valor) ?>" <?= $marcado ?>>
							<?= html_escape($texto) ?>
						</label>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		</details>
	<?php endforeach; ?>

	<button class="btn btn-principal w-100 panel-aplicar" type="submit">Ver resultados</button>
</form>
