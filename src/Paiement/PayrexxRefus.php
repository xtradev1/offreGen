<?php

declare(strict_types=1);

namespace OffreGen\Paiement;

/** Payrexx a refusé l'appel, ou n'a pas répondu. Le code est le statut HTTP (0 sans réponse). */
final class PayrexxRefus extends \RuntimeException
{
}
