"""Mannequin neutre de vitrine, modelé par le calcul (formes lissées), à la taille de la biaude.
Usage : python3 mannequin.py sortie.json
Repère du modèle de la biaude : mètres, y vers le haut, z vers l'avant, sol à y = 0, bras à 45°.
"""
import sys, json, base64
import numpy as np

def smin(a, b, k):
    h = np.clip(.5 + .5 * (b - a) / k, 0, 1); return b + (a - b) * h - k * h * (1 - h)
def smax(a, b, k): return -smin(-a, -b, k)
def ell(p, c, r):
    r = np.asarray(r, 'f4'); q = p - np.asarray(c, 'f4')
    k0 = np.linalg.norm(q / r, axis=1); k1 = np.linalg.norm(q / (r * r), axis=1)
    return k0 * (k0 - 1) / np.maximum(k1, 1e-6)
def cone(p, a, b, ra, rb, sq=(1, 1, 1)):
    """capsule de a vers b, rayon variable ; sq aplatit selon les axes"""
    sq = np.asarray(sq, 'f4'); a = np.asarray(a, 'f4') * sq; b = np.asarray(b, 'f4') * sq; q = p * sq
    ab = b - a; t = np.clip((q - a) @ ab / (ab @ ab), 0, 1)
    return np.linalg.norm(q - a - t[:, None] * ab, axis=1) - (ra + (rb - ra) * t)

D = np.array([.7071, -.7071, 0]); U = np.array([.7071, .7071, 0]); Z = np.array([0, 0, 1.])
S = np.array([.186, 1.478, -.004])                 # épaule
def L(s, u, z): return S + D * s + U * (u + axe(s)) + Z * z   # repère du bras, suit l'axe de la manche
def axe(s): return .010 + .055 * s
def mir(p): return np.stack([np.abs(p[:, 0]), p[:, 1], p[:, 2]], 1)

def head(p):
    q = mir(p)
    d = ell(q, (0, 1.800, -.004), (.076, .100, .094))
    d = smin(d, ell(q, (0, 1.742, .030), (.052, .082, .066)), .045)      # visage et mâchoire
    d = smin(d, ell(q, (0, 1.757, .083), (.0105, .026, .012)), .022)     # arête du nez, à peine marquée
    d = smax(d, -ell(q, (.031, 1.783, .108), (.024, .014, .014)), .030)  # creux des yeux
    d = smin(d, ell(q, (.077, 1.768, -.008), (.007, .025, .015)), .010)  # oreilles
    return smin(d, cone(q, (0, 1.72, -.026), (0, 1.545, -.030), .047, .058), .028)
def torso(p):
    """buste et cou, base commune de la chemise, de la cravate et du pull"""
    q = mir(p)
    d = ell(q, (0, 1.375, -.002), (.168, .185, .104))
    d = smin(d, ell(q, (0, 1.10, .000), (.150, .24, .100)), .08)
    return smin(d, cone(q, (0, 1.535, -.028), (.165, 1.487, -.010), .052, .050), .05)
def sleeve(q, r): return cone(q, L(0, 0, 0), L(.24, -.004, 0), .056 + r, .046 + r)
def slab(p, pts, off, th):
    """pièce de tissu posée sur le buste, découpée selon un polygone convexe (x, y) vu de face"""
    d = np.abs(smin(torso(p), cone(p, (0, 1.70, -.024), (0, 1.54, -.024), .058, .060), .012) - off) - th
    pts = np.asarray(pts, 'f4'); e = np.roll(pts, -1, 0) - pts; n = np.stack([e[:, 1], -e[:, 0]], 1); n /= np.linalg.norm(n, axis=1, keepdims=True)
    if ((pts.mean(0) - pts[0]) @ n[0]) > 0: n = -n
    k = np.max(((p[:, None, :2] - pts[None]) * n[None]).sum(2), axis=1)
    a, b, rr = d + .0032, np.maximum(k, -.005 - p[:, 2]) + .0032, .0032                       # bords arrondis
    return np.minimum(np.maximum(a, b), 0) + np.hypot(np.maximum(a, 0), np.maximum(b, 0)) - rr
def shirt(p):
    q = mir(p); d = smin(torso(p), sleeve(q, 0), .045)
    d = smax(d, -cone(q, (0, 1.70, -.024), (0, 1.553, -.024), .061, .063), .006)
    return smax(d, 1.26 - q[:, 1], .01)
def tie(p):
    q = mir(p)
    knot = slab(q, ((-.02, 1.574), (.0195, 1.574), (.0135, 1.536), (-.02, 1.536)), .013, .0075)
    blade = slab(q, ((-.03, 1.545), (.0125, 1.545), (.0290, 1.380), (.030, 1.330), (-.03, 1.330)), .0065, .0045)
    return smin(knot, blade, .004)
