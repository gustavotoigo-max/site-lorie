/* Lorié — Pixel do Meta (Instagram/Facebook).
   Nada é carregado nem enviado antes de a visitante aceitar os cookies de divulgação no aviso do site. */
(function (w, d) {
	'use strict';
	var P = w.LORIE_PIXEL;
	if (!P || !P.id) return;
	var started = false;

	function allowed() {
		try { return JSON.parse(localStorage.getItem('lorie_cookie_mkt')) === 'yes'; } catch (e) { return false; }
	}

	function send(ev) {
		if (!started || !ev || !ev.name) return;
		if (ev.once) {
			// Evento que só vale uma vez (a compra): recarregar a página não envia de novo.
			try {
				if (localStorage.getItem(ev.once)) return;
				localStorage.setItem(ev.once, '1');
			} catch (e) {}
		}
		if (ev.id) w.fbq('track', ev.name, ev.data || {}, { eventID: ev.id });
		else w.fbq('track', ev.name, ev.data || {});
	}

	function start() {
		if (started) {
			w.fbq('consent', 'grant');
			return;
		}
		started = true;
		if (!w.fbq) {
			// Mesma fila do código oficial: guarda as chamadas até a biblioteca do Meta chegar.
			var n = w.fbq = function () {
				if (n.callMethod) n.callMethod.apply(n, arguments);
				else n.queue.push(arguments);
			};
			if (!w._fbq) w._fbq = n;
			n.push = n;
			n.loaded = true;
			n.version = '2.0';
			n.queue = [];
			var s = d.createElement('script');
			s.async = true;
			s.src = P.src;
			d.head.appendChild(s);
		}
		w.fbq('init', P.id);
		w.fbq('track', 'PageView');
		(P.events || []).forEach(send);
	}

	// O aviso de cookies do tema avisa a escolha por este evento.
	d.addEventListener('lorie:consent', function (e) {
		if (e.detail && e.detail.marketing) start();
		else if (started) w.fbq('consent', 'revoke');
	});
	// O carrinho do tema avisa cada peça adicionada.
	d.addEventListener('lorie:added', function (e) {
		var data = e.detail && e.detail.pixel;
		if (data) send({ name: 'AddToCart', data: data });
	});

	if (allowed()) start();
})(window, document);
