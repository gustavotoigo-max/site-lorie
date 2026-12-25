// Copia o tema e o plugin deste repositório para o site de testes do Local, para ver
// as mudanças na hora (sem gerar .zip nem enviar pelo painel do WordPress).
//
// Como rodar (na pasta do repositório):
//   node scripts/sincronizar-local.mjs
//   node scripts/sincronizar-local.mjs "C:/outro/site/app/public"   (se o site estiver em outra pasta)
//
// O que faz: roda o build (scripts/build.mjs) e deixa as pastas
//   wp-content/themes/lorie  e  wp-content/plugins/lorie-core
// do site iguais às do repositório. Não toca em mais nada (banco, fotos enviadas, outros plugins).

import { spawnSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, readdirSync, rmSync, statSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const site = resolve(process.argv[2] || join(homedir(), 'Local Sites', 'lorie', 'app', 'public'));
const pairs = [
	['wp-content/themes/lorie', 'wp-content/themes/lorie'],
	['wp-content/plugins/lorie-core', 'wp-content/plugins/lorie-core'],
];

if (!existsSync(join(site, 'wp-content', 'themes'))) {
	console.error(`Não encontrei um WordPress em: ${site}`);
	process.exit(1);
}

const b = spawnSync(process.execPath, [join(root, 'scripts', 'build.mjs')], { stdio: 'inherit' });
if (b.status !== 0) process.exit(b.status || 1);

/** Lista os arquivos de uma pasta (caminhos relativos). */
function walk(dir, base = dir, out = []) {
	for (const name of readdirSync(dir)) {
		const full = join(dir, name);
		if (statSync(full).isDirectory()) walk(full, base, out);
		else out.push(full.slice(base.length + 1));
	}
	return out;
}

for (const [from, to] of pairs) {
	const src = join(root, from);
	const dest = join(site, to);
	// Trava de segurança: só mexe nas duas pastas da Lorié.
	if (!/[\\/]wp-content[\\/](themes[\\/]lorie|plugins[\\/]lorie-core)$/.test(dest)) throw new Error('Destino inesperado: ' + dest);
	mkdirSync(dest, { recursive: true });
	const wanted = new Set(walk(src));
	let removed = 0;
	for (const rel of walk(dest)) {
		if (!wanted.has(rel)) { rmSync(join(dest, rel)); removed++; }
	}
	cpSync(src, dest, { recursive: true, force: true });
	console.log(`${to}: ${wanted.size} arquivos copiados, ${removed} antigos removidos`);
}
console.log(`Pronto. Atualize a página do site (${site}).`);
