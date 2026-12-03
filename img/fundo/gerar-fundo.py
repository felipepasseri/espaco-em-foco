"""
Gerador do fundo espacial do Espaço em Foco (obra original do projeto).

Cria, de forma procedural e reproduzível (semente fixa), um céu com:
  - gradiente base azul-escuro/roxo (paleta do site, #04001F);
  - nebulosas sutis em roxo, azul e magenta (ruído fractal suavizado);
  - uma faixa difusa diagonal, como um braço galáctico distante;
  - campo de estrelas em três camadas de profundidade (distribuição natural, com
    poucas estrelas brilhantes e muitas tênues), algumas com halo.

Saída (na pasta img/): fundo-espacial.avif, fundo-espacial.webp e fundo-espacial.jpg.
Licença: imagem gerada por este script, de autoria do projeto — uso livre no site.

Uso:  python img/fundo/gerar-fundo.py      (requer Pillow >= 11 com AVIF e numpy)
"""
from pathlib import Path

import numpy as np
from PIL import Image, ImageFilter

LARGURA, ALTURA = 2560, 1440
SEMENTE = 20261202
SAIDA = Path(__file__).resolve().parent.parent  # pasta img/

rng = np.random.default_rng(SEMENTE)


def ruido_fractal(oitavas=6, base=4, persistencia=0.55):
    """Ruído suave somando grades aleatórias ampliadas (bicúbico)."""
    total = np.zeros((ALTURA, LARGURA), np.float32)
    amplitude, soma = 1.0, 0.0
    for i in range(oitavas):
        cel = base * (2 ** i)
        grade = rng.random((max(2, cel * ALTURA // LARGURA), cel)).astype(np.float32)
        img = Image.fromarray((grade * 255).astype(np.uint8)).resize((LARGURA, ALTURA), Image.BICUBIC)
        total += amplitude * (np.asarray(img, np.float32) / 255.0)
        soma += amplitude
        amplitude *= persistencia
    total /= soma
    return (total - total.min()) / (total.max() - total.min())


def cor(hexa):
    hexa = hexa.lstrip('#')
    return np.array([int(hexa[i:i + 2], 16) for i in (0, 2, 4)], np.float32) / 255.0


# ---------- Base: gradiente vertical + leve vinheta ----------
y = np.linspace(0, 1, ALTURA, dtype=np.float32)[:, None]
x = np.linspace(0, 1, LARGURA, dtype=np.float32)[None, :]
topo, base_cor = cor('#020012'), cor('#07032a')
imagem = topo[None, None, :] * (1 - y[..., None]) + base_cor[None, None, :] * y[..., None]
imagem = np.broadcast_to(imagem, (ALTURA, LARGURA, 3)).copy()

# ---------- Faixa galáctica diagonal ----------
dist = np.abs((y - 0.15) - (x * 0.55))  # distância à diagonal
faixa = np.exp(-(dist ** 2) / (2 * 0.11 ** 2))

# ---------- Nebulosas ----------
n1, n2, n3 = ruido_fractal(), ruido_fractal(base=3), ruido_fractal(base=5, persistencia=0.6)
roxo = np.clip((n1 - 0.45) * 2.2, 0, 1) ** 1.6 * (0.35 + 0.65 * faixa)
azul = np.clip((n2 - 0.50) * 2.4, 0, 1) ** 1.8 * (0.25 + 0.75 * faixa)
magenta = np.clip((n3 - 0.60) * 3.0, 0, 1) ** 2.0 * faixa
imagem += roxo[..., None] * cor('#552be2') * 0.42
imagem += azul[..., None] * cor('#1565c0') * 0.38
imagem += magenta[..., None] * cor('#a21caf') * 0.22
imagem += (faixa * n1 * 0.05)[..., None] * cor('#7c5cff')

# Vinheta (bordas mais escuras -> leitura melhor)
vinheta = 1 - 0.45 * (((x - 0.5) ** 2) * 1.2 + ((y - 0.5) ** 2) * 1.6)
imagem *= np.clip(vinheta, 0.55, 1)[..., None]

# ---------- Estrelas ----------
estrelas = np.zeros((ALTURA, LARGURA, 3), np.float32)
paleta = np.array([cor('#ffffff'), cor('#cfe3ff'), cor('#e6dcff'), cor('#fff1d6'), cor('#bfe9ff')])


def semear(qtd, brilho_min, brilho_max, concentrar=0.0):
    ys = rng.integers(0, ALTURA, qtd * 3)
    xs = rng.integers(0, LARGURA, qtd * 3)
    # Mais estrelas dentro da faixa galáctica (distribuição natural)
    peso = 1 - concentrar + concentrar * faixa[ys, xs]
    manter = rng.random(qtd * 3) < peso
    ys, xs = ys[manter][:qtd], xs[manter][:qtd]
    b = brilho_min + (brilho_max - brilho_min) * rng.power(0.35, len(ys))
    c = paleta[rng.integers(0, len(paleta), len(ys))]
    np.add.at(estrelas, (ys, xs), c * b[:, None])
    return ys, xs, b, c


semear(26000, 0.04, 0.35, concentrar=0.7)   # fundo: poeira de estrelas
semear(4500, 0.25, 0.85, concentrar=0.5)    # camada média
ys, xs, b, c = semear(420, 0.7, 1.0, concentrar=0.3)  # estrelas próximas

camada = Image.fromarray((np.clip(estrelas, 0, 1) * 255).astype(np.uint8))
halo_suave = np.asarray(camada.filter(ImageFilter.GaussianBlur(1.2)), np.float32) / 255.0

# Halos maiores só nas estrelas mais brilhantes
brilhantes = np.zeros_like(estrelas)
sel = b > 0.93
np.add.at(brilhantes, (ys[sel], xs[sel]), c[sel] * 1.0)
halo = np.asarray(Image.fromarray((np.clip(brilhantes, 0, 1) * 255).astype(np.uint8)).filter(ImageFilter.GaussianBlur(5)), np.float32) / 255.0

imagem = imagem + estrelas * 0.9 + halo_suave * 1.4 + halo * 9.0

# Leve escurecimento geral: o fundo nunca compete com o texto
imagem = np.clip(imagem * 0.92, 0, 1) ** 1.05
final = Image.fromarray((imagem * 255).round().astype(np.uint8), 'RGB')

gerados = []
# AVIF só se o Pillow tiver um codificador AV1 (nem toda instalação tem; o CSS funciona sem ele)
try:
    final.save(SAIDA / 'fundo-espacial.avif', quality=52, speed=4)
    gerados.append('fundo-espacial.avif')
except (RuntimeError, OSError, KeyError) as erro:
    print(f'AVIF não gerado (sem codificador disponível): {erro}')
final.save(SAIDA / 'fundo-espacial.webp', quality=72, method=6)
final.save(SAIDA / 'fundo-espacial.jpg', quality=78, optimize=True, progressive=True)
gerados += ['fundo-espacial.webp', 'fundo-espacial.jpg']
for nome in gerados:
    print(f'{nome}: {(SAIDA / nome).stat().st_size / 1024:.0f} KB')
