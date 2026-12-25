"""Trata fotos de produto para a vitrine da Lorié.

O que faz, de ponta a ponta, com cada foto de uma pasta:
  1. recorta a peça do fundo original (mármore, cama, fundo branco, fundo preto...);
  2. limpa a borda do recorte, tirando o resto de cor do fundo antigo;
  3. corrige a cor quando pedido (luz amarelada, foto escura);
  4. monta a peça centralizada em 4:5 (1600 x 2000), no fundo creme da marca, com sombra suave;
  5. salva em JPG leve, pronto para enviar em Lorié > Produtos.

Como rodar (uma vez só, para preparar o ambiente):
  py -3.14 -m venv --system-site-packages .venv
  .venv\\Scripts\\python -m pip install rembg onnxruntime pillow numpy opencv-python

Como rodar (sempre que houver fotos novas):
  .venv\\Scripts\\python -I scripts\\tratar-fotos.py <pasta com as fotos> <pasta de saída> [--ajustes ajustes.json] [--so 03,07]

Ajustes por foto (opcional): arquivo JSON em que a chave é o nome do arquivo original e o valor traz
qualquer um destes campos:
  "nome"      nome do arquivo final da versão de vitrine (sem extensão)
  "vitrine"   false para não gerar a versão recortada em fundo creme
  "ambiente"  nome de arquivo: gera também a versão de ambiente (mantém o cenário, enquadra em 4:5
              e aplica o tom da marca). Aceita "zoom" (1.3 aproxima), "altura" e "lado" (0 a 1, onde a
              peça fica no quadro), "cenario" (0 a 0.3, quanto o cenário é suavizado para o creme) e
              "clarear_ambiente" (1.15 clareia 15%)
  "pular"     true para não tratar (foto repetida, por exemplo)
  "luz"       "fundo" usa o fundo claro da própria foto para tirar o tom amarelado ou azulado
  "clarear"   número; 1 mantém, 1.15 clareia 15%
  "cor"       número; 1 mantém a saturação, 1.1 deixa as cores 10% mais vivas
  "ocupar"    número de 0 a 1; quanto do quadro a peça ocupa (padrão 0.84)
  "esfumar"   número de pixels: esmaece o recorte junto à beirada da foto, quando a peça (plumas,
              franjas) encosta na beirada e ficaria com um corte reto
  "encolher"  número de pixels: recolhe a borda do recorte para tirar um contorno claro ou escuro
  "clarear_borda"  número de 0 a 1: puxa a cor da beirada do recorte para o tom claro da própria peça
              (para peça branca ou clara que ficou com as pontas acinzentadas pelo fundo antigo)
  "tirar_verde"  true: tira o reflexo verde de folhas na peça (não usar em peça verde)
  "fechar"    lista de retângulos [x0, y0, x1, y1]: fecha um pequeno entalhe na beirada da peça, deixado por
              algo que estava na frente dela (uma folha, um fio), completando com a textura vizinha
  "manter"    "maior" fica só com a maior peça recortada (tira objetos soltos ao lado)
  "apagar"    lista de retângulos [x0, y0, x1, y1] em fração da foto (0 a 1) para apagar do recorte
  "apagar_se_claro"  número de 0 a 1: dentro desses retângulos, apaga só o que for mais claro que isso
              (serve para tirar lençol ou parede clara encostados numa peça escura)
"""
import argparse
import json
import sys
from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageOps

LARGURA, ALTURA = 1600, 2000          # 4:5, a proporção de todas as vitrines do tema
OCUPAR = 0.84                          # fração máxima da largura do quadro
OCUPAR_ALTURA = 0.74                   # fração máxima da altura (cabe também no recorte quadrado da espiada rápida)
FUNDO_CENTRO = (249, 243, 234)         # creme claro, no meio
FUNDO_BORDA = (240, 231, 218)          # linho, nos cantos
SOMBRA = (84, 58, 38)                  # marrom quente, o mesmo tom das sombras do site
MODELO = "birefnet-general"
EXTENSOES = (".jpg", ".jpeg", ".png", ".webp")


def abrir(caminho):
    return np.asarray(ImageOps.exif_transpose(Image.open(caminho)).convert("RGB"))


def recortar(rgb, sessao):
    """Máscara da peça (0 a 1) feita pelo modelo de recorte."""
    from rembg import remove

    mascara = remove(Image.fromarray(rgb), session=sessao, only_mask=True, post_process_mask=False)
    return np.asarray(mascara.convert("L")).astype(np.float32) / 255.0


