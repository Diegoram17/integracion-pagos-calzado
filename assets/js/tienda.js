// Mejoras del catálogo. Sin JavaScript los filtros también funcionan, con su botón
(function () {
	var formulario = document.getElementById('filtros');
	var boton = document.getElementById('boton-filtros');
	var catalogo = document.getElementById('catalogo');

	if (!formulario || !boton) return;

	var escritorio = window.matchMedia('(min-width: 992px)');

	// En escritorio el panel empieza abierto; en el celular, cerrado
	function mostrar(abierto) {
		catalogo.classList.toggle('sin-panel', !abierto);
		boton.setAttribute('aria-expanded', abierto);
		boton.textContent = abierto ? 'Ocultar filtros' : 'Mostrar filtros';
	}

	document.documentElement.classList.add('con-js');
	boton.hidden = false;
	mostrar(escritorio.matches);
	escritorio.addEventListener('change', function () { mostrar(escritorio.matches); });

	boton.addEventListener('click', function () {
		mostrar(catalogo.classList.contains('sin-panel'));
	});

	// En escritorio cada cambio se aplica al instante. En el celular se eligen
	// varios filtros y se confirma con el botón
	document.addEventListener('change', function (evento) {
		if (evento.target.form !== formulario) return;
		if (evento.target.name === 'orden' || escritorio.matches) formulario.submit();
	});
})();

// Galería del producto: cada miniatura cambia la foto grande
(function () {
	var principal = document.getElementById('foto-principal');
	var enlaces = document.querySelectorAll('.vistas a');
	var ampliar = document.getElementById('ampliar');
	var visor = document.getElementById('visor');

	if (!principal || !visor) return;

	enlaces.forEach(function (enlace) {
		enlace.addEventListener('click', function (evento) {
			// Con Ctrl, Shift o Cmd se respeta abrir en otra pestaña
			if (evento.ctrlKey || evento.shiftKey || evento.metaKey) return;

			evento.preventDefault();
			principal.src = enlace.href;
			principal.alt = enlace.dataset.alt;
			ampliar.href = enlace.href;
			enlaces.forEach(function (otro) { otro.removeAttribute('aria-current'); });
			enlace.setAttribute('aria-current', 'true');
		});
	});

	// Clic en la foto grande: se abre en un visor. <dialog> ya cierra con Escape
	ampliar.addEventListener('click', function (evento) {
		if (evento.ctrlKey || evento.shiftKey || evento.metaKey) return;

		evento.preventDefault();
		var foto = visor.querySelector('img');
		foto.src = principal.src;
		foto.alt = principal.alt;
		visor.showModal();
	});

	// Cualquier clic dentro o fuera de la foto lo cierra
	visor.addEventListener('click', function () { visor.close(); });
})();

