<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Producto_model extends CI_Model {

	// Productos activos con su marca y sus tallas.
	// Devuelve id de producto => producto, con ->tallas (id de talla => talla)
	public function obtener_activos()
	{
		// Una reserva vencida no debe ocultar pares disponibles
		$this->load->model('Reserva_model');
		$this->Reserva_model->liberar_vencidas();

		$filas = $this->db
			->select('p.id, p.nombre, p.descripcion, p.detalle, p.superficie, p.amortiguacion, p.categoria, p.precio, p.imagen, m.nombre AS marca')
			->from('productos p')
			->join('marcas m', 'm.id = p.marca_id')
			->where('p.activo', 1)
			->order_by('p.id', 'ASC')
			->get()
			->result();

		$productos = array();

		foreach ($filas as $producto)
		{
			$producto->tallas = array();
			// Dirección de su página: "nike-pegasus-41"
			$producto->slug = url_title($producto->marca.' '.$producto->nombre, '-', TRUE);
			$productos[(int) $producto->id] = $producto;
		}

		if (empty($productos))
		{
			return $productos;
		}

		$tallas = $this->db
			->where_in('producto_id', array_keys($productos))
			->order_by('genero', 'ASC')
			->order_by('talla', 'ASC')
			->get('producto_tallas')
			->result();

		foreach ($tallas as $talla)
		{
			$talla->disponible = $talla->stock - $talla->reservado;
			$productos[(int) $talla->producto_id]->tallas[(int) $talla->id] = $talla;
		}

		return $productos;
	}

	// Aplica los filtros del catálogo. Entre grupos se exige todo;
	// dentro de un grupo basta una opción: (Nike o Asics) y (talla 42)
	public function filtrar($productos, $filtros)
	{
		return array_filter($productos, function ($producto) use ($filtros) {
			if ( ! empty($filtros['categoria']) && ! in_array(strtolower($producto->categoria), $filtros['categoria'], TRUE))
			{
				return FALSE;
			}

			if ( ! empty($filtros['marca']) && ! in_array(url_title($producto->marca, '-', TRUE), $filtros['marca'], TRUE))
			{
				return FALSE;
			}

			if ( ! empty($filtros['precio']) && ! in_array($this->_rango_precio($producto->precio), $filtros['precio'], TRUE))
			{
				return FALSE;
			}

			if ($filtros['genero'] === '' && empty($filtros['talla']))
			{
				return TRUE;
			}

			// Género y talla deben cumplirse en la misma talla, y con pares disponibles
			foreach ($producto->tallas as $talla)
			{
				if ($talla->disponible > 0
					&& ($filtros['genero'] === '' OR strtolower($talla->genero) === $filtros['genero'])
					&& (empty($filtros['talla']) OR in_array((string) $talla->talla, $filtros['talla'], TRUE)))
				{
					return TRUE;
				}
			}

			return FALSE;
		});
	}

	// Ordena por precio o nombre. "destacados" conserva el orden de la base
	public function ordenar($productos, $orden)
	{
		if ($orden === 'menor-precio')
		{
			uasort($productos, function ($a, $b) { return $a->precio <=> $b->precio; });
		}
		elseif ($orden === 'mayor-precio')
		{
			uasort($productos, function ($a, $b) { return $b->precio <=> $a->precio; });
		}
		elseif ($orden === 'nombre')
		{
			uasort($productos, function ($a, $b) { return strcasecmp($a->marca.' '.$a->nombre, $b->marca.' '.$b->nombre); });
		}

		return $productos;
	}

	private function _rango_precio($precio)
	{
		if ($precio < 500) return 'hasta-500';
		if ($precio <= 600) return '500-600';
		return 'mas-600';
	}

	// Otros 4 modelos: primero los de la misma categoría
	public function relacionados($productos, $actual)
	{
		$misma = array();
		$otras = array();

		foreach ($productos as $producto)
		{
			if ($producto->id === $actual->id)
			{
				continue;
			}

			if ($producto->categoria === $actual->categoria)
			{
				$misma[] = $producto;
			}
			else
			{
				$otras[] = $producto;
			}
		}

		return array_slice(array_merge($misma, $otras), 0, 4);
	}
}
