/* Lorié — quadro do Pix direto (página "pedido recebido" e Minha conta › pedido): QR Code e botão de copiar. */
(function () {
	'use strict';
	document.querySelectorAll('[data-lorie-pix]').forEach(function (box) {
		var code = box.getAttribute('data-lorie-pix');
		var holder = box.querySelector('[data-pix-qr]');
		if (holder && window.qrcode && code) {
			try {
				var qr = window.qrcode(0, 'M');
				qr.addData(code);
				qr.make();
				var n = qr.getModuleCount();
				var quiet = 4; // margem branca em volta, exigida para a leitura
				var scale = 6;
				var canvas = document.createElement('canvas');
				canvas.width = canvas.height = (n + quiet * 2) * scale;
				var ctx = canvas.getContext('2d');
				ctx.fillStyle = '#fff';
				ctx.fillRect(0, 0, canvas.width, canvas.height);
				ctx.fillStyle = '#000';
				for (var r = 0; r < n; r++) {
					for (var c = 0; c < n; c++) {
						if (qr.isDark(r, c)) ctx.fillRect((c + quiet) * scale, (r + quiet) * scale, scale, scale);
					}
				}
				canvas.setAttribute('role', 'img');
				canvas.setAttribute('aria-label', 'QR Code do Pix');
				holder.appendChild(canvas);
			} catch (e) {
				holder.hidden = true; // sem QR Code, o copia e cola continua valendo
			}
		} else if (holder) {
			holder.hidden = true;
		}

		var btn = box.querySelector('[data-pix-copy]');
		var input = box.querySelector('input[readonly]');
		if (!btn || !input) return;
		var label = btn.textContent;
		var done = function () {
			btn.textContent = 'Copiado ✓';
			setTimeout(function () { btn.textContent = label; }, 2200);
		};
		btn.addEventListener('click', function () {
			input.focus();
			input.select();
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); });
			} else {
				document.execCommand('copy');
				done();
			}
		});
		input.addEventListener('focus', function () { input.select(); });
	});
})();
