# Gera as ilustrações originais (obra própria, sem direitos de terceiros) dos tópicos sem imagem livre adequada.
# Uso: python gerar.py <pasta de saída>
import math, os, sys
import numpy as np
from PIL import Image, ImageDraw, ImageFilter

W, H = 1400, 875
SAIDA = sys.argv[1] if len(sys.argv) > 1 else '.'
yy, xx = np.mgrid[0:H, 0:W].astype(np.float32)


def ruido(rng, escalas=((6, 1.0), (14, 0.5), (32, 0.25), (80, 0.12))):
    total = np.zeros((H, W), np.float32)
    for n, peso in escalas:
        g = rng.random((max(2, round(n * H / W)), n)).astype(np.float32)
        total += peso * np.asarray(Image.fromarray((g * 255).astype(np.uint8)).resize((W, H), Image.BICUBIC), np.float32) / 255
    total -= total.min(); return total / total.max()


def estrelas(img, rng, n, brilho=1.0, cor_quente=0.3):
    arr = img
    for _ in range(n):
        x, y = rng.integers(0, W), rng.integers(0, H)
        b = brilho * (rng.random() ** 3) * 255
        quente = rng.random() < cor_quente
        cor = np.array([1.0, 0.85, 0.7] if quente else [0.8, 0.9, 1.0]) * b
        r = 1 if b < 160 else 2
        y0, y1, x0, x1 = max(0, y - r), min(H, y + r + 1), max(0, x - r), min(W, x + r + 1)
        arr[y0:y1, x0:x1] = np.maximum(arr[y0:y1, x0:x1], cor * (0.55 if r == 2 else 1))
        arr[y, x] = np.maximum(arr[y, x], cor)
    return arr


def brilho_radial(cx, cy, raio, cor, intensidade=1.0, expo=2.0):
    d = np.sqrt((xx - cx) ** 2 + (yy - cy) ** 2) / raio
    return (intensidade / (1 + d ** expo))[..., None] * np.array(cor, np.float32)[None, None, :]


def salvar(arr, nome):
    arr = np.clip(arr, 0, 255).astype(np.uint8)
    Image.fromarray(arr).save(os.path.join(SAIDA, nome), 'JPEG', quality=88, optimize=True, progressive=True)
    print('ok', nome)


def galaxia(desenho, x, y, tam, ang, cor):
    # elipse com núcleo: uma galáxia distante
    for k, f in enumerate((1.0, 0.6, 0.3)):
        a, b = tam * f, tam * f * 0.38
        pts = [(x + a * math.cos(t) * math.cos(ang) - b * math.sin(t) * math.sin(ang),
                y + a * math.cos(t) * math.sin(ang) + b * math.sin(t) * math.cos(ang)) for t in np.linspace(0, 2 * math.pi, 24)]
        alfa = (60, 120, 230)[k]
        desenho.polygon(pts, fill=tuple(int(c * (0.6 + 0.4 * k / 2)) for c in cor) + (alfa,))


def expansao():
    rng = np.random.default_rng(25)
    neb = ruido(rng)
    arr = np.zeros((H, W, 3), np.float32)
    arr += (neb ** 2.2)[..., None] * np.array([30, 18, 70], np.float32)
    arr += brilho_radial(W / 2, H / 2, 60, (150, 160, 255), 0.9, 2.2)
    arr = estrelas(arr, rng, 900, 0.7)
    base = Image.fromarray(np.clip(arr, 0, 255).astype(np.uint8)).convert('RGBA')
    # grade comóvel: anéis concêntricos sutis
    grade = Image.new('RGBA', (W, H), (0, 0, 0, 0)); g = ImageDraw.Draw(grade)
    for k in range(1, 9):
        r = 70 * k ** 1.25
        g.ellipse((W / 2 - r, H / 2 - r * 0.62, W / 2 + r, H / 2 + r * 0.62), outline=(120, 140, 255, max(10, 60 - 6 * k)), width=1)
    for k in range(16):
        t = k * math.pi / 8
        g.line((W / 2, H / 2, W / 2 + 900 * math.cos(t), H / 2 + 560 * math.sin(t)), fill=(120, 140, 255, 18), width=1)
    base = Image.alpha_composite(base, grade)
    # galáxias se afastando: rastro radial e desvio para o vermelho com a distância
    camada = Image.new('RGBA', (W, H), (0, 0, 0, 0)); d = ImageDraw.Draw(camada)
    for _ in range(70):
        t = rng.random() * 2 * math.pi
        dist = 0.12 + 0.88 * rng.random() ** 0.8
        x = W / 2 + math.cos(t) * dist * W * 0.52; y = H / 2 + math.sin(t) * dist * H * 0.52
        cor = (int(110 + 145 * dist), int(170 - 60 * dist), int(255 - 175 * dist))
        rastro = 20 + 90 * dist
        for s in range(10):
            f = s / 10
            d.line((x - math.cos(t) * rastro * (f + 0.1), y - math.sin(t) * rastro * (f + 0.1), x - math.cos(t) * rastro * f, y - math.sin(t) * rastro * f),
                   fill=cor + (int(70 * (1 - f)),), width=max(1, int(4 * dist)))
        galaxia(d, x, y, 9 + 22 * dist + rng.random() * 8, rng.random() * math.pi, cor)
    camada = camada.filter(ImageFilter.GaussianBlur(0.8))
    salvar(np.asarray(Image.alpha_composite(base, camada).convert('RGB'), np.float32), 'expansao-do-universo.jpg')


