<?php

declare(strict_types=1);

namespace OffreGen\Systeme;

/**
 * Une messagerie qui sait joindre un fichier à un courriel mis en forme (chantier 2026-11-27_site-vente) : l'offre en
 * PDF que le visiteur de la page de vente demande à recevoir. À part de MessagerieMiseEnForme : aucun autre courriel
 * de l'application ne porte de pièce jointe.
 */
interface MessageriePieces extends MessagerieMiseEnForme
{
    /**
     * @param string $nomPiece le nom du fichier joint, tel que le destinataire le lit
     * @param string $contenu les octets d'un PDF
     * @param string|null $repondreA l'adresse où arrive une réponse (en-tête Reply-To) ; null : l'expéditeur
     */
    public function envoyerAvecPiece(string $destinataire, string $sujet, string $texte, string $html, string $nomPiece, string $contenu, ?string $repondreA = null): void;
}