def limpar_mascara(alfa, ajustes, rgb=None):
    """Firma a borda, apaga áreas pedidas e, se pedido, fica só com a maior peça."""
    alfa = np.clip((alfa - 0.06) / 0.88, 0.0, 1.0)
    h, w = alfa.shape
    encolher = float(ajustes.get("encolher", 0))
    if encolher > 0:
        lado = 2 * int(np.ceil(encolher)) + 1
        nucleo = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (lado, lado))
        alfa = np.minimum(alfa, cv2.GaussianBlur(cv2.erode(alfa, nucleo), (0, 0), max(0.6, encolher * 0.6)))
    esfumar = int(ajustes.get("esfumar", 0))
    if esfumar > 0:
        rampa_x = np.clip(np.minimum(np.arange(w), w - 1 - np.arange(w)) / esfumar, 0.0, 1.0)
        rampa_y = np.clip(np.minimum(np.arange(h), h - 1 - np.arange(h)) / esfumar, 0.0, 1.0)
        rampa = np.minimum(rampa_x[None, :], rampa_y[:, None]).astype(np.float32)
        alfa = alfa * (rampa * rampa * (3.0 - 2.0 * rampa))
    limiar = ajustes.get("apagar_se_claro")
    for x0, y0, x1, y1 in ajustes.get("apagar", []):
        area = (slice(int(y0 * h), int(y1 * h)), slice(int(x0 * w), int(x1 * w)))
        if limiar is None or rgb is None:
            alfa[area] = 0.0
        else:
            brilho = cv2.GaussianBlur(rgb.astype(np.float32).mean(axis=2) / 255.0, (0, 0), 2.0)
            fica = np.clip((float(limiar) - brilho[area]) / 0.06 + 0.5, 0.0, 1.0)
            fica = cv2.erode(fica, np.ones((5, 5), np.uint8))      # leva junto a franja clara da borda
            alfa[area] = alfa[area] * cv2.GaussianBlur(fica, (0, 0), 1.2)
    # Tira ciscos soltos do recorte, que deslocariam a peça do centro do quadro.
    total, rotulos, dados, _ = cv2.connectedComponentsWithStats((alfa > 0.25).astype(np.uint8), connectivity=8)
    if total > 2:
        areas = dados[1:, cv2.CC_STAT_AREA]
        pequenos = 1 + np.where(areas < areas.max() * 0.0015)[0]
        if len(pequenos):
            cisco = cv2.dilate(np.isin(rotulos, pequenos).astype(np.uint8), np.ones((9, 9), np.uint8))
            alfa = alfa * (1.0 - cisco)
    if ajustes.get("manter") == "maior":
        total, rotulos, dados, _ = cv2.connectedComponentsWithStats((alfa > 0.5).astype(np.uint8), connectivity=8)
        if total > 2:
            maior = 1 + int(np.argmax(dados[1:, cv2.CC_STAT_AREA]))
            perto = cv2.dilate((rotulos == maior).astype(np.uint8), np.ones((31, 31), np.uint8))
            alfa = alfa * perto
    return alfa


def fechar_entalhes(rgb, alfa, retangulos, folhagem=False):
    """Fecha entalhes pequenos na beirada e completa a cor com a textura vizinha."""
    h, w = alfa.shape
    rgb, alfa = rgb.copy(), alfa.copy()
    lado = max(15, int(w * 0.05)) | 1
    nucleo = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (lado, lado))
    for x0, y0, x1, y1 in retangulos:
        area = (slice(int(y0 * h), int(y1 * h)), slice(int(x0 * w), int(x1 * w)))
        dentro = (alfa[area] > 0.5).astype(np.uint8)
        fechado = cv2.morphologyEx(cv2.copyMakeBorder(dentro, lado, lado, lado, lado, cv2.BORDER_REPLICATE),
                                   cv2.MORPH_CLOSE, nucleo)[lado:-lado, lado:-lado]
        novo = (fechado == 1) & (dentro == 0)
        if folhagem:        # a ponta de folha que ficou por cima da peça também é refeita
            pedaco = rgb[area].astype(np.int16)
            novo |= (fechado == 1) & (pedaco[..., 1] > pedaco[..., 0] + 6)
        novo = cv2.dilate(novo.astype(np.uint8), np.ones((7, 7), np.uint8))
        # Completa por difusão, só com a cor da peça (o que está fora dela também entra como "a completar")...
        completar = np.maximum(novo, (fechado == 0).astype(np.uint8))
        refeito = cv2.inpaint(np.ascontiguousarray(rgb[area]), completar, 6, cv2.INPAINT_TELEA)
        # ...e, onde der, troca pela textura de um trecho vizinho na mesma altura (o ponto do crochê se repete).
        boa = (alfa[area] > 0.9) & (novo == 0)
        for passo in sorted(range(-int(w * 0.12), int(w * 0.12) + 1), key=abs):
            if abs(passo) < 12:
                continue
            fonte = np.roll(boa, -passo, axis=1)
            if passo > 0:
                fonte[:, -passo:] = False
            else:
                fonte[:, :-passo] = False
            if fonte[novo == 1].mean() >= 0.7:
                refeito = np.where(fonte[..., None], np.roll(rgb[area], -passo, axis=1), refeito)
                break
        peso = np.clip(cv2.GaussianBlur(novo.astype(np.float32), (0, 0), 1.5) * 1.6, 0.0, 1.0)[..., None]
        rgb[area] = (rgb[area] * (1.0 - peso) + refeito * peso + 0.5).astype(np.uint8)
        alfa[area] = np.maximum(alfa[area], cv2.GaussianBlur(fechado.astype(np.float32), (0, 0), 1.0))
    return rgb, alfa


