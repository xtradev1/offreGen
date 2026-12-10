# -*- coding: utf-8 -*-
"""Serveur SMTP de poche pour le prototype : accepte tout courriel sur localhost:2525 et l'écrit en .eml dans
~/offreGen-lot14/var/courriels-recus. Rien ne part. Sert à faire suivre à l'application le chemin de la production
(MESSAGERIE=smtp) sans envoyer quoi que ce soit. Usage : python3 vrai-smtp.py"""
import pathlib, socketserver, time, uuid

DOSSIER = pathlib.Path.home() / 'offreGen-lot14/var/courriels-recus'
DOSSIER.mkdir(parents=True, exist_ok=True)


class Session(socketserver.StreamRequestHandler):
    def dire(self, ligne):
        self.wfile.write((ligne + '\r\n').encode())

    def handle(self):
        self.dire('220 localhost poche')
        donnees = None
        while True:
            brut = self.rfile.readline()
            if not brut:
                return
            if donnees is not None:
                if brut in (b'.\r\n', b'.\n'):
                    nom = time.strftime('%Y%m%d-%H%M%S') + '-' + uuid.uuid4().hex[:8] + '.eml'
                    (DOSSIER / nom).write_bytes(b''.join(donnees))
                    donnees = None
                    self.dire('250 OK')
                else:
                    donnees.append(brut[1:] if brut.startswith(b'..') else brut)
                continue
            commande = brut.decode(errors='replace').strip().upper()
            if commande.startswith('EHLO'):
                self.wfile.write(b'250-localhost\r\n250 8BITMIME\r\n')
            elif commande.startswith('DATA'):
                donnees = []
                self.dire('354 Fin par un point seul')
            elif commande.startswith('QUIT'):
                self.dire('221 Au revoir')
                return
            else:
                self.dire('250 OK')


class Serveur(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True


Serveur(('127.0.0.1', 2525), Session).serve_forever()