def inflacao():
    rng = np.random.default_rng(28)
    campo = ruido(rng, ((10, 1.0), (24, 0.6), (60, 0.35), (140, 0.2)))
    # paleta: índigo -> magenta -> âmbar, como um mapa de flutuações
    p = np.array([[10, 6, 40], [70, 20, 140], [200, 50, 160], [255, 150, 70], [255, 235, 190]], np.float32)
    v = campo * (len(p) - 1); i = np.clip(v.astype(int), 0, len(p) - 2); f = (v - i)[..., None]
    arr = p[i] * (1 - f) + p[i + 1] * f
    arr *= (campo ** 1.8)[..., None] * 1.25
    cx, cy = W * 0.5, H * 0.5
    d = np.sqrt((xx - cx) ** 2 + (yy - cy) ** 2); dn = d / d.max()
    arr *= (0.25 + 0.75 * np.clip(dn * 1.6, 0, 1))[..., None]
    img = Image.fromarray(np.clip(arr, 0, 255).astype(np.uint8))
    # "zoom" radial: o campo esticado a partir do centro (expansão exponencial)
    acc = np.asarray(img, np.float32)
    for k in range(1, 14):
        z = 1 + 0.045 * k
        cw, ch = int(W / z), int(H / z)
        rec = img.crop(((W - cw) // 2, (H - ch) // 2, (W - cw) // 2 + cw, (H - ch) // 2 + ch)).resize((W, H), Image.BICUBIC)
        acc += np.asarray(rec, np.float32) * (0.92 ** k)
    acc /= sum(0.92 ** k for k in range(14))
    acc += brilho_radial(cx, cy, 40, (255, 245, 230), 1.0, 2.0) + brilho_radial(cx, cy, 220, (130, 90, 255), 0.55, 1.6)
    arr = estrelas(acc * 0.9, rng, 400, 0.6, 0.6)
    salvar(arr, 'inflacao-cosmica.jpg')


def destino():
    rng = np.random.default_rng(33)
    neb = ruido(rng)
    arr = (neb ** 3)[..., None] * np.array([14, 6, 22], np.float32)
    arr = estrelas(arr, rng, 160, 0.35, 0.9)
    # brasas: anãs vermelhas e anãs brancas esfriando
    for _ in range(14):
        x, y = rng.integers(40, W - 40), rng.integers(40, H - 40)
        arr += brilho_radial(x, y, 3 + rng.random() * 5, (255, 90, 50), 0.6 + rng.random() * 0.6, 2.4)
    # buraco negro solitário com o último anel de matéria
    cx, cy, R = W * 0.62, H * 0.47, 95
    ang = np.arctan2(yy - cy, xx - cx)
    rr = np.sqrt((xx - cx) ** 2 + ((yy - cy) / 0.22) ** 2)
    disco = np.exp(-((rr - R * 2.0) / (R * 0.55)) ** 2) * (rr > R * 1.15)
    disco *= 0.55 + 0.45 * np.cos(np.arctan2((yy - cy) / 0.22, xx - cx) - math.pi)  # lado que se aproxima mais brilhante
    r0 = np.sqrt((xx - cx) ** 2 + (yy - cy) ** 2)
    lente = np.exp(-((r0 - R * 1.32) / (R * 0.16)) ** 2) * np.clip(-np.sin(ang), 0, 1) ** 0.7
    lente += 0.45 * np.exp(-((r0 - R * 1.12) / (R * 0.07)) ** 2) * np.clip(np.sin(ang), 0, 1) ** 0.7
    foton = np.exp(-((r0 - R * 1.03) / 3.5) ** 2)
    cor_disco = np.array([255, 150, 80], np.float32)
    buraco = r0 < R
    frente = (yy > cy) & (disco > 0.04)
    luz = (disco[..., None] * cor_disco * 1.1 + lente[..., None] * cor_disco * 0.95 + foton[..., None] * np.array([255, 210, 160], np.float32))
    luz[buraco & ~frente] = 0
    arr[buraco] = 0
    arr += luz
    arr += brilho_radial(cx, cy, R * 2.2, (70, 30, 20), 0.25, 3)
    # galáxia remanescente, muito distante e apagada
    arr += brilho_radial(W * 0.18, H * 0.3, 18, (120, 110, 150), 0.5, 2.2)
    # vinheta
    dn = np.sqrt(((xx - W / 2) / W) ** 2 + ((yy - H / 2) / H) ** 2) * 2
    arr *= np.clip(1.15 - dn ** 1.6 * 0.9, 0.15, 1)[..., None]
    img = Image.fromarray(np.clip(arr, 0, 255).astype(np.uint8)).filter(ImageFilter.GaussianBlur(0.6))
    salvar(np.asarray(img, np.float32), 'destino-do-universo.jpg')


expansao(); inflacao(); destino()
