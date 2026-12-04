<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotSecondFacteur;
use OffreGen\Donnees\Dates;
use OTPHP\TOTP;
use ParagonIE\ConstantTime\Base32;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Le second facteur des comptes d'équipe (docs/plans/2026-12-02_second-facteur/SPEC.md et PLAN.md, lot 2) : code à
 * 6 chiffres d'une application du téléphone (TOTP, 30 secondes, un pas d'écart permis de chaque côté), codes de secours
 * à usage unique, appareil retenu 60 jours, interrupteur général et dispense par compte, réglés dans la base.
 *
 * Les artisans ne passent jamais par ici : exige() ne vaut que pour l'administrateur, le modérateur et le commercial.
 */
final class SecondFacteur
{
    public const PAS_SECONDES = 30;
    public const ECART_PAS = 1;
    public const CODES_SECOURS = 10;
    public const JOURS_APPAREIL = 60;
    public const ATTENTE_MINUTES = 10;
    /** À ce nombre de codes de secours restants ou moins, la rubrique « Sécurité » rappelle d'en tirer d'autres. */
    public const RAPPEL_CODES = 2;
    public const TEMOIN = 'dicta_appareil';
    /**
     * Codes faux du compte, d'affilée (sur 24 heures) => minutes de blocage. Xavier, 2026-12-02 : « 3 codes 5 minutes,
     * 5 codes faux, ça fait un quart d'heure. Puis après, ben, ça augmente. » Un code juste remet le compte à zéro.
     */
    public const PALIERS = [3 => 5, 5 => 15, 7 => 60, 9 => 240, 11 => 1440];
    private const FENETRE_ECHECS_HEURES = 24;

    /** Sans 0, O, 1 ni I : un code de secours se recopie depuis un papier. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const LONGUEUR_SECOURS = 10;
    private const EMETTEUR = 'Dicta';

    private ?Coffre $coffre = null;

    /**
     * @param \Closure(): Coffre $fabriqueCoffre lue au premier usage : un site sans SECOND_FACTEUR_CLE, interrupteur coupé, marche
     */
    public function __construct(
        private readonly DepotSecondFacteur $depot,
        private readonly DepotArtisans $artisans,
        private readonly \Closure $fabriqueCoffre,
        private readonly ClockInterface $horloge,
        private readonly bool $temoinSecurise = true,
    ) {
    }

    /**
     * Le témoin de l'appareil part en Secure dès que le site est en HTTPS (APP_URL), comme celui de la session : rien
     * n'appelle Response::prepare, qui l'aurait déduit de la requête (revue du 2026-12-02, I1 ; H3 du 2026-11-18).
     */
    public function temoinSecurise(): bool
    {
        return $this->temoinSecurise;
    }

    /** Le compte doit-il taper un code pour ouvrir sa session sur cet appareil ? */
    public function exige(int $artisanId, Request $requete): bool
    {
        $artisan = $this->artisans->parId($artisanId);
        if ($artisan === null || !self::equipe($artisan) || !$this->depot->interrupteur()) {
            return false;
        }
        if (($this->depot->etat($artisanId)['dispense'] ?? 0) === 1) {
            return false;
        }
        return !$this->appareilRetenu($requete, $artisanId, $artisan['version_session']);
    }

    /** @param array{administrateur: int, role: string|null} $artisan */
    public static function equipe(array $artisan): bool
    {
        return $artisan['administrateur'] === 1 || in_array(Role::tryFrom((string) $artisan['role']), [Role::Moderateur, Role::Commercial], true);
    }

    public function interrupteurAllume(): bool
    {
        return $this->depot->interrupteur();
    }

    public function installe(int $artisanId): bool
    {
        return ($this->depot->etat($artisanId)['cle'] ?? null) !== null;
    }

    public function dispense(int $artisanId): bool
    {
        return ($this->depot->etat($artisanId)['dispense'] ?? 0) === 1;
    }

    /** Une clé neuve de 160 bits (RFC 4226), en base32 sans remplissage : 32 caractères. */
    public function nouvelleCle(): string
    {
        return rtrim(Base32::encodeUpper(random_bytes(20)), '=');
    }

    /** L'adresse otpauth:// que lit l'application du téléphone, dans le QR code. */
    public function lienApplication(string $cle, string $courriel): string
    {
        if ($courriel === '') {
            throw new \InvalidArgumentException('Compte sans courriel : pas de lien pour l\'application.');
        }
        $totp = $this->totp($cle);
        $totp->setLabel($courriel);
        $totp->setIssuer(self::EMETTEUR);
        return $totp->getProvisioningUri();
    }