def cor_da_peca(rgb, alfa):
    """Cor verdadeira da peça na borda, sem a mistura com o fundo antigo."""
    from pymatting import estimate_foreground_ml

    frente = estimate_foreground_ml(rgb.astype(np.float64) / 255.0, alfa.astype(np.float64))
    return np.clip(frente, 0.0, 1.0).astype(np.float32)


def clarear_borda(frente, alfa, forca):
    """Leva a beirada do recorte para o tom claro da própria peça."""
    dentro = (alfa > 0.5).astype(np.uint8)
    if dentro.sum() < 100:
        return frente
    largura = max(6.0, alfa.shape[1] * 0.022)
    distancia = cv2.distanceTransform(dentro, cv2.DIST_L2, 5)
    faixa = np.clip(1.0 - distancia / largura, 0.0, 1.0)
    faixa = cv2.GaussianBlur(faixa * faixa * (3.0 - 2.0 * faixa), (0, 0), 1.5)[..., None] * forca
    alvo = np.percentile(frente[alfa > 0.9], 88, axis=0).astype(np.float32)
    return frente + (alvo - frente) * faixa


def tirar_verde(frente):
    """Limita o verde ao maior entre vermelho e azul: some o reflexo de folhagem."""
    frente = frente.copy()
    frente[..., 1] = np.minimum(frente[..., 1], np.maximum(frente[..., 0], frente[..., 2]))
    return frente


def ganho_de_luz(rgb, alfa):
    """Ganho por canal que deixa neutro o fundo claro da foto (mármore, lençol, parede)."""
    fundo = rgb[alfa < 0.02].astype(np.float32)
    if len(fundo) < 1000:
        return np.ones(3, np.float32)
    brilho = fundo.mean(axis=1)
    claro = fundo[brilho >= np.percentile(brilho, 60)]
    media = claro.mean(axis=0)
    ganho = media.mean() / np.maximum(media, 1.0)
    return np.clip(ganho, 0.75, 1.35).astype(np.float32)


def ajustar_cor(frente, ganho, clarear, cor):
    frente = frente * ganho[None, None, :]
    if clarear != 1.0:
        # Clareia mais os meios-tons do que as luzes, para não estourar o branco.
        frente = 1.0 - np.power(np.clip(1.0 - frente, 0.0, 1.0), clarear)
    if cor != 1.0:
        cinza = frente @ np.array([0.299, 0.587, 0.114], np.float32)
        frente = cinza[..., None] + (frente - cinza[..., None]) * cor
    return np.clip(frente, 0.0, 1.0)


def fundo_da_marca():
    """Fundo creme com um degradê bem leve, mais claro no centro."""
    ys, xs = np.mgrid[0:ALTURA, 0:LARGURA].astype(np.float32)
    dx = (xs - LARGURA * 0.5) / (LARGURA * 0.5)
    dy = (ys - ALTURA * 0.46) / (ALTURA * 0.54)
    d = np.clip(np.sqrt(dx * dx + dy * dy) / 1.25, 0.0, 1.0)
    t = (d * d * (3.0 - 2.0 * d))[..., None]
    centro = np.array(FUNDO_CENTRO, np.float32) / 255.0
    borda = np.array(FUNDO_BORDA, np.float32) / 255.0
    fundo = centro * (1.0 - t) + borda * t
    ruido = np.random.default_rng(7).normal(0.0, 0.0022, (ALTURA, LARGURA, 1)).astype(np.float32)
    return fundo + ruido            # o ruído mínimo evita faixas no degradê depois de comprimir


