#!/usr/bin/env python3
"""Gera os pacotes instaláveis pelo painel do WordPress (Plugins/Temas > Enviar).

Como rodar (na pasta do repositório):
    python scripts/gerar-zips.py

O que faz: roda o build (scripts/build.mjs, precisa do Node e de "npm install" feito uma vez)
e grava instalar/lorie-core.zip e instalar/lorie-tema.zip.
"""
import shutil
import subprocess
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PACOTES = {
    "lorie-core.zip": ROOT / "wp-content" / "plugins" / "lorie-core",
    "lorie-tema.zip": ROOT / "wp-content" / "themes" / "lorie",
}
IGNORAR = {".DS_Store", "Thumbs.db"}


def main() -> int:
    node = shutil.which("node")
    if not node or not (ROOT / "node_modules").is_dir():
        print("Falta o Node ou o 'npm install'. O build é obrigatório para gerar os pacotes.")
        return 1
    if subprocess.run([node, str(ROOT / "scripts" / "build.mjs")], cwd=ROOT).returncode != 0:
        return 1

    destino = ROOT / "instalar"
    destino.mkdir(exist_ok=True)
    for nome, pasta in PACOTES.items():
        arquivo = destino / nome
        with zipfile.ZipFile(arquivo, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
            for f in sorted(pasta.rglob("*")):
                if f.is_file() and f.name not in IGNORAR:
                    # Dentro do zip o caminho começa pela pasta (lorie/... ou lorie-core/...).
                    z.write(f, f.relative_to(pasta.parent).as_posix())
        print(f"{arquivo.relative_to(ROOT).as_posix()}  {arquivo.stat().st_size / 1024 / 1024:.2f} MB")
    return 0


if __name__ == "__main__":
    sys.exit(main())
