#!/usr/bin/env bash
# Roda o WP-CLI no site de testes do Local (Windows), usando o PHP que vem com o Local.
# O site precisa estar ligado no Local (botão "Start site").
#
# Como rodar (no Git Bash, na pasta do repositório):
#   bash scripts/wp-local.sh plugin list
#   bash scripts/wp-local.sh lorie setup
#   bash scripts/wp-local.sh media regenerate --yes
set -euo pipefail

SITE="${LORIE_LOCAL_SITE:-$HOME/Local Sites/lorie/app/public}"
PHP="$(ls -d "$HOME"/AppData/Roaming/Local/lightning-services/php-*/bin/win64/php.exe 2>/dev/null | sort | tail -n 1)"
WPCLI="$HOME/AppData/Local/Programs/Local/resources/extraResources/bin/wp-cli/wp-cli.phar"
# O php.ini do site (com a porta do banco) fica na pasta "run" do Local; pega o mais recente.
INI="$(ls -t "$HOME"/AppData/Roaming/Local/run/*/conf/php/php.ini 2>/dev/null | head -n 1)"

if [ ! -f "$PHP" ] || [ ! -f "$WPCLI" ] || [ ! -f "$INI" ]; then
	echo "Não encontrei o PHP/WP-CLI do Local. O Local está instalado e o site ligado?" >&2
	exit 1
fi
exec "$PHP" -c "$INI" "$WPCLI" --path="$SITE" "$@" 2> >(grep -v "php_imagick" >&2)
