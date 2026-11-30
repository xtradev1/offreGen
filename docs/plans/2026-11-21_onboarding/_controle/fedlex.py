# -*- coding: utf-8 -*-
"""Télécharge la dernière version consolidée française (HTML) de quatre textes sur Fedlex et en sort des articles.
Usage : python fedlex.py <dossier de sortie>"""
import html
import json
import pathlib
import re
import sys
import urllib.parse
import urllib.request

SORTIE = pathlib.Path(sys.argv[1])
SORTIE.mkdir(parents=True, exist_ok=True)
TEXTES = {
    'LCD': ('eli/cc/1988/223_223_223', ['art_3']),
    'LPD': ('eli/cc/2022/491', ['art_6', 'art_9', 'art_19']),
    'CO': ('eli/cc/27/317_321_377', ['art_40_a']),
    'OIP': ('eli/cc/1978/2081_2081_2081', ['art_2', 'art_16']),
}
REQUETE = """PREFIX jolux: <http://data.legilux.public.lu/resource/ontology/jolux#>
SELECT ?d ?url WHERE {
  ?conso jolux:isMemberOf <https://fedlex.data.admin.ch/%s> ;
         jolux:dateApplicability ?d ;
         jolux:isRealizedBy ?expr .
  ?expr jolux:language <http://publications.europa.eu/resource/authority/language/FRA> ;
        jolux:isEmbodiedBy ?manif .
  ?manif jolux:isExemplifiedBy ?url .
  FILTER(CONTAINS(STR(?url), "html"))
  FILTER(?d <= "2026-11-28"^^<http://www.w3.org/2001/XMLSchema#date>)
} ORDER BY DESC(?d) LIMIT 1"""


def lire(url, donnees=None, entetes=None):
    r = urllib.request.Request(url, data=donnees, headers=dict({'User-Agent': 'lecteur-fedlex'}, **(entetes or {})))
    with urllib.request.urlopen(r, timeout=90) as f:
        return f.read()


for nom, (eli, articles) in TEXTES.items():
    corps = urllib.parse.urlencode({'query': REQUETE % eli}).encode()
    rep = json.loads(lire('https://fedlex.data.admin.ch/sparqlendpoint', corps, {'Accept': 'application/sparql-results+json'}))
    lignes = rep['results']['bindings']
    if not lignes:
        print(nom, ': aucune version trouvée')
        continue
    etat, url = lignes[0]['d']['value'], lignes[0]['url']['value']
    page = lire(url).decode('utf-8', 'replace')
    (SORTIE / (nom + '.html')).write_text(page, encoding='utf-8')
    print('=====', nom, '| état du', etat, '|', url, '|', len(page), 'caractères')
    for art in articles:
        m = re.search(r'<article id="%s">(.*?)</article>' % art, page, re.S)
        if not m:
            print('--', art, ': introuvable')
            continue
        texte = re.sub(r'<sup>.*?</sup>', '', m.group(1), flags=re.S)
        texte = re.sub(r'</(p|dd|dt|h6|div)>', '\n', texte)
        texte = html.unescape(re.sub(r'<[^>]+>', ' ', texte))
        texte = '\n'.join(' '.join(l.split()) for l in texte.split('\n') if l.strip())
        (SORTIE / ('%s-%s.txt' % (nom, art))).write_text(texte, encoding='utf-8')
        print('--', art, ':', len(texte), 'caractères')