VY, VK = 1.345, .335                               # pointe et ouverture du V
def vee(q): return (np.abs(q[:, 0]) - (q[:, 1] - VY) * VK) / np.sqrt(1 + VK * VK)
def pull(p):
    q = mir(p); d = smin(torso(p) - .0095, sleeve(q, .006), .045)
    d = d - .0085 * np.exp(-(q[:, 0] / .055) ** 4 - ((q[:, 1] - 1.375) / .075) ** 4) * (q[:, 2] > 0)      # place pour la cravate
    v = vee(q); rib = np.exp(-((v - .008) / .007) ** 2) * (q[:, 2] > 0)
    d = d - .0022 * rib - .0020 * smooth(1.075, 1.065, q[:, 1])
    d = d + .0009 * np.sin(q[:, 1] * 420) * np.exp(-((q[:, 1] - 1.045) / .03) ** 8)
    d = smax(d, -cone(q, (0, 1.70, -.024), (0, 1.545, -.024), .074, .076), .006)
    return smax(smax(d, -np.maximum(v, -.012 - q[:, 2]), .009), 1.015 - q[:, 1], .008)
def smooth(a, b, x):
    t = np.clip((x - a) / (b - a), 0, 1); return t * t * (3 - 2 * t)
def trousers(p):
    """coupe un peu large, pli marqué devant, léger cassant sur la chaussure"""
    q = mir(p)
    d = ell(q, (0, .955, -.004), (.170, .125, .116))
    leg = smin(cone(q, (.086, .88, -.004), (.099, .50, .002), .100, .084), cone(q, (.099, .50, .002), (.107, .075, -.004), .084, .081), .02)
    y = q[:, 1]; xc = np.interp(y, [.07, .5, .88], [.107, .099, .092])
    leg = leg - .0065 * np.exp(-((q[:, 0] - xc) / .010) ** 2) * smooth(.95, .75, y) * (q[:, 2] > 0)
    leg = leg + .0020 * np.sin(y * 62 + 9 * q[:, 0]) * np.exp(-((y - .15) / .07) ** 2)
    d = smin(d, leg, .03)
    return smax(d, .040 - .20 * np.maximum(-q[:, 2], 0) - y, .006)
def shoes(p):
    """mocassins : plateau cousu en U, patte sur le cou-de-pied, petit talon"""
    q = mir(p); c, s = np.cos(.16), np.sin(.16)
    x = (q[:, 0] - .108) * c - q[:, 2] * s; z = (q[:, 0] - .108) * s + q[:, 2] * c; y = q[:, 1]
    r = np.stack([x, y, z], 1)
    d = ell(r, (0, .030, .098), (.046, .036, .102)); d = smin(d, ell(r, (0, .044, -.030), (.037, .056, .060)), .05)
    u = np.hypot(x / .029, (z - .098) / .068)
    d = d - .0026 * np.exp(-((u - 1) * .034 / .0052) ** 2) * smooth(.030, .046, y) * smooth(.050, .066, z)
    d = d - .0032 * smooth(.024, .032, z) * smooth(.066, .058, z) * smooth(.020, .034, y)
    # semelle : même contour que le dessus, à peine débordante, puis talon plat
    e2 = lambda cz, rx, rz: (np.hypot(x / rx, (z - cz) / rz) - 1) * np.minimum(rx, rz)
    out = smin(e2(.098, .0475, .1045), e2(-.030, .0395, .0625), .035)
    sole = smax(smax(out, y - .014, .003), .003 - y + .006 * smooth(.02, -.01, z), .003)
    heel = smax(smax(smax(out, z - .012, .003), y - .024, .003), -y, .003)
    return smin(smin(smax(d, .006 - y, .004), sole, .004), heel, .006)
def brim(x, z): return 1.824 - 5.2 * x * x - .30 * (z - .09)          # hauteur de la visière, très courbée
def crown(p):
    x, y, z = p.T; d = ell(p, (0, 1.812, -.006), (.0895, .1010, .107))
    a = np.arctan2(x, z + .006); k = np.pi / 3; s = np.abs(a - np.round(a / k) * k) * np.hypot(x, z + .006)
    d = d + .0013 * np.exp(-(s / .0028) ** 2) + .0011 * np.sin(5 * a + 38 * y) * np.sin(3 * a + 1)     # six panneaux, coton souple
    d = smin(d, ell(p, (0, 1.9135, -.006), (.007, .0035, .007)), .002)
    cut = 1.803 + (np.maximum(brim(x, z), 1.796) - 1.803) * smooth(-.01, .05, z) - .010 * smooth(.02, .05, z)
    return smax(d, cut - y, .003)
