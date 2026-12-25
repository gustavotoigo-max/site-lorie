/* Painel Lorié — interações do admin (sem dependências além do WordPress). */
(function () {
	'use strict';
	const A = window.LORIE_ADMIN || {};
	const $ = (s, r = document) => r.querySelector(s);
	const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

	function post(action, data) {
		const body = new FormData();
		body.append('action', action);
		body.append('nonce', A.nonce);
		Object.entries(data || {}).forEach(([k, v]) => body.append(k, v));
		return fetch(A.ajax, { method: 'POST', body, credentials: 'same-origin' }).then((r) => r.json());
	}

	function toast(msg, type) {
		let t = $('.lorie-toast');
		if (!t) {
			t = document.createElement('div');
			t.className = 'lorie-toast';
			document.body.appendChild(t);
		}
		t.textContent = msg;
		t.dataset.type = type || 'ok';
		t.classList.add('is-on');
		clearTimeout(t._h);
		t._h = setTimeout(() => t.classList.remove('is-on'), 3200);
	}

	/** Recarrega só o conteúdo do quadro (sem recarregar a página inteira). */
	function refreshRoot() {
		const root = $('#lorie-board-root');
		if (!root) return location.reload();
		root.classList.add('is-loading');
		return fetch(location.href, { credentials: 'same-origin' })
			.then((r) => r.text())
			.then((html) => {
				const doc = new DOMParser().parseFromString(html, 'text/html');
				const fresh = doc.querySelector('#lorie-board-root');
				if (fresh) root.innerHTML = fresh.innerHTML;
				const sub = doc.querySelector('.lorie-sub');
				if (sub && $('.lorie-sub')) $('.lorie-sub').innerHTML = sub.innerHTML;
				root.classList.remove('is-loading');
			});
	}

	/* ------------------------------------------------------------ Genéricos */
	document.addEventListener('click', (e) => {
		const c = e.target.closest('[data-confirm]');
		if (c && !window.confirm(c.dataset.confirm)) e.preventDefault();
	});
	document.addEventListener('submit', (e) => {
		const b = e.target.querySelector('[data-busy]');
		if (b) {
			b.disabled = true;
			b.textContent = b.dataset.busy;
		}
	});

	/* ------------------------------------------------------------ Media picker */
	function pickMedia(multiple, cb) {
		if (!window.wp || !wp.media) return;
		const frame = wp.media({ title: 'Escolher foto', multiple, library: { type: 'image' }, button: { text: 'Usar foto' } });
		frame.on('select', () => cb(frame.state().get('selection').toJSON()));
		frame.open();
	}

	// Instagram
	document.addEventListener('click', (e) => {
		const pick = e.target.closest('[data-pick-image]');
		if (pick) {
			const slot = pick.closest('.lorie-ig-slot');
			pickMedia(false, ([img]) => {
				const url = (img.sizes && img.sizes.thumbnail ? img.sizes.thumbnail : img).url;
				pick.style.backgroundImage = `url(${url})`;
				pick.textContent = '';
				slot.querySelector('input[type=hidden]').value = img.id;
			});
		}
		const clear = e.target.closest('[data-clear-image]');
		if (clear) {
			const slot = clear.closest('.lorie-ig-slot');
			const btn = slot.querySelector('[data-pick-image]');
			btn.style.backgroundImage = '';
			btn.textContent = '+ foto';
			slot.querySelector('input[type=hidden]').value = '';
			slot.querySelector('input[type=url]').value = '';
		}
	});

	/* ------------------------------------------------------------ Editor de produto */
	const gallery = $('[data-lorie-gallery]');
	if (gallery) {
		const addBtn = $('[data-add-images]', gallery);
		const addItem = (img) => {
			const fig = document.createElement('figure');
			fig.className = 'lorie-gallery__item';
			fig.draggable = true;
			const url = (img.sizes && img.sizes.thumbnail ? img.sizes.thumbnail : img).url;
			fig.innerHTML = `<img src="${url}" alt=""><input type="hidden" name="images[]" value="${img.id}"><button type="button" class="lorie-gallery__rm" aria-label="Remover foto">×</button>`;
			gallery.insertBefore(fig, addBtn);
		};
		addBtn.addEventListener('click', () => pickMedia(true, (imgs) => imgs.forEach(addItem)));
		gallery.addEventListener('click', (e) => {
			if (e.target.closest('.lorie-gallery__rm')) e.target.closest('figure').remove();
		});
		let drag = null;
		gallery.addEventListener('dragstart', (e) => {
			drag = e.target.closest('figure');
			if (drag) drag.classList.add('is-drag');
		});
		gallery.addEventListener('dragend', () => drag && drag.classList.remove('is-drag'));
		gallery.addEventListener('dragover', (e) => {
			e.preventDefault();
			const over = e.target.closest('figure');
			if (!drag || !over || over === drag) return;
			const r = over.getBoundingClientRect();
			gallery.insertBefore(drag, e.clientX < r.left + r.width / 2 ? over : over.nextSibling);
		});
	}

	// Cores e tamanhos criados aqui ganham um "token" (n1, n2…) que a tabela de opções usa para apontar para eles.
	let newTok = 0;
	const addColor = $('[data-add-color]');
	if (addColor) {
		addColor.addEventListener('click', () => {
			const nameI = $('[data-new-color-name]');
			const hexI = $('[data-new-color-hex]');
			const name = nameI.value.trim().replace(/\|/g, ' ');
			if (!name) return nameI.focus();
			const tok = 'n' + ++newTok;
			const lab = document.createElement('label');
			lab.className = 'lorie-swatch';
			lab.innerHTML = `<input type="checkbox" name="new_colors[${tok}]" data-tok="${tok}" checked><i></i><span></span>`;
			lab.querySelector('input').value = `${name}|${hexI.value}`;
			lab.querySelector('i').style.background = hexI.value;
			lab.querySelector('span').textContent = name;
			$('[data-lorie-colors]').appendChild(lab);
			nameI.value = '';
			lab.querySelector('input').dispatchEvent(new Event('change', { bubbles: true }));
		});
	}
	const addSize = $('[data-add-size]');
	if (addSize) {
		addSize.addEventListener('click', () => {
			const i = $('[data-new-size-name]');
			const name = i.value.trim();
			if (!name) return i.focus();
			const tok = 'n' + ++newTok;
			const lab = document.createElement('label');
			lab.innerHTML = `<input type="checkbox" name="new_sizes[${tok}]" data-tok="${tok}" checked><span></span>`;
			lab.querySelector('input').value = name;
			lab.querySelector('span').textContent = name;
			$('[data-lorie-sizes]').appendChild(lab);
			i.value = '';
			lab.querySelector('input').dispatchEvent(new Event('change', { bubbles: true }));
		});
	}
	const addCat = $('[data-add-cat]');
	if (addCat) {
		addCat.addEventListener('click', () => {
			const i = $('[data-new-cat-name]');
			const name = i.value.trim();
			if (!name) return i.focus();
			const lab = document.createElement('label');
			lab.className = 'lorie-radio';
			lab.innerHTML = `<input type="radio" name="category" checked> <span></span>`;
			lab.querySelector('input').value = 'new:' + name;
			lab.querySelector('span').textContent = name;
			$('[data-lorie-cats]').appendChild(lab);
			i.value = '';
		});
	}
	// Enter nos campos de "adicionar" não deve enviar o formulário inteiro.
	$$('.lorie-addrow input').forEach((inp) => {
		inp.addEventListener('keydown', (e) => {
			if (e.key !== 'Enter') return;
			e.preventDefault();
			const btn = inp.closest('.lorie-addrow').querySelector('button');
			if (btn) btn.click();
		});
	});

	/* Opções da peça: uma linha por combinação de cor e tamanho, e a foto de cada cor. */
	const optCard = $('[data-lorie-options]');
	if (optCard) {
		const parse = (v) => { try { return JSON.parse(v || '{}') || {}; } catch (e) { return {}; } };
		const state = parse(optCard.dataset.state);
		const colorImg = parse(optCard.dataset.colorImg);
		const rows = $('[data-opt-rows]', optCard);
		const photosWrap = $('[data-color-photos-wrap]', optCard);
		const photos = $('[data-color-photos]', optCard);
		const stockGeneral = $('[data-stock-general]');
		const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
		const picked = (sel) => $$(sel + ' input:checked').map((i) => {
			const lab = i.closest('label');
			const dot = lab.querySelector('i');
			return { tok: i.dataset.tok, name: lab.querySelector('span').textContent, hex: dot ? dot.style.background : '' };
		}).filter((o) => o.tok);

		// Guarda o que já foi digitado antes de redesenhar a tabela.
		const capture = () => {
			$$('tr[data-key]', rows).forEach((tr) => {
				const f = (n) => tr.querySelector(`[data-f="${n}"]`);
				state[tr.dataset.key] = { price: f('price').value, sale: f('sale').value, stock: f('stock').value, on: f('on').checked ? 1 : 0 };
			});
		};

		const render = () => {
			capture();
			const colors = picked('[data-lorie-colors]');
			const sizes = picked('[data-lorie-sizes]');
			const has = colors.length || sizes.length;
			optCard.hidden = !has;
			if (stockGeneral) stockGeneral.hidden = !!has;
			if (!has) {
				rows.innerHTML = '';
				photos.innerHTML = '';
				return;
			}
			const price = ($('#p_price') || {}).value || '';
			const sale = ($('#p_sale') || {}).value || '';
			let html = '';
			(colors.length ? colors : [null]).forEach((c) => {
				(sizes.length ? sizes : [null]).forEach((z) => {
					const key = (c ? c.tok : '') + '|' + (z ? z.tok : '');
					const st = state[key] || { price: '', sale: '', stock: '', on: 1 };
					const name = `opt[${key}]`;
					html += `<tr data-key="${key}" class="${st.on ? '' : 'is-off'}">
						<th>${c ? `<i style="background:${esc(c.hex)}"></i>` : ''}${esc([c && c.name, z && z.name].filter(Boolean).join(' · '))}</th>
						<td><input type="text" inputmode="decimal" data-money data-f="price" name="${name}[price]" value="${esc(st.price)}" placeholder="${esc(price)}" aria-label="Preço"></td>
						<td><input type="text" inputmode="decimal" data-money data-f="sale" name="${name}[sale]" value="${esc(st.sale)}" placeholder="${esc(st.price ? '—' : sale || '—')}" data-ph="${esc(sale || '—')}" aria-label="Promoção"></td>
						<td><input type="number" min="0" data-f="stock" name="${name}[stock]" value="${esc(st.stock)}" placeholder="sob encomenda" aria-label="Peças prontas"></td>
						<td><label class="lorie-switch"><input type="hidden" name="${name}[on]" value="0"><input type="checkbox" data-f="on" name="${name}[on]" value="1" ${st.on ? 'checked' : ''} aria-label="Vender esta opção"><span></span></label></td>
					</tr>`;
				});
			});
			rows.innerHTML = html;

			// Foto de cada cor: escolhida entre as fotos já enviadas para a peça.
			const imgs = gallery ? $$('.lorie-gallery__item', gallery).map((f) => ({ id: f.querySelector('input').value, src: f.querySelector('img').src })) : [];
			photosWrap.hidden = !(colors.length && imgs.length);
			photos.innerHTML = photosWrap.hidden ? '' : colors.map((c) => {
				const cur = imgs.some((im) => String(im.id) === String(colorImg[c.tok])) ? String(colorImg[c.tok]) : '';
				return `<div class="lorie-colorphoto" data-tok="${c.tok}">
					<span class="lorie-colorphoto__name"><i style="background:${esc(c.hex)}"></i>${esc(c.name)}</span>
					<input type="hidden" name="color_img[${c.tok}]" value="${cur}">
					<span class="lorie-colorphoto__list">${imgs.map((im) => `<button type="button" data-img="${im.id}" class="${String(im.id) === cur ? 'is-on' : ''}" aria-pressed="${String(im.id) === cur}" title="Usar esta foto para ${esc(c.name)}"><img src="${esc(im.src)}" alt=""></button>`).join('')}</span>
				</div>`;
			}).join('');
		};

		photos.addEventListener('click', (e) => {
			const b = e.target.closest('button[data-img]');
			if (!b) return;
			const row = b.closest('.lorie-colorphoto');
			const on = !b.classList.contains('is-on');
			$$('button', row).forEach((x) => { x.classList.remove('is-on'); x.setAttribute('aria-pressed', 'false'); });
			b.classList.toggle('is-on', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			colorImg[row.dataset.tok] = on ? b.dataset.img : '';
			row.querySelector('input').value = on ? b.dataset.img : '';
		});
		rows.addEventListener('change', (e) => {
			if (e.target.matches('[data-f="on"]')) e.target.closest('tr').classList.toggle('is-off', !e.target.checked);
		});
		// Opção com preço próprio não herda a promoção geral: o campo ao lado deixa de sugerir o valor.
		rows.addEventListener('input', (e) => {
			if (!e.target.matches('[data-f="price"]')) return;
			const s = e.target.closest('tr').querySelector('[data-f="sale"]');
			s.placeholder = e.target.value.trim() ? '—' : s.dataset.ph;
		});
		$('[data-fill-apply]', optCard).addEventListener('click', () => {
			const v = $('[data-fill-stock]', optCard).value;
			$$('[data-f="stock"]', rows).forEach((i) => { i.value = v; });
		});
		['[data-lorie-colors]', '[data-lorie-sizes]'].forEach((sel) => {
			const el = $(sel);
			if (el) el.addEventListener('change', render);
		});
		['#p_price', '#p_sale'].forEach((sel) => {
			const el = $(sel);
			if (el) el.addEventListener('blur', () => setTimeout(render, 0));
		});
		if (gallery) new MutationObserver(render).observe(gallery, { childList: true });
		render();
	}

	// Valores em reais: ao sair do campo, vira "189,90".
	document.addEventListener('focusout', (e) => {
		const inp = e.target;
		if (!inp.matches || !inp.matches('.lorie-field--money input, [data-money]')) return;
		let v = inp.value.replace(/[^\d,\.]/g, '');
		if (!v) return;
		if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.');
		const n = parseFloat(v);
		if (!isNaN(n)) inp.value = n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	});

	/* ------------------------------------------------------------ Encomendas / Envios */
	document.addEventListener('click', (e) => {
		const mv = e.target.closest('[data-move]');
		if (!mv) return;
		const card = mv.closest('[data-order]');
		const data = { order_id: card.dataset.order, to: mv.dataset.move };
		if (mv.hasAttribute('data-with-tracking')) {
			const t = card.querySelector('[data-tracking]');
			data.tracking = t ? t.value.trim() : '';
		}
		mv.disabled = true;
		card.classList.add('is-moving');
		post('lorie_order_status', data).then((r) => {
			toast(r.data && r.data.message ? r.data.message : 'Erro', r.success ? 'ok' : 'error');
			refreshRoot();
		});
	});

	document.addEventListener('change', (e) => {
		const cb = e.target.closest('[data-item-done]');
		if (!cb) return;
		cb.closest('li').classList.toggle('is-done', cb.checked);
		post('lorie_item_done', { item_id: cb.dataset.itemDone, done: cb.checked ? 1 : '' }).then(() => refreshRoot());
	});

	// Pix direto: "Recebi o Pix" / "Não recebi, cancelar"
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-pix-do]');
		if (!b || b.disabled) return;
		if (!window.confirm(b.dataset.ask)) return;
		const row = b.closest('[data-order]');
		$$('button', row).forEach((x) => { x.disabled = true; }); // trava contra clique duplo
		post('lorie_pix_action', { order_id: row.dataset.order, do: b.dataset.pixDo })
			.then((r) => {
				toast(r.data && r.data.message ? r.data.message : 'Erro inesperado.', r.success ? 'ok' : 'error');
				refreshRoot();
			})
			.catch(() => {
				toast('Sem conexão. Tente de novo.', 'error');
				refreshRoot();
			});
	});

	// Modais (<dialog>)
	document.addEventListener('click', (e) => {
		if (e.target.closest('[data-close]')) e.target.closest('dialog').close();
	});

	// Reembolso
	const rModal = $('#lorie-refund-modal');
	let rOrder = null;
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-refund]');
		if (!b || !rModal) return;
		rOrder = b.closest('[data-order]').dataset.order;
		$('[data-r-num]', rModal).textContent = '#' + b.dataset.num;
		$('[data-r-total]', rModal).textContent = b.dataset.total;
		$('[data-r-method]', rModal).textContent = b.dataset.method || '—';
		// Pix direto: a devolução é feita pela artesã no banco; o aviso troca.
		const manual = (b.dataset.method || '') === 'Pix direto';
		const note = $('[data-r-note]', rModal);
		const warn = $('[data-r-manual]', rModal);
		if (note) note.hidden = manual;
		if (warn) warn.hidden = !manual;
		$('[data-r-confirm]', rModal).checked = false;
		$('[data-r-go]', rModal).disabled = true;
		$('[data-r-msg]', rModal).textContent = '';
		rModal.showModal();
	});
	if (rModal) {
		$('[data-r-confirm]', rModal).addEventListener('change', (e) => ($('[data-r-go]', rModal).disabled = !e.target.checked));
		$('[data-r-go]', rModal).addEventListener('click', (e) => {
			const btn = e.currentTarget;
			btn.disabled = true; // trava contra clique duplo
			btn.textContent = 'Processando…';
			post('lorie_refund', { order_id: rOrder, reason: $('#lorie-refund-reason').value, confirm: 1 }).then((r) => {
				btn.textContent = 'Reembolsar';
				const msg = r.data && r.data.message ? r.data.message : 'Erro inesperado.';
				$('[data-r-msg]', rModal).textContent = msg;
				toast(msg, r.success ? 'ok' : 'error');
				if (r.success) {
					setTimeout(() => rModal.close(), 900);
					refreshRoot();
				} else {
					btn.disabled = false;
				}
			});
		});
	}

	/* ------------------------------------------------------------ Etiqueta (PNG 10×15 cm a 300 dpi) */
	const lModal = $('#lorie-label-modal');
	const logo = new Image();
	logo.src = A.logo;

	function wrap(ctx, text, x, y, maxW, lh) {
		const words = String(text || '').split(/\s+/);
		let line = '';
		for (const w of words) {
			const test = line ? line + ' ' + w : w;
			if (ctx.measureText(test).width > maxW && line) {
				ctx.fillText(line, x, y);
				line = w;
				y += lh;
			} else line = test;
		}
		if (line) ctx.fillText(line, x, y);
		return y + lh;
	}

	function roundRect(ctx, x, y, w, h, r) {
		ctx.beginPath();
		ctx.moveTo(x + r, y);
		ctx.arcTo(x + w, y, x + w, y + h, r);
		ctx.arcTo(x + w, y + h, x, y + h, r);
		ctx.arcTo(x, y + h, x, y, r);
		ctx.arcTo(x, y, x + w, y, r);
		ctx.closePath();
	}

	async function drawLabel(d) {
		const cv = $('#lorie-label-canvas');
		const ctx = cv.getContext('2d');
		const W = cv.width, H = cv.height;
		const gold = '#A87A2E', ink = '#2B201A', muted = '#7A6A5E';
		try { await document.fonts.ready; } catch (e) {}
		if (!logo.complete) await new Promise((r) => { logo.onload = r; logo.onerror = r; });
		const serif = '"Cormorant Garamond", Georgia, serif';
		const sans = 'Jost, "Segoe UI", Arial, sans-serif';

		ctx.fillStyle = '#fff';
		ctx.fillRect(0, 0, W, H);
		ctx.setLineDash([18, 14]);
		ctx.strokeStyle = '#cbb796';
		ctx.lineWidth = 5;
		roundRect(ctx, 28, 28, W - 56, H - 56, 36);
		ctx.stroke();
		ctx.setLineDash([]);

		// Cabeçalho com o logo
		if (logo.naturalWidth) ctx.drawImage(logo, 70, 66, 250, 250);
		ctx.fillStyle = gold;
		ctx.font = `600 34px ${sans}`;
		ctx.textAlign = 'right';
		ctx.fillText('PEDIDO', W - 74, 120);
		ctx.font = `600 96px ${serif}`;
		ctx.fillText('#' + d.order, W - 74, 210);
		ctx.fillStyle = muted;
		ctx.font = `400 34px ${sans}`;
		ctx.fillText(d.date + '  ·  ' + d.items, W - 74, 268);
		ctx.textAlign = 'left';

		// Destinatário
		const bx = 70, by = 360, bw = W - 140, bh = 760;
		ctx.fillStyle = '#FBF6EF';
		roundRect(ctx, bx, by, bw, bh, 28);
		ctx.fill();
		ctx.fillStyle = gold;
		ctx.font = `600 34px ${sans}`;
		ctx.fillText('DESTINATÁRIO', bx + 46, by + 74);
		ctx.fillStyle = ink;
		ctx.font = `600 70px ${sans}`;
		let y = wrap(ctx, d.name, bx + 46, by + 160, bw - 92, 78);
		ctx.font = `400 48px ${sans}`;
		y = wrap(ctx, d.street, bx + 46, y + 10, bw - 92, 60);
		if (d.comp) y = wrap(ctx, d.comp, bx + 46, y, bw - 92, 60);
		y = wrap(ctx, d.district, bx + 46, y, bw - 92, 60);
		y = wrap(ctx, `${d.city} — ${d.state}`, bx + 46, y, bw - 92, 60);
		ctx.font = `600 104px ${sans}`;
		ctx.fillText('CEP ' + d.cep, bx + 46, by + bh - 70);
		if (d.phone) {
			ctx.font = `400 36px ${sans}`;
			ctx.fillStyle = muted;
			ctx.fillText('Tel.: ' + d.phone, bx + 46, by + bh - 190);
		}

		// Remetente
		const s = A.sender || {};
		let ry = by + bh + 90;
		ctx.fillStyle = gold;
		ctx.font = `600 30px ${sans}`;
		ctx.fillText('REMETENTE', bx + 10, ry);
		ctx.fillStyle = ink;
		ctx.font = `500 40px ${sans}`;
		ry = wrap(ctx, s.name, bx + 10, ry + 56, 720, 50);
		ctx.font = `400 34px ${sans}`;
		ry = wrap(ctx, s.street + (s.district ? ' — ' + s.district : ''), bx + 10, ry, 720, 44);
		ry = wrap(ctx, `${s.city} — ${s.state}`, bx + 10, ry, 720, 44);
		ctx.font = `600 38px ${sans}`;
		ry = wrap(ctx, 'CEP ' + s.cep, bx + 10, ry, 720, 44);
		if (s.phone) {
			ctx.font = `400 32px ${sans}`;
			wrap(ctx, 'Tel.: ' + s.phone, bx + 10, ry, 720, 44);
		}

		// QR code com o número do pedido (e rastreio, se houver)
		if (window.qrcode) {
			const qr = window.qrcode(0, 'M');
			qr.addData(`${A.store} pedido #${d.order}` + (d.tracking ? ` rastreio ${d.tracking}` : ''));
			qr.make();
			const n = qr.getModuleCount(), size = 250, cell = size / n;
			const qx = W - 70 - size, qy = by + bh + 50;
			ctx.fillStyle = ink;
			for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (qr.isDark(r, c)) ctx.fillRect(qx + c * cell, qy + r * cell, Math.ceil(cell), Math.ceil(cell));
			if (d.tracking) {
				ctx.font = `600 30px ${sans}`;
				ctx.textAlign = 'center';
				ctx.fillText(d.tracking, qx + size / 2, qy + size + 44);
				ctx.textAlign = 'left';
			}
		}

		// Rodapé
		ctx.strokeStyle = '#e6d8c2';
		ctx.lineWidth = 3;
		ctx.beginPath();
		ctx.moveTo(70, H - 150);
		ctx.lineTo(W - 70, H - 150);
		ctx.stroke();
		ctx.fillStyle = gold;
		ctx.textAlign = 'center';
		ctx.font = `italic 500 46px ${serif}`;
		ctx.fillText((A.tagline || 'De uma geração para outra.') + '  ♥', W / 2, H - 88);
		ctx.textAlign = 'left';
		return cv.toDataURL('image/png');
	}

	document.addEventListener('click', async (e) => {
		const b = e.target.closest('[data-make-label]');
		if (!b || !lModal) return;
		const card = b.closest('[data-label]');
		const d = JSON.parse(card.dataset.label);
		const url = await drawLabel(d);
		const dl = $('[data-label-download]', lModal);
		dl.href = url;
		dl.download = `etiqueta-pedido-${d.order}.png`;
		lModal.showModal();
	});
	if (lModal) {
		$('[data-label-print]', lModal).addEventListener('click', () => {
			const url = $('#lorie-label-canvas').toDataURL('image/png');
			const w = window.open('', '_blank');
			if (!w) return toast('Permita pop-ups para imprimir.', 'error');
			w.document.write(`<html><head><title>Etiqueta</title><style>@page{size:100mm 150mm;margin:0}body{margin:0}img{width:100mm;height:150mm;display:block}</style></head><body><img src="${url}" onload="setTimeout(()=>{print();},150)"></body></html>`);
			w.document.close();
		});
	}
})();
