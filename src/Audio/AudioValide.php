<?php

declare(strict_types=1);

namespace OffreGen\Audio;

use Symfony\Component\HttpFoundation\File\File;

final readonly class AudioValide
{
    public function __construct(
        public string $mime,
        public string $extension,
        public int $taille,
        public File $fichier,
    ) {
    }
}
