<?php

declare(strict_types=1);

namespace OffreGen\Compte;

/**
 * Les conditions générales en vigueur (templates/juridique/conditions.html.twig). L'écran de création du compte les
 * fait accepter ; le compte en garde la version et le moment (Xavier, 2026-12-04) : c'est à XtraDev de prouver, en cas
 * de litige, ce que le client a accepté.
 */
final class ConditionsGenerales
{
    /**
     * La date du texte, celle que la page affiche. Un texte modifié en prend une nouvelle : ConditionsGeneralesTest
     * tient l'empreinte de chaque version et refuse un texte qui garde l'ancienne.
     */
    public const VERSION = '2026-12-06';
}
