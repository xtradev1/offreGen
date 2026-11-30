"""Pose la page publique dans le dossier du chantier, avec les espaces insécables des nombres. Usage : python poser_page.py <page-suivi.html> <sortie>"""
import io, re, sys
t = io.open(sys.argv[1], encoding='utf-8').read().replace('\r\n', '\n')
NB = chr(160)
debut = t.index('<body>'); fin = t.index('<script>', debut)
c = re.sub(r'(?<![\d.,])(\d{1,3}) (\d{3})(?!\d)', lambda x: x.group(1) + NB + x.group(2), t[debut:fin])
c = re.sub(r'(\d) %', lambda x: x.group(1) + NB + '%', c)
t = t[:debut] + c + t[fin:]
for car in (chr(0xfeff), chr(8212), chr(8211)):
    assert car not in t
io.open(sys.argv[2], 'w', encoding='utf-8', newline='').write(t)
print('ok')
