"""Images des PDF de la maquette, tirées des PDF produits par _controle/pdf.php.

- pdf-<métier>.jpg et pdf-<métier>-dicte.jpg : le haut de la première page, coupé juste avant le bloc des totaux
  (position lue dans pdf/positions.json). C'est ce que montre la fenêtre d'essai : le fichier ne contient ni le total,
  ni les conditions, ni la signature. Sans filigrane depuis le troisième passage (il gênait la lecture).
- pdf-entier-peintre.jpg : la page entière, pour la planche.
- pdf-neuf-modeles.jpg : les neuf pages côte à côte, pour la planche.

Usage (Windows, PyMuPDF) : python _controle/pdf_images.py
"""
import json
import os
import sys

import pymupdf

sys.stdout.reconfigure(encoding='utf-8')
ICI = os.path.dirname(os.path.abspath(__file__))
PDF = os.path.join(ICI, 'pdf')
IMG = os.path.join(ICI, '..', 'MAQUETTE-site-vente-img')
LARGEUR = 900

with open(os.path.join(PDF, 'positions.json'), encoding='utf-8') as f:
    positions = json.load(f)

total = 0
for nom, p in positions.items():
    page = pymupdf.open(os.path.join(PDF, nom + '.pdf'))[0]
    bas = p['totaux_haut'] - 5
    z = LARGEUR / page.rect.width
    pix = page.get_pixmap(matrix=pymupdf.Matrix(z, z), clip=pymupdf.Rect(0, 0, page.rect.width, bas), alpha=False)
    cible = os.path.join(IMG, 'pdf-' + nom + '.jpg')
    pix.save(cible, jpg_quality=68)
    total += os.path.getsize(cible)
    print('pdf-%s.jpg : %d x %d, %d Ko, coupé à %.0f pt sur %.0f' % (nom, pix.width, pix.height, os.path.getsize(cible) // 1024, bas, page.rect.height))
print('aperçus : %d fichiers, %d Ko' % (len(positions), total // 1024))

# La page entière du peintre, telle que le client la reçoit.
doc = pymupdf.open(os.path.join(PDF, 'peintre.pdf'))
z = 1000 / doc[0].rect.width
pix = doc[0].get_pixmap(matrix=pymupdf.Matrix(z, z), alpha=False)
pix.save(os.path.join(IMG, 'pdf-entier-peintre.jpg'), jpg_quality=74)
print('pdf-entier-peintre.jpg : %d x %d, %d Ko' % (pix.width, pix.height, os.path.getsize(os.path.join(IMG, 'pdf-entier-peintre.jpg')) // 1024))

# Les neuf modèles, un par métier : le haut de chaque page.
# Les neuf du bâtiment et de l'extérieur : la grille fait 3 x 3 (les prestations, ajoutées le 2026-12-02, n'y entrent pas).
metiers = [n for n in positions if not n.endswith('-dicte')][:9]
L, H, M = 500, 420, 14
planche = pymupdf.open()
feuille = planche.new_page(width=3 * L + 4 * M, height=3 * H + 4 * M)
feuille.draw_rect(feuille.rect, color=None, fill=(0.86, 0.85, 0.80))
for i, nom in enumerate(metiers):
    src = pymupdf.open(os.path.join(PDF, nom + '.pdf'))
    x, y = M + (i % 3) * (L + M), M + (i // 3) * (H + M)
    feuille.draw_rect(pymupdf.Rect(x, y, x + L, y + H), color=None, fill=(1, 1, 1))
    feuille.show_pdf_page(pymupdf.Rect(x, y, x + L, y + H), src, 0, clip=pymupdf.Rect(0, 0, 595.28, 595.28 * H / L))
pix = feuille.get_pixmap(matrix=pymupdf.Matrix(1, 1), alpha=False)
pix.save(os.path.join(IMG, 'pdf-neuf-modeles.jpg'), jpg_quality=74)
print('pdf-neuf-modeles.jpg : %d x %d, %d Ko' % (pix.width, pix.height, os.path.getsize(os.path.join(IMG, 'pdf-neuf-modeles.jpg')) // 1024))