def montar(frente, alfa, ocupar):
    """Centraliza a peça no quadro 4:5, com sombra suave."""
    ys, xs = np.where(alfa > 0.04)
    if len(xs) == 0:
        raise ValueError("o recorte ficou vazio")
    x0, x1, y0, y1 = xs.min(), xs.max() + 1, ys.min(), ys.max() + 1
    frente, alfa = frente[y0:y1, x0:x1], alfa[y0:y1, x0:x1]
    h, w = alfa.shape
    escala = min(LARGURA * ocupar / w, ALTURA * OCUPAR_ALTURA / h)
    nw, nh = max(1, round(w * escala)), max(1, round(h * escala))
    metodo = cv2.INTER_AREA if escala < 1 else cv2.INTER_LANCZOS4
    pre = cv2.resize(frente * alfa[..., None], (nw, nh), interpolation=metodo)
    alfa = np.clip(cv2.resize(alfa, (nw, nh), interpolation=metodo), 0.0, 1.0)
    frente = np.clip(pre / np.maximum(alfa[..., None], 1e-4), 0.0, 1.0)

    camada = np.zeros((ALTURA, LARGURA), np.float32)
    cores = np.zeros((ALTURA, LARGURA, 3), np.float32)
    ox, oy = (LARGURA - nw) // 2, (ALTURA - nh) // 2
    camada[oy:oy + nh, ox:ox + nw] = alfa
    cores[oy:oy + nh, ox:ox + nw] = frente

    def sombra(desfoque, desce, forca):
        s = cv2.GaussianBlur(camada, (0, 0), desfoque)
        s = np.roll(s, desce, axis=0)
        s[:desce] = 0.0
        return s * forca

    escuro = np.clip(sombra(LARGURA * 0.026, round(LARGURA * 0.020), 0.20)
                     + sombra(LARGURA * 0.007, round(LARGURA * 0.006), 0.16), 0.0, 0.5)[..., None]
    quadro = fundo_da_marca()
    quadro = quadro * (1.0 - escuro) + (np.array(SOMBRA, np.float32) / 255.0) * escuro
    quadro = quadro * (1.0 - camada[..., None]) + cores * camada[..., None]
    return quadro, escala


def ambiente(rgb, alfa, ganho, aj):
    """Versão de ambiente: mantém o cenário, enquadra em 4:5 pela peça e aplica o tom da marca."""
    h, w = alfa.shape
    img = rgb.astype(np.float32) / 255.0
    img = ajustar_cor(img, ganho, float(aj.get("clarear_ambiente", 1.0)), float(aj.get("cor", 1.0)))

    # Tom da marca: leve calor, contraste suave e o cenário puxado de leve para o creme, para a peça ganhar destaque.
    img = np.clip(img * np.array([1.02, 1.0, 0.965], np.float32), 0.0, 1.0)
    img = np.clip(img - 0.10 * np.sin(2.0 * np.pi * img) / (2.0 * np.pi), 0.0, 1.0)
    forca = float(aj.get("cenario", 0.10))
    if forca > 0:
        fora = (1.0 - cv2.GaussianBlur(alfa, (0, 0), 3.0))[..., None] * forca
        creme = np.array(FUNDO_CENTRO, np.float32) / 255.0
        cinza = (img @ np.array([0.299, 0.587, 0.114], np.float32))[..., None]
        suave = (cinza + (img - cinza) * 0.85) * 0.5 + creme * 0.5
        img = img * (1.0 - fora) + suave * fora

    # Janela 4:5 em volta da peça.
    zoom = float(aj.get("zoom", 1.0))
    cw = min(w, h * LARGURA / ALTURA) / zoom
    ch = cw * ALTURA / LARGURA
    ys, xs = np.where(alfa > 0.5)
    cx, cy = (xs.min() + xs.max()) / 2.0, (ys.min() + ys.max()) / 2.0
    x0 = int(round(min(max(cx - cw * float(aj.get("lado", 0.5)), 0), w - cw)))
    y0 = int(round(min(max(cy - ch * float(aj.get("altura", 0.56)), 0), h - ch)))
    janela = img[y0:y0 + int(round(ch)), x0:x0 + int(round(cw))]
    metodo = cv2.INTER_AREA if janela.shape[1] > LARGURA else cv2.INTER_LANCZOS4
    return np.clip(cv2.resize(janela, (LARGURA, ALTURA), interpolation=metodo), 0.0, 1.0), LARGURA / janela.shape[1]


