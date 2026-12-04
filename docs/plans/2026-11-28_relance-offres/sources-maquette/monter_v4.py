"""Monte v4-corps.html : le style et le script de v3-corps.html, la page de v4-page.html, le style d'ajout de la v4.
Le script est ensuite retouché à la main (Edit) dans v4-corps.html.
Usage : python monter_v4.py <v3-corps.html> <v4-page.html> <v4-corps.html>"""
import io, sys
v3 = io.open(sys.argv[1], encoding='utf-8').read().replace('\r\n', '\n')
page = io.open(sys.argv[2], encoding='utf-8').read().replace('\r\n', '\n')
AJOUT = """/* Ajouts de la v4 : le jaune, le courriel hors du téléphone, la vie d'une offre. */
:root { --jaune: #A87900; }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) { --jaune: #F0B860; } }
:root[data-theme="dark"] { --jaune: #F0B860; }
.ocard.due-j { border: 2px solid var(--jaune); }
.btn[data-gris] { opacity: .45; }
.courriel { background: var(--carte); border: 1px solid var(--trait); border-radius: 12px; padding: 12px 14px; display: grid; gap: 6px; font-size: 14px; box-sizing: border-box; width: 100%; max-width: 360px; min-width: 0; }
.courriel p { margin: 0; }
.courriel .c-tete { color: var(--doux); font-size: 12.5px; }
.courriel .c-objet { font: 700 15.5px "Archivo", system-ui, sans-serif; }
.courriel ul { margin: 0; padding: 0; list-style: none; display: grid; gap: 6px; font-size: 14px; }
.courriel ul li { margin: 0; display: grid; gap: 1px; }
.courriel li small { color: var(--doux); font-size: 13px; }
.courriel .c-titre { margin-top: 6px; font: 700 12px "Archivo", system-ui, sans-serif; letter-spacing: .06em; text-transform: uppercase; color: var(--doux); }
.courriel .c-pied { margin-top: 4px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
.vie { list-style: none; margin: 14px 0; padding: 0; display: grid; gap: 6px; max-width: 780px; }
.vie li { display: grid; grid-template-columns: 116px 108px minmax(0, 1fr); gap: 10px; align-items: baseline; padding: 8px 12px; border: 1px solid var(--trait); border-radius: 10px; background: var(--carte); font-size: 14.5px; }
@media (max-width: 620px) { .vie li { grid-template-columns: minmax(0, 1fr); gap: 4px; } }
"""
fin_style = v3.index('</style>')
debut_script = v3.index('<script>')
t = v3[:fin_style] + AJOUT + '</style>\n</head>\n' + page.rstrip('\n') + '\n\n' + v3[debut_script:]
io.open(sys.argv[3], 'w', encoding='utf-8', newline='\n').write(t)
print('ok', len(t))
