"""Assemble une maquette : style de page de la v1 + un fichier « corps » (style d'ajout, body, script).
Usage : python assembler_v3.py <dossier du chantier> <corps.html> <fichier de sortie> <titre>"""
import io, re, sys
D, corps, sortie, titre = sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4]
v1 = io.open(D + '/MAQUETTE-relances.html', encoding='utf-8', newline='').read()
# Le style de la page v1 (le premier bloc <style>, sans le kit), repris tel quel.
m = re.search(r'<style>\n(.*?)</style>', v1, re.S)
assert m and 'data-mk-kit' not in m.group(0)
css = m.group(1)
c = io.open(corps, encoding='utf-8').read().replace('\r\n', '\n')
tete = ('<!doctype html>\n<html lang="fr-CH">\n<head>\n<meta charset="utf-8">\n'
        '<meta name="viewport" content="width=device-width, initial-scale=1">\n'
        '<title>' + titre + '</title>\n<style>\n' + css + '</style>\n')
t = tete + c
# Espaces insécables dans les nombres du texte (corps HTML, hors style et script).
NB = chr(160)
debut = t.index('<body>'); fin = t.index('<script>', debut)
corps_html = re.sub(r'(?<![\d.,])(\d{1,3}) (\d{3})(?!\d)', lambda x: x.group(1) + NB + x.group(2), t[debut:fin])
corps_html = re.sub(r'(\d) %', lambda x: x.group(1) + NB + '%', corps_html)
t = t[:debut] + corps_html + t[fin:]
for car in (chr(0xfeff), chr(8212), chr(8211)):
    assert car not in t, hex(ord(car))
assert ('&' + 'mdash;') not in t
io.open(D + '/' + sortie, 'w', encoding='utf-8', newline='').write(t)
print('ecrit', sortie, len(t), 'caracteres,', t.count('\n'), 'lignes')