    /** Le QR code en SVG, à mettre tel quel dans la page : la CSP refuse les images data:. */
    public function qrSvg(string $lienApplication): string
    {
        return (new SvgWriter())->write(new QrCode(data: $lienApplication, size: 240, margin: 8), null, null, [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true])->getString();
    }

    /**
     * Premier code juste avec la clé neuve : la clé est chiffrée et rangée, dix codes de secours sont tirés.
     *
     * @return list<string>|null les codes de secours à montrer une fois ; null si le code est faux
     */
    public function confirmerInstallation(int $artisanId, string $cle, string $code): ?array
    {
        $pas = $this->pasDuCode($cle, $code, null);
        if ($pas === null) {
            return null;
        }
        $rangee = $this->ranger($cle);
        // La clé et ses codes ensemble, ou rien ; et jamais par-dessus une clé déjà installée.
        return $this->depot->transaction(function () use ($artisanId, $rangee, $pas): array {
            if (!$this->depot->poserPremiereCle($artisanId, $rangee, $pas, $this->horloge->now())) {
                throw new \DomainException('Second facteur déjà installé sur ce compte.');
            }
            return $this->regenererCodes($artisanId);
        });
    }

    /** Le code de l'application du compte. Un code déjà accepté, ou plus ancien que le dernier accepté, est refusé. */
    public function verifierCode(int $artisanId, string $code): bool
    {
        $etat = $this->depot->etat($artisanId);
        if ($etat === null || $etat['cle'] === null) {
            return false;
        }
        $pas = $this->pasDuCode($this->lire($etat['cle']), $code, $etat['pas']);
        return $pas !== null && $this->depot->avancerPas($artisanId, $pas);
    }

    /** Le code d'une clé pas encore rangée (installation, nouveau téléphone). */
    public function verifierCodeAvecCle(string $cle, string $code): bool
    {
        return $this->pasDuCode($cle, $code, null) !== null;
    }

    public function utiliserCodeSecours(int $artisanId, string $code): bool
    {
        $propre = self::codeSecoursPropre($code);
        return $propre !== null && $this->depot->utiliserCode($artisanId, $this->coffre()->empreinte($propre), $this->horloge->now());
    }

    public function codesRestants(int $artisanId): int
    {
        return $this->depot->codesRestants($artisanId);
    }