def capcol(P):
    x, y, z = P.T; a = np.arctan2(x, z + .006); k = np.pi / 3; s = np.abs(a - np.round(a / k) * k) * np.hypot(x, z + .006)
    return np.clip(np.array([56, 62, 92.]) * (1 + .10 * np.exp(-(((s - .005) / .003) ** 2)))[:, None], 0, 255).astype('u1')
def sheet(G, th, col):
    """feuille de tissu : grille de points -> dessus, dessous et tranche"""
    N = np.cross(np.gradient(G, axis=0), np.gradient(G, axis=1)); N /= np.linalg.norm(N, axis=2, keepdims=True)
    m, n = G.shape[:2]; i = (np.arange(m - 1)[:, None] * n + np.arange(n - 1)[None]).ravel(); t = np.concatenate([np.stack([i, i + n, i + n + 1], 1), np.stack([i, i + n + 1, i + 1], 1)])
    ed = np.concatenate([np.arange(n - 1), np.arange(1, m) * n - 1, m * n - 1 - np.arange(n - 1), np.arange(m - 1, 0, -1) * n]); e2 = np.roll(ed, -1); M = m * n
    P = np.concatenate([(G + N * th / 2).reshape(-1, 3), (G - N * th / 2).reshape(-1, 3)]); C = np.tile(np.broadcast_to(np.asarray(col, 'u1'), G.shape).reshape(-1, 3), (2, 1))
    T = np.concatenate([t, t[:, ::-1] + M, np.stack([ed, ed + M, e2], 1), np.stack([e2, ed + M, e2 + M], 1)])
    f = np.cross(P[T[:, 1]] - P[T[:, 0]], P[T[:, 2]] - P[T[:, 0]]); NN = np.concatenate([N.reshape(-1, 3), -N.reshape(-1, 3)])
    return P, NN, T, C
def visor():
    ph = np.linspace(-1.50, 1.50, 57); v = np.array([0, .15, .3, .42, .5, .515, .53, .57, .585, .60, .64, .655, .67, .71, .725, .74, .8, .88, .94, .955, .97, 1.])
    out = np.stack([.080 * np.sin(ph), .044 + .124 * np.cos(ph)], 1); inn = np.stack([.074 * np.sin(ph), -.004 + .078 * np.cos(ph)], 1)
    Q = inn[None] + (out - inn)[None] * v[:, None, None]; G = np.stack([Q[..., 0], brim(Q[..., 0], Q[..., 1]), Q[..., 1]], 2)
    c = np.tile(np.array([60, 58, 78.]), (len(v), 57, 1)); row = np.isin(v, (.515, .585, .655, .725, .955)); c[row] *= .74      # rangs de surpiqûres
    return sheet(G, .0036, c)
def collar(s):
    """col de chemise rabattu, une moitié : pied, pliure, puis pointe"""
    a = np.linspace(0, 2.98, 40); fy = 1.603 - .024 * smooth(.6, 2.9, a); rf = .0665
    F = np.stack([rf * np.sin(a), fy, -.024 - rf * np.cos(a)], 1); K = np.stack([.0635 * np.sin(a), fy - .030, -.024 - .0635 * np.cos(a)], 1)
    re = .0725; E = np.stack([re * np.sin(a), fy - .033, -.024 - re * np.cos(a)], 1)
    w = smooth(1.75, 2.98, a)[:, None] ** 1.3; tip = np.array([.050, 1.506, .066]); E = E * (1 - w) + tip * w
    rows = [K, K * .5 + F * .5, F * .97 + K * .03 + [0, .0012, 0]] + [F + (E - F) * t + [0, .002 * np.sin(np.pi * t), 0] for t in (.06, .18, .35, .5, .65, .8, .93, 1)]
    G = np.array(rows); q = G[3:].reshape(-1, 3)
    base = lambda p: smin(torso(p), cone(p, (0, 1.70, -.024), (0, 1.54, -.024), .058, .060), .012)
    for _ in range(8):
        g = np.stack([base(q + 5e-4 * np.eye(3)[k]) - base(q - 5e-4 * np.eye(3)[k]) for k in range(3)], 1) / 1e-3; d = base(q)
        q = q + g * np.clip(.0085 - d, 0, .01)[:, None]
        front = q[:, 2] > .02; q[:, 2] -= front * np.clip(d - .012, 0, .004)
    G[3:] = q.reshape(G[3:].shape); G[..., 0] *= s
    c = np.tile(np.array(WHITE, float), G.shape[:2] + (1,)); c[9] *= .74; c[-1] *= .86      # piqûre au bord du col
    return sheet(G if s < 0 else G[::-1], .0022, c if s < 0 else c[::-1])
