/*
 * Mede o alinhamento de campos, botões e ícones de uma página e devolve a lista do que está torto.
 *
 * O que procura:
 *   linha     campos/botões lado a lado com topo, base ou altura diferentes
 *   coluna    campos empilhados com a borda esquerda ou direita desencontrada por poucos pixels
 *   rotulo    rótulo que quebra em duas linhas ao lado de outro que não quebra
 *   marcador  caixa de marcar/opção fora da linha do texto dela
 *   icone     ícone fora do centro de um botão só de ícone
 *   sobra     campo, botão ou cartão que vaza para fora da página ou do cartão em que está
 *   grade     cartões da mesma vitrine com larguras diferentes, ou estreitos demais
 *
 * Como usar: scripts/telas-de-conferencia.php copia este arquivo para o site de testes do Local.
 * Depois, no console do navegador (ou pela ferramenta de navegador do Claude), numa página do site:
 *   await import('/lorie-conferencia/medir-alinhamento.js');
 *   await lorieMedirPaginas(['/', '/catalogo/'], [1280, 375]);   // abre cada página nas larguras dadas
 *   lorieMedir(window);                                          // ou mede só a página aberta
 */
(function () {
	const TOL = 1.01;

	function measure(win) {
		const doc = win.document;
		const out = [];
		const seen = new Set();
		const docW = doc.documentElement.clientWidth;
		const add = (t, what, d) => {
			const k = t + '|' + what;
			if (!seen.has(k)) { seen.add(k); out.push({ t, what, d }); }
		};
		const rect = (el) => el.getBoundingClientRect();
		const shown = (el) => {
			const r = rect(el);
			if (r.width < 3 || r.height < 3 || r.right < 0 || r.left > docW) return false;
			for (let e = el; e && e.nodeType === 1; e = e.parentElement) {
				const cs = win.getComputedStyle(e);
				if (cs.display === 'none' || cs.visibility === 'hidden' || +cs.opacity < 0.05) return false;
			}
			return true;
		};
		const name = (el) => {
			let n = el.tagName.toLowerCase();
			const lab = el.id && doc.querySelector('label[for="' + el.id + '"]');
			const txt = (lab ? lab.textContent : el.getAttribute('aria-label') || el.getAttribute('placeholder') || el.getAttribute('name') || el.value || el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 28);
			const cls = (el.className && el.className.toString().split(' ')[0]) || '';
			return n + (cls ? '.' + cls : '') + (txt ? ' "' + txt + '"' : '');
		};
		const scopeOf = (el) => el.closest('form, fieldset, .lorie-card, section, tr, li, .cookie, header, footer') || doc.body;
		const r1 = (n) => Math.round(n * 10) / 10;

		const fields = [...doc.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]):not([type=range]):not([type=color]):not([type=submit]):not([type=button]), select, textarea')].filter(shown);
		const buttons = [...doc.querySelectorAll('button, input[type=submit], input[type=button], a.btn, a.button, a.lorie-btn, .lorie-btn')].filter(shown);

		// linha: vizinhos lado a lado
		// Ficam de fora: o que flutua sobre outra coisa (ex.: o "x" em cima de uma foto) e botões com cara de link.
		const plain = (el) => {
			const cs = win.getComputedStyle(el);
			if (cs.position === 'absolute' || cs.position === 'fixed') return true;
			return !fields.includes(el) && parseFloat(cs.borderTopWidth) === 0 && /rgba\(0, 0, 0, 0\)|transparent/.test(cs.backgroundColor) && cs.backgroundImage === 'none';
		};
		const all = [...new Set([...fields, ...buttons])].filter((el) => !plain(el)).map((el) => ({ el, r: rect(el), sc: scopeOf(el), field: fields.includes(el) }));
		all.forEach((a) => {
			let best = null;
			all.forEach((b) => {
				if (a === b || a.sc !== b.sc || b.r.left < a.r.right - 1) return;
				const ov = Math.min(a.r.bottom, b.r.bottom) - Math.max(a.r.top, b.r.top);
				if (ov < 0.5 * Math.min(a.r.height, b.r.height)) return;
				const gap = b.r.left - a.r.right;
				if (gap > 48) return;
				if (!best || gap < best.gap) best = { b, gap };
			});
			if (!best) return;
			const b = best.b;
			if (a.el.tagName === 'TEXTAREA' || b.el.tagName === 'TEXTAREA') return;
			if (a.el.contains(b.el) || b.el.contains(a.el)) return;
			const dt = b.r.top - a.r.top, db = b.r.bottom - a.r.bottom;
			if (Math.abs(dt) > TOL || Math.abs(db) > TOL) {
				add('linha', name(a.el) + '  |  ' + name(b.el), { topo: r1(dt), base: r1(db), alturas: [r1(a.r.height), r1(b.r.height)] });
			}
		});

		// coluna: campos empilhados no mesmo bloco
		const byScope = new Map();
		fields.forEach((el) => { const s = scopeOf(el); if (!byScope.has(s)) byScope.set(s, []); byScope.get(s).push(el); });
		byScope.forEach((list) => {
			const rs = list.map((el) => ({ el, r: rect(el) })).sort((x, y) => x.r.top - y.r.top);
			for (let i = 1; i < rs.length; i++) {
				const a = rs[i - 1], b = rs[i];
				if (b.r.top < a.r.bottom - 1) continue;
				const dl = Math.abs(a.r.left - b.r.left), dr = Math.abs(a.r.right - b.r.right);
				if (dl > TOL && dl <= 12) add('coluna', name(a.el) + '  /  ' + name(b.el), { esquerda: r1(b.r.left - a.r.left) });
				if (dl <= TOL && dr > TOL && dr <= 12) add('coluna', name(a.el) + '  /  ' + name(b.el), { direita: r1(b.r.right - a.r.right) });
			}
			const hs = rs.filter((x) => x.el.tagName !== 'TEXTAREA').map((x) => r1(x.r.height));
			const uniq = [...new Set(hs)];
			if (uniq.length > 1 && Math.max(...uniq) - Math.min(...uniq) <= 8 && Math.max(...uniq) - Math.min(...uniq) > TOL) {
				add('linha', 'alturas diferentes em ' + name(list[0]), { alturas: uniq });
			}
		});

		// rotulo: quebra de linha desigual entre rótulos vizinhos
		const labels = fields.map((el) => el.id && doc.querySelector('label[for="' + el.id + '"]')).filter((l) => l && shown(l));
		labels.forEach((a) => {
			const ra = rect(a);
			labels.forEach((b) => {
				if (a === b || scopeOf(a) !== scopeOf(b)) return;
				const rb = rect(b);
				if (Math.abs(ra.top - rb.top) > 3 || rb.left <= ra.left) return;
				if (Math.abs(ra.height - rb.height) > 6) add('rotulo', name(a) + '  |  ' + name(b), { alturas: [r1(ra.height), r1(rb.height)] });
			});
		});

		// marcador: caixa de marcar / opção em relação à primeira linha do texto
		[...doc.querySelectorAll('input[type=checkbox], input[type=radio]')].filter(shown).forEach((el) => {
			const lab = el.closest('label') || (el.id && doc.querySelector('label[for="' + el.id + '"]'));
			if (!lab || !shown(lab)) return;
			const walker = doc.createTreeWalker(lab, 4);
			let node, line = null;
			while ((node = walker.nextNode())) {
				if (!node.textContent.trim()) continue;
				const rg = doc.createRange();
				rg.selectNodeContents(node);
				const rr = [...rg.getClientRects()].find((x) => x.width > 2);
				if (rr) { line = rr; break; }
			}
			if (!line) return;
			const r = rect(el);
			const d = (r.top + r.height / 2) - (line.top + line.height / 2);
			if (Math.abs(d) > 2.5 && Math.abs(d) < 30) add('marcador', name(lab), { vertical: r1(d) });
		});

		// marcador: opções do mesmo grupo têm de começar na mesma coluna
		const groups = new Map();
		[...doc.querySelectorAll('input[type=radio]')].filter(shown).forEach((el) => { if (!groups.has(el.name)) groups.set(el.name, []); groups.get(el.name).push(el); });
		groups.forEach((list) => {
			const ls = list.map((el) => r1(rect(el).left));
			if (Math.max(...ls) - Math.min(...ls) > TOL) add('marcador', 'opções em colunas diferentes: ' + name(list[0]), { esquerdas: ls });
		});

		// icone: botão só de ícone
		[...doc.querySelectorAll('a, button')].filter(shown).forEach((el) => {
			const svgs = el.querySelectorAll('svg');
			if (svgs.length !== 1 || !shown(svgs[0])) return;
			const walker = doc.createTreeWalker(el, 4);
			let node, hasText = false;
			while ((node = walker.nextNode())) {
				if (!node.textContent.trim() || svgs[0].contains(node)) continue;
				const p = node.parentElement, pr = rect(p);
				if (shown(p) && pr.width > 3 && win.getComputedStyle(p).position !== 'absolute') { hasText = true; break; }
			}
			if (hasText) return;
			const r = rect(el), s = rect(svgs[0]);
			const ox = (s.left + s.width / 2) - (r.left + r.width / 2), oy = (s.top + s.height / 2) - (r.top + r.height / 2);
			if (Math.abs(ox) > 0.6 || Math.abs(oy) > 0.6) add('icone', name(el), { x: r1(ox), y: r1(oy), tamanho: [r1(r.width), r1(r.height)] });
		});

		// sobra: vaza da página ou do cartão
		if (doc.documentElement.scrollWidth > docW + 1) add('sobra', 'a página rola para o lado', { largura: doc.documentElement.scrollWidth, janela: docW });
		const scrolls = (el) => { for (let e = el.parentElement; e && e !== doc.body; e = e.parentElement) { if (['auto', 'scroll'].includes(win.getComputedStyle(e).overflowX) && e.scrollWidth > e.clientWidth + 1) return true; } return false; };
		[...fields, ...buttons].forEach((el) => {
			if (scrolls(el)) return; // dentro de uma área que rola de propósito (ex.: tabela larga no celular)
			const r = rect(el);
			const box = el.closest('.lorie-card, form, .cookie, td, li');
			if (r.right > docW + 1 && win.getComputedStyle(el).position !== 'fixed') add('sobra', name(el), { passa: r1(r.right - docW) });
			else if (box && shown(box)) {
				const b = rect(box);
				if (r.right > b.right + 1 && !['auto', 'scroll', 'hidden'].includes(win.getComputedStyle(box).overflowX)) add('sobra', name(el) + ' em ' + name(box).slice(0, 30), { passa: r1(r.right - b.right) });
			}
		});

		// grade: cartões da mesma lista
		doc.querySelectorAll('ul.products, .lorie-cols, .lorie-kpis, .lorie-dims').forEach((g) => {
			if (!shown(g)) return;
			const ws = [...g.children].filter(shown).map((c) => r1(rect(c).width));
			if (!ws.length) return;
			if (Math.max(...ws) - Math.min(...ws) > TOL && g.matches('ul.products, .lorie-dims')) add('grade', name(g), { larguras: [...new Set(ws)] });
			if (g.matches('ul.products') && Math.min(...ws) < 130) add('grade', name(g) + ' com cartões estreitos', { largura: Math.min(...ws) });
		});
		return out;
	}

	async function pages(urls, widths, opts) {
		opts = opts || {};
		const res = {};
		for (const u of urls) {
			for (const w of widths) {
				const f = document.createElement('iframe');
				f.style.cssText = 'position:fixed;left:-99999px;top:0;height:900px;border:0;width:' + w + 'px';
				f.src = u;
				document.body.appendChild(f);
				await new Promise((r) => { f.onload = r; });
				await new Promise((r) => setTimeout(r, opts.wait || 1500));
				try {
					if (opts.before) await opts.before(f.contentWindow, u, w);
					const found = measure(f.contentWindow);
					if (found.length || opts.all) res[u.replace(/([?&])lorie_conf=[^&]+/, '$1…') + ' @' + w] = found;
				} catch (e) {
					res[u + ' @' + w] = 'erro: ' + e.message;
				}
				f.remove();
			}
		}
		return res;
	}

	window.lorieMedir = measure;
	window.lorieMedirPaginas = pages;
})();
