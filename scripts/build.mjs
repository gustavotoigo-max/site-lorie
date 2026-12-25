// Gera os arquivos leves que o site realmente carrega:
//   - assets/css/main.min.css e assets/js/main.min.js (versões minificadas do tema)
//   - assets/vendor/swiper-lorie.min.js/.css (Swiper só com os módulos que a loja usa)
//
// Como rodar (na pasta do repositório):
//   npm install        (só na primeira vez)
//   node scripts/build.mjs
//
// Rode sempre depois de mexer em main.css ou main.js. Os scripts gerar-zips.sh e
// sincronizar-local.sh já chamam este arquivo sozinhos.

import { build } from 'esbuild';
import { statSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const theme = resolve(root, 'wp-content/themes/lorie/assets');
const kb = (f) => (statSync(f).size / 1024).toFixed(1) + ' KB';

const jobs = [
	// CSS e JS do tema: só minificação, sem mudar o comportamento.
	{ entryPoints: [resolve(theme, 'css/main.css')], outfile: resolve(theme, 'css/main.min.css'), minify: true },
	{ entryPoints: [resolve(theme, 'js/main.js')], outfile: resolve(theme, 'js/main.min.js'), minify: true, target: 'es2019' },
	// Swiper sob medida (núcleo + setas, paginação, troca automática, efeito fade e miniaturas).
	{
		entryPoints: [resolve(root, 'scripts/swiper-entry.js')],
		outfile: resolve(theme, 'vendor/swiper-lorie.min.js'),
		bundle: true,
		minify: true,
		format: 'iife',
		target: 'es2019',
		legalComments: 'none',
		banner: { js: '/*! Swiper 11.2.10 (núcleo + navigation, pagination, autoplay, effect-fade, thumbs) | MIT License | swiperjs.com */' },
	},
	{
		entryPoints: [resolve(root, 'scripts/swiper-entry.css')],
		outfile: resolve(theme, 'vendor/swiper-lorie.min.css'),
		bundle: true,
		minify: true,
		legalComments: 'none',
		loader: { '.woff': 'dataurl', '.woff2': 'dataurl' },
		banner: { css: '/*! Swiper 11.2.10 | MIT License | swiperjs.com */' },
	},
];

for (const job of jobs) {
	await build({ logLevel: 'warning', ...job });
	const src = job.entryPoints[0];
	console.log(`${src.replace(root, '').replace(/\\/g, '/').slice(1)}  (${kb(src)})  ->  ${job.outfile.replace(root, '').replace(/\\/g, '/').slice(1)}  (${kb(job.outfile)})`);
}