def arm(p):
    q = mir(p)
    return smin(cone(q, L(.20, 0, 0), L(.33, 0, .002), .047, .043), cone(q, L(.33, 0, .002), L(.572, .002, .012), .043, .036), .02)   # manche de chemise
def hand(p):
    q = mir(p); z0 = .014
    d = cone(q, L(.56, .002, .012), L(.622, .001, z0), .0265, .024)
    r = np.stack([(q - S) @ D, (q - S) @ U - axe((q - S) @ D), q[:, 2] - S[2]], 1)
    d = smin(d, ell(r, (.672, -.002, z0), (.058, .0165, .042)), .022)
    for k, (zz, ln, sp) in enumerate(((.030, .070, .10), (.0105, .080, .03), (-.0090, .074, -.04), (-.0270, .056, -.12))):
        a = np.array([.706, -.003, z0 + zz]); m = a + [ln * .52, -.010, sp * ln * .5]; e = m + [ln * .46, -.022, sp * ln * .3]
        d = smin(d, smin(cone(r, a, m, .0098, .0090), cone(r, m, e, .0090, .0074), .004), .007)
    a = np.array([.640, -.008, z0 + .030]); m = a + [.038, -.012, .024]; e = m + [.032, -.010, .004]
    return smin(d, smin(cone(r, a, m, .0125, .0105), cone(r, m, e, .0105, .0085), .004), .014)

def nets(f, lo, hi, h):
    """surface nets : maillage lisse de f = 0, sommets ramenés exactement sur la forme"""
    lo = np.asarray(lo, float); n = np.ceil((np.asarray(hi) - lo) / h).astype(int) + 1
    ax = [lo[i] + h * np.arange(n[i]) for i in range(3)]
    V = np.empty(n, 'f4'); yy, zz = np.meshgrid(ax[1], ax[2], indexing='ij')
    for i, x in enumerate(ax[0]): V[i] = f(np.stack([np.full(yy.size, x), yy.ravel(), zz.ravel()], 1)).reshape(yy.shape)
    I = V < 0; c = np.zeros(n - 1, int)
    for a in (0, 1):
        for b in (0, 1):
            for d in (0, 1): c += I[a:n[0] - 1 + a, b:n[1] - 1 + b, d:n[2] - 1 + d]
    act = (c > 0) & (c < 8); idx = -np.ones(n - 1, int); idx[act] = np.arange(act.sum())
    P = lo + (np.argwhere(act) + .5) * h
    def grad(P):
        e = 5e-4; g = np.stack([f(P + e * np.eye(3)[k]) - f(P - e * np.eye(3)[k]) for k in range(3)], 1) / (2 * e); return g
    for _ in range(5):
        g = grad(P); st = (f(P) / np.maximum((g * g).sum(1), .05))[:, None] * g; P = P - np.clip(st, -.5 * h, .5 * h)
    N = grad(P); N /= np.maximum(np.linalg.norm(N, axis=1, keepdims=True), 1e-9)
    T = []
    for k in range(3):
        o = [i for i in range(3) if i != k]; A = np.moveaxis(I, k, 0); X = np.moveaxis(idx, k, 0)
        ch = A[:-1, 1:-1, 1:-1] != A[1:, 1:-1, 1:-1]; w = np.argwhere(ch); i, j, l = w[:, 0], w[:, 1] + 1, w[:, 2] + 1
        q = np.stack([X[i, j - 1, l - 1], X[i, j, l - 1], X[i, j, l], X[i, j - 1, l]], 1); T += [q[:, [0, 1, 2]], q[:, [0, 2, 3]]]
    T = np.concatenate(T); fn = np.cross(P[T[:, 1]] - P[T[:, 0]], P[T[:, 2]] - P[T[:, 0]])
    fl = (fn * N[T].sum(1)).sum(1) < 0; T[fl] = T[fl][:, [0, 2, 1]]
    return P, N, T