def salvar(quadro, caminho):
    final = Image.fromarray((acabamento(quadro) * 255.0 + 0.5).astype(np.uint8))
    final.save(caminho, quality=90, optimize=True, progressive=True, subsampling=0)


def acabamento(quadro):
    """Nitidez leve, só para recuperar a textura do fio depois de redimensionar."""
    img = np.clip(quadro, 0.0, 1.0)
    suave = cv2.GaussianBlur(img, (0, 0), 1.4)
    return np.clip(img + (img - suave) * 0.35, 0.0, 1.0)


def main():
    p = argparse.ArgumentParser(description="Trata fotos de produto para a vitrine da Lorié.")
    p.add_argument("entrada")
    p.add_argument("saida")
    p.add_argument("--ajustes", help="arquivo JSON com ajustes por foto")
    p.add_argument("--so", help="trata só estas fotos, pelo número na ordem (ex.: 03,07)")
    p.add_argument("--recortes", help="pasta para guardar também o recorte em PNG transparente")
    p.add_argument("--mascaras", help="pasta de trabalho: guarda a máscara de cada foto para não recortar de novo")
    a = p.parse_args()

    entrada, saida = Path(a.entrada), Path(a.saida)
    saida.mkdir(parents=True, exist_ok=True)
    ajustes = json.loads(Path(a.ajustes).read_text(encoding="utf-8")) if a.ajustes else {}
    so = {int(n) for n in a.so.split(",")} if a.so else None
    fotos = sorted(f for f in entrada.rglob("*") if f.suffix.lower() in EXTENSOES)
    if not fotos:
        sys.exit("Nenhuma foto encontrada em " + str(entrada))

    sessao = None
    for n, foto in enumerate(fotos, 1):
        aj = ajustes.get(foto.name, {})
        if (so and n not in so) or aj.get("pular"):
            continue
        rgb = abrir(foto)
        guardada = Path(a.mascaras) / f"{n:02d}-mask.png" if a.mascaras else None
        if guardada and guardada.exists():
            bruta = np.asarray(Image.open(guardada).convert("L")).astype(np.float32) / 255.0
        else:
            if sessao is None:
                from rembg import new_session

                sessao = new_session(MODELO)    # o modelo é pesado: só carrega se houver foto nova para recortar
            bruta = recortar(rgb, sessao)
            if guardada:
                guardada.parent.mkdir(parents=True, exist_ok=True)
                Image.fromarray((bruta * 255.0 + 0.5).astype(np.uint8)).save(guardada)
        alfa = limpar_mascara(bruta, aj, rgb)
        if aj.get("fechar"):
            rgb, alfa = fechar_entalhes(rgb, alfa, aj["fechar"], bool(aj.get("tirar_verde")))
        ganho = ganho_de_luz(rgb, alfa) if aj.get("luz") == "fundo" else np.ones(3, np.float32)
        luz = np.round(ganho, 2).tolist()

        if aj.get("ambiente"):
            quadro, escala = ambiente(abrir(foto), alfa, ganho, aj)
            salvar(quadro, saida / f"{aj['ambiente']}.jpg")
            print(f"{n:02d}  {aj['ambiente']}.jpg  ambiente  ampliação {escala:.2f}x  luz {luz}", flush=True)

        if aj.get("vitrine", True):
            frente = cor_da_peca(rgb, alfa)
            if aj.get("tirar_verde"):
                frente = tirar_verde(frente)
            if aj.get("clarear_borda"):
                frente = clarear_borda(frente, alfa, float(aj["clarear_borda"]))
            frente = ajustar_cor(frente, ganho, float(aj.get("clarear", 1.0)), float(aj.get("cor", 1.0)))
            quadro, escala = montar(frente, alfa, float(aj.get("ocupar", OCUPAR)))
            nome = aj.get("nome") or f"foto-{n:02d}"
            salvar(quadro, saida / f"{nome}.jpg")
            if a.recortes:
                Path(a.recortes).mkdir(parents=True, exist_ok=True)
                rgba = np.dstack([frente, alfa])
                Image.fromarray((rgba * 255.0 + 0.5).astype(np.uint8), "RGBA").save(Path(a.recortes) / f"{nome}.png")
            print(f"{n:02d}  {nome}.jpg  vitrine  ampliação {escala:.2f}x  luz {luz}", flush=True)


if __name__ == "__main__":
    main()
