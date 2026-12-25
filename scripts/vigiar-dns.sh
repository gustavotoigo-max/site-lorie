#!/usr/bin/env bash
# Fica consultando o Registro.br até o domínio passar a usar os servidores DNS da hospedagem.
# Serve para a espera depois de trocar o DNS (o Registro.br segura a troca por algumas horas quando
# o domínio sai do DNS dele). Quando a troca aparece, mostra também se o endereço já abre e termina.
#
# Como rodar (no Git Bash, na pasta do repositório):
#   bash scripts/vigiar-dns.sh                 consulta a cada 5 minutos, por até 8 horas
#   bash scripts/vigiar-dns.sh --uma-vez       consulta uma vez e mostra a situação
#   bash scripts/vigiar-dns.sh outrodominio.com.br hostgator.com.br
#
# Termina com 0 quando os servidores da hospedagem entraram; com 2 se o prazo acabou sem a troca
# (nesse caso, abra o registro.br e confira a seção DNS do domínio: pode ser preciso salvar de novo).
set -uo pipefail

UMA_VEZ=0
if [ "${1:-}" = "--uma-vez" ]; then
	UMA_VEZ=1
	shift
fi
DOMINIO="${1:-useelorie.com.br}"
ESPERADO="${2:-hostgator.com.br}"
INTERVALO="${VIGIA_INTERVALO:-300}"   # segundos entre consultas
LIMITE="${VIGIA_LIMITE:-28800}"       # segundos no total (8 horas)

# Pergunta direto ao servidor do Registro.br que responde pelos domínios .br: é onde a troca aparece primeiro.
servidores() {
	nslookup -type=NS "$DOMINIO" a.dns.br 2>/dev/null | tr -d '\r' | grep -i "nameserver" | sed 's/.*= *//' | sort | tr '\n' ' '
}

situacao_do_site() {
	local ip codigo
	ip="$(nslookup "$DOMINIO" 8.8.8.8 2>/dev/null | tr -d '\r' | grep -oE '([0-9]{1,3}\.){3}[0-9]{1,3}' | grep -v '^8\.8\.8\.8$' | tail -n 1)"
	codigo="$(curl -s -o /dev/null -m 15 -w '%{http_code}' "https://$DOMINIO/" 2>/dev/null)"
	echo "Endereço na internet: ${ip:-ainda não resolve} | https://$DOMINIO responde: ${codigo:-000} (000 = ainda não abre ou sem cadeado)"
}

inicio="$(date +%s)"
while true; do
	atual="$(servidores)"
	hora="$(date '+%d/%m %H:%M')"
	if echo "$atual" | grep -qi "$ESPERADO"; then
		echo "[$hora] PRONTO: o Registro.br já aponta $DOMINIO para: $atual"
		situacao_do_site
		exit 0
	fi
	echo "[$hora] Ainda não: o Registro.br aponta para: ${atual:-(sem resposta)}"
	if [ "$UMA_VEZ" = "1" ]; then
		situacao_do_site
		exit 1
	fi
	if [ $(( $(date +%s) - inicio )) -ge "$LIMITE" ]; then
		echo "Prazo de espera encerrado sem a troca. Abra o registro.br e confira a seção DNS do domínio."
		exit 2
	fi
	sleep "$INTERVALO"
done
