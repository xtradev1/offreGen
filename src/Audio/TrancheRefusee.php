<?php

declare(strict_types=1);

namespace OffreGen\Audio;

/**
 * Un paquet ou un assemblage de tranches refusé (envoi pendant la dictée). Le code est le statut HTTP à rendre :
 * 409 une tranche manque, 413 un plafond est dépassé, 422 l'entrée est fausse.
 */
final class TrancheRefusee extends \RuntimeException
{
}