// Carro: el ícono abre un panel a la derecha. Precios y stock los pone el servidor.
// Si algo falla, el enlace o el formulario funcionan como sin JavaScript
(function () {
	var icono = document.getElementById('abrir-carro');
	var panel = document.getElementById('panel-carro');
	var agregar = document.getElementById('agregar');

	if (!icono || !panel || !panel.showModal) return;

	// Muestra el panel que envió el servidor y actualiza el número del ícono
	function mostrar(html) {
		panel.innerHTML = html;
		document.getElementById('numero-carro').textContent = panel.querySelector('[data-pares]').dataset.pares;
		if (!panel.open) panel.showModal();
	}

	// El contenido se reemplazó: devuelve el foco al mismo botón, o al de cerrar
	function enfocar(boton) {
		var mismo = boton && boton.id ? document.getElementById(boton.id) : null;
		var destino = mismo && !mismo.disabled ? mismo : panel.querySelector('[data-cerrar]');
		destino.focus();
	}

	function pedir(direccion, opciones) {
		opciones = opciones || {};
		opciones.headers = { 'X-Requested-With': 'XMLHttpRequest' };
		return fetch(direccion, opciones);
	}

	// Envía un formulario del carro sin salir de la página
	function enviar(formulario, boton, alFallar) {
		if (formulario.dataset.enviando) return;
		formulario.dataset.enviando = '1';

		var datos = new FormData(formulario);
		if (boton && boton.name) datos.append(boton.name, boton.value);

		pedir(formulario.action, { method: 'POST', body: datos }).then(function (respuesta) {
			return respuesta.text().then(function (texto) {
				if (respuesta.ok) {
					mostrar(texto);
					enfocar(boton);
				} else if (respuesta.status === 422 && alFallar) {
					alFallar(texto);
				} else {
					throw new Error('Respuesta ' + respuesta.status);
				}
			});
		}).then(function () {
			delete formulario.dataset.enviando;
		}).catch(function () {
			// La página del carro muestra el estado real
			window.location.href = icono.href;
		});
	}

	icono.addEventListener('click', function (evento) {
		if (evento.ctrlKey || evento.shiftKey || evento.metaKey) return;

		evento.preventDefault();
		pedir(icono.dataset.panel).then(function (respuesta) {
			if (!respuesta.ok) throw new Error('Respuesta ' + respuesta.status);
			return respuesta.text();
		}).then(mostrar).catch(function () { window.location.href = icono.href; });
	});

	if (agregar) {
		agregar.addEventListener('submit', function (evento) {
			var aviso = document.getElementById('error-agregar');

			evento.preventDefault();
			aviso.hidden = true;
			enviar(agregar, evento.submitter, function (mensaje) {
				aviso.textContent = mensaje;
				aviso.hidden = false;
			});
		});
	}

	// Botones −, + y Eliminar dentro del panel
	panel.addEventListener('submit', function (evento) {
		var boton = evento.submitter;

		evento.preventDefault();
		enviar(evento.target, boton);
	});

	// Cierra con los botones o con un clic fuera del panel. Escape ya lo cierra
	panel.addEventListener('click', function (evento) {
		if (evento.target === panel || evento.target.closest('[data-cerrar]')) panel.close();
	});
})();

// Paso Pago: evita el doble envío y muestra el tiempo que queda.
// El servidor decide el vencimiento; aquí solo se cuenta
(function () {
	var formulario = document.getElementById('form-pago');
	var reloj = document.getElementById('tiempo-qr');

	if (formulario) {
		formulario.addEventListener('submit', function () {
			document.querySelector('button[form="form-pago"]').disabled = true;
		});

		// Al volver con el botón Atrás, el navegador puede conservar el botón apagado
		window.addEventListener('pageshow', function () {
			document.querySelector('button[form="form-pago"]').disabled = false;
		});
	}

	if (!reloj) return;

	// Pregunta al servidor si el pago cambió. Al cambiar, recarga y el servidor
	// muestra el resultado; el navegador nunca decide que está pagado
	var caja = document.getElementById('pago-qr');

	function preguntar() {
		fetch(caja.dataset.estado, { cache: 'no-store' }).then(function (respuesta) {
			if (!respuesta.ok) throw new Error('Respuesta ' + respuesta.status);
			return respuesta.json();
		}).then(function (datos) {
			if (datos.estado !== 'PENDIENTE') {
				window.location.reload();
			} else {
				setTimeout(preguntar, 3000);
			}
		}).catch(function () {
			// Sin conexión se intenta otra vez, con más espera
			setTimeout(preguntar, 6000);
		});
	}

	setTimeout(preguntar, 3000);

	var final = Date.now() + Number(reloj.dataset.segundos) * 1000;

	function contar() {
		var quedan = Math.max(0, Math.ceil((final - Date.now()) / 1000));
		reloj.textContent = Math.floor(quedan / 60) + ':' + String(quedan % 60).padStart(2, '0');

		if (quedan === 0) {
			clearInterval(repetir);
			// Un segundo más, para que el servidor ya lo considere vencido
			setTimeout(function () { window.location.reload(); }, 1000);
		}
	}

	var repetir = setInterval(contar, 1000);
	contar();
})();