SKIN, WHITE, BLACK, SHOE = (222, 214, 203), (214, 216, 220), (31, 31, 35), (20, 20, 22)
TIE, PULL = (20, 20, 23), (34, 46, 78)             # cravate noire, pull bleu marine
# les mocassins en premier : ils ont leur propre matière, plus brillante
parts = [(shoes, (-.21, -.02, -.12), (.21, .125, .24), .0044, SHOE), (head, (-.11, 1.53, -.13), (.11, 1.925, .125), .0075, SKIN),
         (shirt, (-.42, 1.24, -.14), (.42, 1.625, .13), .0080, WHITE), (tie, (-.05, 1.28, -.02), (.05, 1.60, .14), .0036, TIE),
         (pull, (-.42, 1.00, -.15), (.42, 1.62, .15), .0070, PULL), (trousers, (-.225, .00, -.145), (.225, 1.11, .14), .0120, BLACK), (crown, (-.10, 1.785, -.125), (.10, 1.925, .115), .0050, capcol)]
FEUILLES = [visor(), collar(1), collar(-1)]
# ce qui est caché sous un autre vêtement ou sous la biaude n'est pas gardé
hide = dict(shirt=lambda p: pull(p) < -.004, tie=lambda p: pull(p) < -.004, trousers=lambda p: pull(p) < -.012, head=lambda p: np.minimum(crown(p), shirt(p)) < -.005,
            pull=lambda p: (np.abs(p[:, 0]) > .20) | ((p[:, 2] < -.03) & (p[:, 1] > 1.25)), arm=lambda p: np.abs(p[:, 0]) < .44)
for s in (1, -1):
    box = lambda a, b: (np.minimum(np.array(a) * [s, 1, 1], np.array(b) * [s, 1, 1]), np.maximum(np.array(a) * [s, 1, 1], np.array(b) * [s, 1, 1]))
    parts += [(arm, *box((.27, 1.00, -.08), (.70, 1.44, .09)), .0125, WHITE), (hand, *box((.53, .83, -.06), (.82, 1.13, .10)), .0048, SKIN)]
MAT = dict(head=0, hand=0, shirt=1, arm=1, tie=2, pull=3, trousers=4, crown=5, shoes=6)      # matière : grain dessiné dans nuanceurs.js
P, N, C, T, Q, n = [], [], [], [], [], 0
for f, lo, hi, h, col in parts:
    p, nn, t = nets(f, lo, hi, h)
    if f.__name__ in hide:
        t = t[~hide[f.__name__](p)[t].all(1)]; u, inv = np.unique(t, return_inverse=True); p, nn, t = p[u], nn[u], inv.reshape(-1, 3)
    print(f.__name__, len(p), len(t), p.min(0).round(3), p.max(0).round(3))
    P.append(p); N.append(nn); C.append(col(p) if callable(col) else np.tile(np.array(col, 'u1'), (len(p), 1))); T.append(t + n); Q.append(np.full(len(p), MAT[f.__name__])); n += len(p)
T_cuir = T[0].size
for (p, nn, t, c), k in zip(FEUILLES, (7, 1, 1)): Q.append(np.full(len(p), k)); P.append(p); N.append(nn); C.append(c); T.append(t + n); n += len(p)
P, N, C, T, Q = map(np.concatenate, (P, N, C, T, Q))
assert n < 65536 and np.isfinite(P).all() and (T >= 0).all()
# emblème : petite pièce courbe posée sur le devant de la casquette, image dessinée dans nuanceurs.js
gu, gv = np.meshgrid(np.linspace(0, 1, 17), np.linspace(0, 1, 15)); EW, EH, EY = .066, .054, 1.864
E = np.stack([(gu.ravel() - .5) * EW, EY + (gv.ravel() - .5) * EH, np.full(gu.size, .115)], 1)
for _ in range(60): E[:, 2] -= crown(E) * .8
e_ = 5e-4; EN = np.stack([crown(E + e_ * np.eye(3)[k]) - crown(E - e_ * np.eye(3)[k]) for k in range(3)], 1); EN /= np.linalg.norm(EN, axis=1, keepdims=True); E += EN * .0011
i0 = (np.arange(14)[:, None] * 17 + np.arange(16)[None]).ravel(); EI = np.stack([i0, i0 + 1, i0 + 18, i0, i0 + 18, i0 + 17], 1).ravel()
emb = dict(p=E.round(5).ravel().tolist(), n=EN.round(3).ravel().tolist(), uv=np.stack([gu.ravel(), gv.ravel()], 1).round(4).ravel().tolist(), i=EI.tolist())
b = lambda a: base64.b64encode(a.tobytes()).decode()
json.dump(dict(info='Mannequin neutre, modelé par mannequin.py pour Ma Biaude', n=n, ech=2 / 32767, cuir=int(T_cuir), emb=emb,
    p=b(np.round(P / 2 * 32767).astype('<i2')), nor=b(np.round(N * 127).astype('i1')), c=b(C), m=b(Q.astype('u1')), i=b(T.astype('<u2'))), open(sys.argv[1], 'w'))
print('total', n, len(T))
