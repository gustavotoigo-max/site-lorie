#!/usr/bin/env bash
# Faz uma cópia de segurança do site de testes do Local: o banco de dados inteiro (produtos, pedidos,
# configurações) e a pasta de fotos enviadas. Serve para voltar atrás antes de uma mudança grande
# (publicar na hospedagem, limpar peças de exemplo) e como reserva das fotos e do cadastro.
#
# Como rodar (no Git Bash, na pasta do repositório, com o site ligado no Local):
#   bash scripts/copia-de-seguranca.sh
#   bash scripts/copia-de-seguranca.sh "C:/outra/pasta"
#
# A cópia fica FORA do repositório (por padrão em ../copias/AAAA-MM-DD-HHMM), porque o banco tem dados
# de clientes e não pode ir para o GitHub.
# Para voltar o banco:  bash scripts/wp-local.sh db import "C:/caminho/banco.sql"
set -euo pipefail

AQUI="$(cd "$(dirname "$0")/.." && pwd -W)"
SITE="${LORIE_LOCAL_SITE:-$HOME/Local Sites/lorie/app/public}"
DESTINO="${1:-$AQUI/../copias}/$(date +%Y-%m-%d-%H%M)"
MYSQLDUMP="$(ls -d "$HOME"/AppData/Roaming/Local/lightning-services/mysql-*/bin/win64/bin/mysqldump.exe 2>/dev/null | sort | tail -n 1)"

mkdir -p "$DESTINO"
if [ -n "$MYSQLDUMP" ]; then
	export PATH="$(dirname "$MYSQLDUMP"):$PATH"
fi
# O mysqldump não lê o php.ini do Local: sem a porta certa ele bateria em outro MySQL da máquina.
INI="$(ls -t "$HOME"/AppData/Roaming/Local/run/*/conf/php/php.ini 2>/dev/null | head -n 1)"
PORTA="$(grep -m 1 '^mysqli.default_port' "$INI" | tr -dc '0-9')"
bash "$AQUI/scripts/wp-local.sh" db export "$DESTINO/banco.sql" --add-drop-table --host=127.0.0.1 --port="$PORTA"
( cd "$SITE/wp-content" && tar --force-local -czf "$DESTINO/fotos-enviadas.tar.gz" uploads )

echo "Cópia de segurança pronta em: $DESTINO"
ls -lh "$DESTINO"