    /**
     * Dix codes neufs ; les anciens, utilisés ou non, ne valent plus rien.
     *
     * @return list<string> au format XXXXX-XXXXX, à montrer une seule fois
     */
    public function regenererCodes(int $artisanId): array
    {
        $codes = [];
        $empreintes = [];
        for ($i = 0; $i < self::CODES_SECOURS; $i++) {
            $brut = '';
            for ($j = 0; $j < self::LONGUEUR_SECOURS; $j++) {
                $brut .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $codes[] = substr($brut, 0, 5) . '-' . substr($brut, 5);
            $empreintes[] = $this->coffre()->empreinte($brut);
        }
        $this->depot->remplacerCodes($artisanId, $empreintes, $this->horloge->now());
        return $codes;
    }

    /** Nouveau téléphone : la nouvelle clé remplace l'ancienne si son premier code est juste. */
    public function changerCle(int $artisanId, string $cle, string $code): bool
    {
        $pas = $this->pasDuCode($cle, $code, null);
        if ($pas === null) {
            return false;
        }
        $this->depot->poserCle($artisanId, $this->ranger($cle), $pas, $this->horloge->now());
        return true;
    }

    /** « Se souvenir de cet appareil » : le témoin à poser sur la réponse. Vaut tant que le mot de passe ne change pas. */
    public function retenirAppareil(int $artisanId, int $versionSession, string $navigateur = ''): Cookie
    {
        $selecteur = self::aleatoire(12);
        $validateur = self::aleatoire(32);
        $maintenant = $this->horloge->now();
        $expire = $maintenant->modify('+' . self::JOURS_APPAREIL . ' days');
        $this->depot->retenir($artisanId, $selecteur, $this->coffre()->empreinte($validateur), $versionSession, self::libelleAppareil($navigateur), $expire, $maintenant);
        return Cookie::create(self::TEMOIN, $selecteur . '.' . $validateur, $expire, '/', null, $this->temoinSecurise, true, false, Cookie::SAMESITE_LAX);
    }

    public function appareilRetenu(Request $requete, int $artisanId, int $versionSession): bool
    {
        $valeur = $requete->cookies->get(self::TEMOIN);
        if (!is_string($valeur) || preg_match('/^([A-Za-z0-9_-]{16})\.([A-Za-z0-9_-]{43})$/', $valeur, $m) !== 1) {
            return false;
        }
        $appareil = $this->depot->appareil($m[1]);
        return $appareil !== null
            && $appareil['artisan_id'] === $artisanId
            && $appareil['version_session'] === $versionSession
            && Dates::depuisBase($appareil['expire_le']) > $this->horloge->now()
            && hash_equals($appareil['empreinte'], $this->coffre()->empreinte($m[2]));
    }

    /** @return list<array{appareil: string, jusqu_au: \DateTimeImmutable}> les appareils qui entrent encore sans code */
    public function appareils(int $artisanId): array
    {
        $artisan = $this->artisans->parId($artisanId);
        if ($artisan === null) {
            return [];
        }
        return array_map(
            static fn (array $a): array => ['appareil' => $a['appareil'] !== '' ? $a['appareil'] : 'Appareil inconnu', 'jusqu_au' => Dates::depuisBase($a['expire_le'])],
            $this->depot->appareils($artisanId, $artisan['version_session'], $this->horloge->now()),
        );
    }

    /**
     * Ce que montrent la rubrique « Sécurité » et la fiche d'un membre (écrans e5 et e6).
     *
     * @return array{installe_le: \DateTimeImmutable|null, dernier_code: \DateTimeImmutable|null, codes: int, dernier_secours: \DateTimeImmutable|null, dispense: bool}
     */
    public function resume(int $artisanId): array
    {
        $etat = $this->depot->etat($artisanId);
        $secours = $this->depot->dernierSecours($artisanId);
        return [
            'installe_le' => $etat === null || $etat['cle'] === null || $etat['le'] === null ? null : Dates::depuisBase($etat['le']),
            // Le pas du dernier code accepté dit quand il a servi, à 30 secondes près.
            'dernier_code' => $etat === null || $etat['cle'] === null || $etat['pas'] === null ? null : (new \DateTimeImmutable('@' . ($etat['pas'] * self::PAS_SECONDES)))->setTimezone(new \DateTimeZone('UTC')),
            'codes' => $this->depot->codesRestants($artisanId),
            'dernier_secours' => $secours === null ? null : Dates::depuisBase($secours),
            'dispense' => ($etat['dispense'] ?? 0) === 1,
        ];
    }

    /** « iPhone, Safari » : ce qu'on lit d'un navigateur, assez pour reconnaître son appareil, rien de plus. */
    public static function libelleAppareil(string $navigateur): string
    {
        $systeme = match (true) {
            str_contains($navigateur, 'iPhone') => 'iPhone',
            str_contains($navigateur, 'iPad') => 'iPad',
            str_contains($navigateur, 'Android') => 'Android',
            str_contains($navigateur, 'Windows') => 'PC',
            str_contains($navigateur, 'Macintosh') => 'Mac',
            str_contains($navigateur, 'Linux') => 'Linux',
            default => '',
        };
        $programme = match (true) {
            str_contains($navigateur, 'Edg/') || str_contains($navigateur, 'EdgiOS') || str_contains($navigateur, 'EdgA') => 'Edge',
            str_contains($navigateur, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($navigateur, 'Firefox') || str_contains($navigateur, 'FxiOS') => 'Firefox',
            str_contains($navigateur, 'Chrome') || str_contains($navigateur, 'CriOS') => 'Chrome',
            str_contains($navigateur, 'Safari') => 'Safari',
            default => '',
        };
        return implode(', ', array_filter([$systeme, $programme], static fn (string $m): bool => $m !== ''));
    }

    public function oublierAppareils(int $artisanId): int
    {
        return $this->depot->oublierAppareils($artisanId);
    }

    /** Clé, codes et appareils effacés, sessions du compte fermées : il réinstalle à sa connexion suivante. */
    public function reinitialiser(int $artisanId): void
    {
        $this->depot->effacer($artisanId);
    }

    public function dispenser(int $artisanId, bool $dispense): void
    {
        $artisan = $this->artisans->parId($artisanId);
        if ($artisan === null || !self::equipe($artisan)) {
            throw new \InvalidArgumentException("Ce compte n'est pas un compte d'équipe : il n'a pas de second facteur.");
        }
        $this->depot->dispenser($artisanId, $dispense);
    }

    /**
     * La fin du blocage du compte après des codes faux ; null s'il n'est pas bloqué. Le blocage part du code faux qui a
     * atteint le dernier palier : entre deux paliers, les codes faux se comptent sans rebloquer (sinon le palier suivant
     * ne s'atteindrait jamais).
     */
    public function bloqueJusqua(int $artisanId): ?\DateTimeImmutable
    {
        $maintenant = $this->horloge->now();
        $depuis = $maintenant->modify('-' . self::FENETRE_ECHECS_HEURES . ' hours');
        $nombre = $this->depot->echecs($artisanId, $depuis)['nombre'];
        $palier = 0;
        foreach (array_keys(self::PALIERS) as $seuil) {
            if ($nombre >= $seuil) {
                $palier = $seuil;
            }
        }
        if ($palier === 0) {
            return null;
        }
        $debut = $this->depot->echecNumero($artisanId, $depuis, $palier);
        if ($debut === null) {
            return null;
        }
        $fin = Dates::depuisBase($debut)->modify('+' . self::PALIERS[$palier] . ' minutes');
        return $fin > $maintenant ? $fin : null;
    }

    /**
     * Un code faux de plus.
     *
     * @return array{nombre: int, minutes: int}|null le blocage qui commence si ce code faux atteint un palier
     */
    public function noterEchec(int $artisanId): ?array
    {
        $maintenant = $this->horloge->now();
        $this->depot->noterEchec($artisanId, $maintenant);
        $nombre = $this->depot->echecs($artisanId, $maintenant->modify('-' . self::FENETRE_ECHECS_HEURES . ' hours'))['nombre'];
        return isset(self::PALIERS[$nombre]) ? ['nombre' => $nombre, 'minutes' => self::PALIERS[$nombre]] : null;
    }

    public function effacerEchecs(int $artisanId): void
    {
        $this->depot->effacerEchecs($artisanId);
    }

    /** Les minutes de blocage pour ce nombre de codes faux : celles du plus haut palier atteint, 0 sous le premier. */
    public static function minutesPour(int $nombre): int
    {
        $minutes = 0;
        foreach (self::PALIERS as $seuil => $duree) {
            if ($nombre >= $seuil) {
                $minutes = $duree;
            }
        }
        return $minutes;
    }

    /** « 5 minutes », « 1 heure », « 24 heures » : arrondi au-dessus. */
    public static function duree(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes . "\u{00A0}minute" . ($minutes > 1 ? 's' : '');
        }
        $heures = (int) ceil($minutes / 60);
        return $heures . "\u{00A0}heure" . ($heures > 1 ? 's' : '');
    }

    /** @return bool false si la ligne de l'interrupteur manque dans la base */
    public function basculer(bool $allume): bool
    {
        return $this->depot->basculer($allume, $this->horloge->now());
    }

    /** Les autres sessions du compte tombent et ses appareils retenus sont oubliés ; rend le nouveau numéro de session. */
    public function fermerAutresSessions(int $artisanId): int
    {
        $this->depot->oublierAppareils($artisanId);
        return $this->depot->avancerVersion($artisanId);
    }

    public function dispenses(): int
    {
        return $this->depot->dispenses();
    }

    /**
     * Le pas de 30 secondes dont ce code est le bon, dans l'écart permis, et après $apres ; null sinon.
     * Comparaison à temps constant sur chaque pas.
     */
    private function pasDuCode(string $cle, string $code, ?int $apres): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }
        $totp = $this->totp($cle);
        $actuel = intdiv($this->horloge->now()->getTimestamp(), self::PAS_SECONDES);
        $trouve = null;
        for ($pas = max(0, $actuel - self::ECART_PAS); $pas <= $actuel + self::ECART_PAS; $pas++) {
            if (($apres === null || $pas > $apres) && hash_equals($totp->at($pas * self::PAS_SECONDES), $code) && $trouve === null) {
                $trouve = $pas;
            }
        }
        return $trouve;
    }

    private function totp(string $cle): TOTP
    {
        if ($cle === '') {
            throw new \LogicException('Clé TOTP vide.');
        }
        return TOTP::createFromSecret($cle, $this->horloge);
    }

    /** Majuscules, sans espaces ni tirets ; null si ce n'est pas un code de secours possible. */
    private static function codeSecoursPropre(string $code): ?string
    {
        $propre = strtoupper(preg_replace('/[\s-]+/', '', $code) ?? '');
        return preg_match('/^[' . self::ALPHABET . ']{' . self::LONGUEUR_SECOURS . '}$/', $propre) === 1 ? $propre : null;
    }

    /** La clé chiffrée, en base64 : la colonne ne reçoit que des caractères sûrs, quel que soit le jeu de la connexion. */
    private function ranger(string $cle): string
    {
        return base64_encode($this->coffre()->chiffrer($cle));
    }

    private function lire(string $rangee): string
    {
        $chiffre = base64_decode($rangee, true);
        if ($chiffre === false) {
            throw new \RuntimeException('Clé du second facteur abîmée en base.');
        }
        return $this->coffre()->dechiffrer($chiffre);
    }

    private function coffre(): Coffre
    {
        return $this->coffre ??= ($this->fabriqueCoffre)();
    }

    /** @param positive-int $octets */
    private static function aleatoire(int $octets): string
    {
        return rtrim(strtr(base64_encode(random_bytes($octets)), '+/', '-_'), '=');
    }
}
