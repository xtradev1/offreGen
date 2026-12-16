<?php

declare(strict_types=1);

namespace OffreGen\Compte;

use OffreGen\Affiche\Parcours;
use OffreGen\Audio\AudioRefuse;
use OffreGen\Audio\StockageAudio;
use OffreGen\Audio\Uuid;
use OffreGen\Audio\ValidateurAudio;
use OffreGen\Catalogue\CatalogueFictif;
use OffreGen\Donnees\Base;
use OffreGen\Donnees\DepotArtisans;
use OffreGen\Donnees\DepotEnregistrements;
use OffreGen\Donnees\DepotEquipe;
use OffreGen\Donnees\DepotEssaisSite;
use OffreGen\Donnees\DepotOffres;
use OffreGen\Donnees\DepotProduits;
use OffreGen\Donnees\DepotReglages;
use OffreGen\Donnees\FileTraitement;
use OffreGen\Donnees\Portee;
use OffreGen\Donnees\Statut;
use OffreGen\Offre\Options;
use OffreGen\Offre\Piece;
use OffreGen\Offre\Rabais;
use OffreGen\Offre\Totaux;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * L'essai sans compte de la page de vente (chantier 2026-11-27_site-vente). Le visiteur dicte, choisit son métier,
 * corrige son offre et la reçoit par courriel. Son compte gratuit se crée par le bouton de ce courriel, jamais dans la
 * fenêtre : l'adresse du compte est toujours une adresse dont il a ouvert la boîte.
 *
 * Chaque dictée reçoit un compte de visiteur : une démonstration préparée par le site, sans créateur, que personne
 * n'ouvre. La dictée y suit la chaîne de l'application (Traiteur) ; le compte devient le compte gratuit du visiteur
 * par le même geste que celui d'un compte préparé par un commercial (CompteGratuit, DemoControleur). Non réclamé, il
 * part avec les démos finies, 30 jours après sa création (SuppressionDemos).
 *
 * Le visiteur n'a pas de session : son navigateur est désigné par l'empreinte de son témoin. Toute méthode vise le
 * dernier essai de ce navigateur ; aucun numéro d'essai, de compte ou d'offre ne vient de la requête.
 *
 * @phpstan-import-type EssaiSite from DepotEssaisSite
 * @phpstan-import-type Ligne from DepotOffres
 * @phpstan-import-type Offre from DepotOffres
 * @phpstan-type LigneSaisie array{id: int, quantite: int, prix: int|null, choix: string|null, retiree: bool}
 */
final class EssaisSite
{
    /** Xavier, 2026-11-28 : 2 offres d'essai par navigateur et par jour, 3 par adresse, 300 par jour en tout. */
    public const PAR_NAVIGATEUR = 2;
    public const PAR_IP = 3;
    public const PAR_JOUR = 300;
    /**
     * Les offres d'essai se comptent au choix du métier : sans garde à l'envoi, la transcription se paierait sans fin.
     * Trois envois par essai permis, invisibles pour qui redicte une ou deux fois.
     */
    public const ENVOIS_PAR_NAVIGATEUR = 6;
    public const ENVOIS_PAR_IP = 9;
    /** Envois d'audio permis pour tout le site, par offre d'essai du plafond du jour : 600 pour 300. */
    public const ENVOIS_PAR_ESSAI = 2;
    /** Une minute d'Opus pèse moins de 1 Mo, une minute d'AAC d'un iPhone un peu plus. */
    public const OCTETS_MAX = 2_000_000;
    /** Offres envoyées vers une même adresse en 24 heures : la page ne sert pas à remplir la boîte d'un tiers. */
    public const COURRIELS_PAR_ADRESSE = 3;
    /**
     * Par essai : l'envoi, et une adresse corrigée. Par adresse IP : ce que trois essais peuvent envoyer. Sans ces deux
     * bornes, un seul essai envoyait son PDF à autant d'adresses qu'on voulait (revue de sécurité du 2026-12-03).
     */
    public const COURRIELS_PAR_ESSAI = 2;
    public const COURRIELS_PAR_IP = 6;
    /** Chaque aperçu rend le PDF deux fois (le document, puis la mesure de la coupe). */
    public const APERCUS_PAR_ESSAI = 40;
    public const ENTREPRISE_MAX = 40;
    public const ENTREPRISE_PROVISOIRE = 'Votre entreprise';
    /** Une offre rédigée sans ligne : la fenêtre la montre comme une dictée à refaire (Xavier, 2026-12-04). */
    public const OFFRE_VIDE = "Dicta n'a rien trouvé à chiffrer. Refaites la dictée.";
    private const DEBUT_MOTS = 12;
    private const QUANTITE_MAX = 9_999_000;
    private const PRIX_MAX = 9_999_999;

    public function __construct(
        private readonly Base $base,
        private readonly DepotEssaisSite $essais,
        private readonly Comptes $comptes,
        private readonly DepotArtisans $artisans,
        private readonly ValidateurAudio $validateur,
        private readonly StockageAudio $stockage,
        private readonly FileTraitement $file,
        private readonly LiensAcces $liens,
        private readonly DepotEquipe $equipe,
        private readonly ClockInterface $horloge,
        /** Le suivi des affiches (docs/plans/2026-12-11_affiches-qr) : chaque étape d'un essai venu d'une affiche est datée. */
        private readonly ?Parcours $parcours = null,
        /**
         * Le plafond du jour pour tout le site, réglable (Xavier, 2026-12-15, registre D-0423 : ne pas fermer la page
         * de vente à de vrais visiteurs) : réglage ESSAIS_PAR_JOUR du .env. Les envois d'audio suivent.
         */
        private readonly int $parJour = self::PAR_JOUR,
    ) {
    }

    /** L'empreinte gardée en base à la place du témoin du navigateur. */
    public static function empreinte(string $temoin): string
    {
        return hash('sha256', $temoin);
    }

    /**
     * L'adresse IP n'est pas gardée : son empreinte à clé change chaque jour et ne sert qu'aux limites de la journée.
     * Sans la clé, on ne retrouve pas l'adresse en essayant les quatre milliards d'adresses IPv4 (revue de sécurité du
     * 2026-12-03). Une adresse IPv6 compte pour son préfixe /64 : un abonné en reçoit un entier, pas une adresse.
     */
    public static function empreinteIp(string $ip, \DateTimeInterface $jour, string $cle): string
    {
        return hash_hmac('sha256', \OffreGen\Systeme\BlocIp::de($ip) . '|' . $jour->format('Y-m-d'), $cle);
    }

    /**
     * La dictée du visiteur : un compte de visiteur, l'audio rangé, l'enregistrement en file. L'appelant programme le
     * traitement. $metier : le métier de la page, pressenti ; son catalogue donne son vocabulaire à la transcription.
     *
     * @return string l'uuid de l'enregistrement
     * @throws LimiteEssai trop d'envois aujourd'hui
     * @throws AudioRefuse fichier vide, trop gros ou qui n'est pas un enregistrement
     */
    public function recevoir(string $navigateur, string $ip, UploadedFile $audio, ?string $metier, ?int $dureeMs, ?string $agent, ?string $parcours = null): string
    {
        $maintenant = $this->maintenant();
        // Les offres d'essai du jour sont déjà dictées : inutile de transcrire une dictée que le choix du métier refuserait.
        $this->exigerUnEssaiLibre($navigateur, $ip, $maintenant, 0);
        // La place d'abord, la limite ensuite : des envois simultanés se comptent entre eux et ne passent pas ensemble.
        $essaiId = $this->essais->reserver($navigateur, $ip, $maintenant);
        $range = null;
        try {
            $envois = $this->essais->envois($navigateur, $ip, $maintenant->modify('-24 hours'));
            if ($envois['navigateur'] > self::ENVOIS_PAR_NAVIGATEUR || $envois['ip'] > self::ENVOIS_PAR_IP || $envois['tous'] > $this->parJour * self::ENVOIS_PAR_ESSAI) {
                throw new LimiteEssai(LimiteEssai::ENVOIS, "Vous avez dicté vos offres d'essai du jour. Revenez demain, ou créez votre compte gratuit.");
            }
            $valide = $this->validateur->valider($audio);
            $id = $this->essais->creerCompte('visiteur-' . bin2hex(random_bytes(8)) . '@essai.invalid', self::ENTREPRISE_PROVISOIRE, $maintenant);
            if ($metier !== null && isset(CatalogueFictif::libelles()[$metier])) {
                $this->comptes->poserMetier($id, $metier);
            }
            $uuid = Uuid::v4();
            $range = $this->stockage->ranger($id, $uuid, $valide);
            (new DepotEnregistrements($this->base, new Portee($id)))->creer($uuid, 'essai-site', $valide->mime, $valide->taille, $range, $maintenant,
                null, [], $agent, 'micro', $dureeMs);
            $this->essais->attacher($essaiId, $id, $uuid);
        } catch (\Throwable $e) {
            // Sans ligne en base, le fichier ne serait jamais traité ni purgé ; la place refusée ne compte pas.
            if ($range !== null) {
                $this->stockage->supprimer($range);
            }
            $this->essais->oublier($essaiId);
            throw $e;
        }
        $this->parcours?->rattacherEssai($parcours, $navigateur, $essaiId, $dureeMs);
        return $uuid;
    }

    /**
     * Le visiteur choisit son métier : l'essai compte, le compte reçoit le catalogue du métier et le nom d'entreprise
     * tapé. L'appelant relance le traitement, qui rédige l'offre.
     *
     * @return string l'uuid de l'enregistrement à faire avancer
     * @throws LimiteEssai les offres d'essai du jour sont épuisées
     * @throws \InvalidArgumentException métier inconnu, ou métier changé après la rédaction
     * @throws \DomainException aucun essai pour ce navigateur
     */
    public function choisirMetier(string $navigateur, string $ip, string $metier, string $entreprise): string
    {
        $essai = $this->courant($navigateur);
        if (!isset(CatalogueFictif::libelles()[$metier])) {
            throw new \InvalidArgumentException('Choisissez votre métier.');
        }
        $artisanId = (int) $essai['artisan_id'];
        $uuid = (string) $essai['uuid'];
        $maintenant = $this->maintenant();
        $compte = $this->artisans->parId($artisanId);
        if ($compte === null || $compte['demo'] !== 1) {
            throw new \DomainException('Ce compte est déjà créé.');
        }
        if ($essai['metier_le'] !== null) {
            // L'offre se rédige ou est rédigée avec ce métier : en changer demande une nouvelle dictée.
            if ($compte['metier'] !== $metier) {
                throw new \InvalidArgumentException('Pour changer de métier, refaites la dictée.');
            }
            $this->nommer($artisanId, $entreprise);
            return $uuid;
        }
        // L'essai compte d'abord, la limite se vérifie ensuite, lui compris : deux choix simultanés ne passent pas ensemble.
        if (!$this->essais->noterMetier($essai['id'], $maintenant)) {
            return $uuid;
        }
        try {
            $this->exigerUnEssaiLibre($navigateur, $ip, $maintenant, 1);
            if ($compte['metier'] !== $metier) {
                $this->comptes->poserMetier($artisanId, $metier);
            }
        } catch (\Throwable $e) {
            $this->essais->annulerMetier($essai['id']);
            throw $e;
        }
        $this->nommer($artisanId, $entreprise);
        $this->parcours?->noterDepuisEssai($essai['id'], 'metier', CatalogueFictif::libelles()[$metier]);
        return $uuid;
    }

    /**
     * L'état de l'essai du navigateur, tel que la fenêtre de la page le lit (structure « Essai » de PLAN.md).
     *
     * @return array{etat: string, debut: string|null, metier: string|null, restants: int, courriel: string|null, erreur: string|null, offre: array<string, mixed>|null}|null
     *         null sans essai
     */
    public function etat(string $navigateur, string $ip): ?array
    {
        $essai = $this->essais->dernier($navigateur);
        if ($essai === null || $essai['artisan_id'] === null || $essai['uuid'] === null) {
            return null;
        }
        $compte = $this->artisans->parId($essai['artisan_id']);
        $e = $this->file->lire($essai['uuid']);
        if ($compte === null || $e === null) {
            return null;
        }
        $pris = $this->essais->essais($navigateur, $ip, $this->maintenant()->modify('-24 hours'));
        $restants = max(0, min(self::PAR_NAVIGATEUR - $pris['navigateur'], self::PAR_IP - $pris['ip'], $this->parJour - $pris['tous']));
        // Le compte est créé : il appartient à qui tient son adresse et sa session. Le témoin du navigateur n'en lit
        // plus rien (revue de sécurité du 2026-12-03). Pour ce navigateur il n'y a plus d'essai en cours : le micro
        // ouvre une nouvelle dictée, dans les limites du jour (Xavier, 2026-12-04 : seul « Se connecter » mène à la
        // connexion).
        if ($compte['demo'] !== 1) {
            return null;
        }
        // L'offre est rédigée : l'audio ne sert plus, il est effacé (SPEC, lot 3, point 6).
        if ($e['statut'] === Statut::PRET && $e['fichier'] !== null) {
            $this->stockage->supprimer($e['fichier']);
            $this->file->audioSupprime($essai['uuid']);
        }
        $etat = match (true) {
            $e['statut'] === Statut::ECHEC => 'echec',
            $e['statut'] === Statut::PRET => 'pret',
            $e['statut'] === Statut::TRANSCRIT => $essai['metier_le'] === null ? 'metier' : 'redaction',
            default => 'transcription',
        };
        $offre = $etat === 'pret' ? $this->offre(new Portee($essai['artisan_id']), $e['id'], $compte['entreprise'], (string) $e['transcription']) : null;
        // Une offre sans ligne n'est pas une offre : elle ne compte pas (DepotEssaisSite::essais), elle est à redicter.
        $vide = $offre !== null && $this->essais->redigeeSansLigne($essai['uuid']);
        return [
            'etat' => $etat === 'pret' && ($offre === null || $vide) ? 'echec' : $etat,
            'debut' => $e['transcription'] === null ? null : self::debut($e['transcription']),
            'metier' => $essai['metier_le'] === null ? null : $compte['metier'],
            'restants' => $restants,
            'courriel' => $essai['courriel'],
            'erreur' => $vide ? self::OFFRE_VIDE : ($etat === 'echec' || ($etat === 'pret' && $offre === null) ? "Dicta n'a pas pu rédiger cette offre. Refaites la dictée." : null),
            'offre' => $vide ? null : $offre,
        ];
    }

    /**
     * Le visiteur corrige son offre : quantités, prix, prix dicté pris ou laissé, lignes retirées ou remises. Chaque
     * ligne est cherchée dans SON offre : un numéro venu d'ailleurs arrête tout, rien n'est écrit.
     *
     * @param list<LigneSaisie> $lignes
     * @throws \InvalidArgumentException ligne inconnue ou valeur hors bornes
     * @throws \DomainException aucun essai, ou offre pas encore rédigée
     */
    public function corriger(string $navigateur, string $entreprise, array $lignes): void
    {
        $visiteur = $this->visiteur($navigateur) ?? throw new \DomainException("Votre offre n'est pas encore prête. Attendez qu'elle s'affiche.");
        $portee = new Portee($visiteur['artisan']);
        $offres = new DepotOffres($this->base, $portee);
        $produits = new DepotProduits($this->base, $portee);
        $offreId = $visiteur['offre'];
        $maintenant = $this->maintenant();
        $this->base->transaction(function () use ($lignes, $offres, $produits, $offreId, $maintenant): void {
            foreach ($lignes as $s) {
                if ($s['quantite'] < 0 || $s['quantite'] > self::QUANTITE_MAX || ($s['prix'] !== null && ($s['prix'] < 0 || $s['prix'] > self::PRIX_MAX))
                    || !in_array($s['choix'], [null, 'dicte', 'exemple', 'mien'], true)) {
                    throw new \InvalidArgumentException('Valeur hors bornes.');
                }
                // Une ligne retirée plus tôt se remet avant d'être lue : les lectures ignorent les lignes retirées.
                $l = $offres->ligne($offreId, $s['id']);
                if ($l === null && !$s['retiree'] && $s['quantite'] > 0 && $offres->restaurerLigne($offreId, $s['id'])) {
                    $l = $offres->ligne($offreId, $s['id']);
                }
                if ($l === null) {
                    if ($s['retiree'] || $s['quantite'] === 0) {
                        // Déjà retirée, ou jamais à lui : dans les deux cas, rien à faire et rien à dire.
                        continue;
                    }
                    throw new \InvalidArgumentException('Ligne inconnue.');
                }
                // Une quantité à zéro retire la ligne (Xavier, 2026-11-28, Q1 A).
                if ($s['retiree'] || $s['quantite'] === 0) {
                    $offres->supprimerLigne($offreId, $l['id'], $maintenant);
                    continue;
                }
                $this->corrigerLigne($offres, $produits, $offreId, $l, $s);
            }
            $offres->marquerModifiee($offreId, $maintenant);
        });
        $this->nommer($visiteur['artisan'], $entreprise);
    }

    /**
     * @param Ligne $l
     * @param LigneSaisie $s
     */
    private function corrigerLigne(DepotOffres $offres, DepotProduits $produits, int $offreId, array $l, array $s): void
    {
        $prix = $l['prix_centimes'];
        if ($s['choix'] === 'dicte' && $l['prix_dicte_centimes'] !== null) {
            $prix = $l['prix_dicte_centimes'];
        } elseif ($s['choix'] === 'exemple' && $l['prix_catalogue'] !== null) {
            // Le prix d'exemple du produit, pas son prix courant : une autre ligne du même envoi a pu y mettre un prix tapé.
            $produit = $l['produit_id'] === null ? null : $produits->parId($l['produit_id']);
            $prix = $produit['prix_exemple_centimes'] ?? $l['prix_catalogue'];
        } elseif ($s['choix'] === 'mien' && $s['prix'] !== null) {
            $prix = $s['prix'];
        }
        $inchangee = $prix === $l['prix_centimes'] && $s['quantite'] === $l['quantite_milliemes'];
        if (!$inchangee) {
            $offres->corrigerLigne($offreId, $l['id'], $l['designation'], $s['quantite'], $l['unite'], $prix);
        }
        if ($s['choix'] === 'dicte' && $l['prix_dicte_centimes'] !== null) {
            // Le prix dicté reste noté à côté : c'est par lui que la fenêtre sait qu'il a été pris.
            $offres->prendrePrixDicte($offreId, $l['id']);
        } elseif ($s['choix'] === 'exemple') {
            $offres->confirmerLigne($offreId, $l['id']);
        } elseif ($s['choix'] === 'mien') {
            $offres->oublierPrixDicte($offreId, $l['id']);
            // « Le compte garde ces prix » (Xavier, 2026-11-29, C2 A) : le prix tapé devient celui du produit.
            if ($l['produit_id'] !== null && $s['prix'] !== null) {
                $produits->fixerPrix($l['produit_id'], $s['prix']);
            }
        } elseif (!$inchangee && $l['prix_dicte_centimes'] !== null && $l['a_verifier'] === 1) {
            // Seule la quantité a changé : le prix dicté reste à trancher.
            $offres->marquerAVerifier($offreId, $l['id']);
        }
    }

    /**
     * Le compte et l'offre du visiteur, pour ce qui se rend hors d'ici (PDF, courriel) ; null tant que l'offre n'est
     * pas rédigée.
     *
     * @return array{essai: int, artisan: int, offre: int, courriel: string|null, courriel_le: string|null}|null
     */
    public function visiteur(string $navigateur): ?array
    {
        $essai = $this->essais->dernier($navigateur);
        if ($essai === null || $essai['artisan_id'] === null || $essai['uuid'] === null) {
            return null;
        }
        $e = $this->file->lire($essai['uuid']);
        $compte = $this->artisans->parId($essai['artisan_id']);
        // Un compte créé sort d'ici : ni lecture, ni correction, ni PDF par le témoin (revue de sécurité du 2026-12-03).
        // Une offre sans ligne non plus : elle ne compte pas comme un essai, elle ne part pas comme une offre.
        if ($e === null || $compte === null || $e['statut'] !== Statut::PRET || $compte['demo'] !== 1 || $essai['compte_le'] !== null
            || $this->essais->redigeeSansLigne($essai['uuid'])) {
            return null;
        }
        $offreId = (new DepotOffres($this->base, new Portee($essai['artisan_id'])))->idParEnregistrement($e['id']);
        return $offreId === null ? null
            : ['essai' => $essai['id'], 'artisan' => $essai['artisan_id'], 'offre' => $offreId, 'courriel' => $essai['courriel'], 'courriel_le' => $essai['courriel_le']];
    }

    /**
     * L'adresse où le visiteur veut son offre. Rien ne prouve qu'elle est à lui : elle ne devient l'adresse du compte
     * que par le lien envoyé à cette adresse (lienDuCompte). Une adresse qui change ferme les liens déjà partis, dans la
     * même transaction : un lien encore bon a toujours été envoyé à l'adresse notée.
     *
     * @return string l'adresse mise en forme
     * @throws \InvalidArgumentException adresse invalide ou jetable
     * @throws LimiteEssai trop d'offres vers cette adresse aujourd'hui
     * @throws \DomainException offre pas encore rédigée, ou compte déjà créé
     */
    public function noterCourriel(string $navigateur, string $ip, string $saisi): string
    {
        $visiteur = $this->visiteur($navigateur) ?? throw new \DomainException("Votre offre n'est pas encore prête. Attendez qu'elle s'affiche.");
        $courriel = Demos::courrielDuVisiteur(trim($saisi) === '' ? throw new \InvalidArgumentException('Indiquez votre courriel.') : $saisi);
        $maintenant = $this->maintenant();
        // L'envoi est journalisé d'abord, les bornes se vérifient ensuite, lui compris.
        $envoi = $this->essais->noterCourriel($visiteur['essai'], $ip, $courriel, $maintenant);
        $envois = $this->essais->courriels($visiteur['essai'], $courriel, $ip, $maintenant->modify('-24 hours'));
        if ($envois['essai'] > self::COURRIELS_PAR_ESSAI || $envois['adresse'] > self::COURRIELS_PAR_ADRESSE || $envois['ip'] > self::COURRIELS_PAR_IP) {
            $this->essais->annulerCourriel($envoi, $visiteur['essai'], $visiteur['courriel'], $visiteur['courriel_le']);
            throw new LimiteEssai(LimiteEssai::COURRIELS, $envois['essai'] > self::COURRIELS_PAR_ESSAI
                ? 'Cette offre est déjà partie deux fois. Créez votre compte gratuit pour la retrouver.'
                : "Cette adresse a déjà reçu plusieurs offres aujourd'hui. Revenez demain, ou créez votre compte gratuit.");
        }
        $artisanId = $visiteur['artisan'];
        $this->base->transaction(function () use ($artisanId, $courriel): void {
            // La ligne du compte est tenue jusqu'à la fin : lienDuCompte attend, ou voit déjà la nouvelle adresse.
            if ($this->essais->courrielVerrouille($artisanId) !== $courriel) {
                $this->essais->saisirCourriel($artisanId, $courriel);
                $this->liens->fermerLiensDuSite($artisanId);
            }
        });
        $this->parcours?->noterDepuisEssai($visiteur['essai'], 'courriel', $courriel);
        return $courriel;
    }

    /** Un aperçu du PDF de plus pour l'essai du navigateur ; faux sans offre, ou une fois le plafond atteint. */
    public function compterApercu(string $navigateur): bool
    {
        $visiteur = $this->visiteur($navigateur);
        return $visiteur !== null && $this->essais->compterApercu($visiteur['essai'], self::APERCUS_PAR_ESSAI);
    }

    /**
     * Le lien « Créer mon compte gratuit » du courriel qui apporte l'offre : le seul chemin vers le compte (Xavier,
     * 2026-12-03 : « si elle crée son compte, c'est par le mail qu'elle entre »). Qui l'ouvre tient la boîte de
     * l'adresse : elle est prouvée, et l'écran du compte gratuit (DemoControleur) ne la laisse pas changer.
     *
     * Le lien n'est émis que si $courriel est encore l'adresse notée, la ligne du compte tenue le temps de l'émettre :
     * un envoi dépassé par une adresse corrigée ne laisse aucun lien derrière lui. Le courriel « première offre » du
     * cron ferait doublon avec le nôtre : il est noté comme parti.
     *
     * @return string|null null si l'adresse a changé depuis la demande : cet envoi n'a plus lieu d'être
     */
    public function lienDuCompte(int $artisanId, string $courriel): ?string
    {
        $lien = $this->base->transaction(fn (): ?string => $this->essais->courrielVerrouille($artisanId) === $courriel
            ? $this->liens->emettreLienDuSite($artisanId)
            : null);
        if ($lien !== null) {
            $this->equipe->noterPremiereOffre($artisanId, $this->maintenant());
        }
        return $lien;
    }

    /** Le compte de visiteur vient de devenir un compte gratuit, par le lien du courriel : son essai le note. */
    public function compteCree(int $artisanId): void
    {
        $this->essais->noterCompte($artisanId, $this->maintenant());
        $this->parcours?->noterCompte($artisanId);
    }

    /**
     * Les essais sans compte depuis plus de 30 jours partent, avec l'adresse de courriel qu'ils portaient : le compte
     * de visiteur a déjà été supprimé (SuppressionDemos), il ne reste que sa ligne. Appelé chaque nuit.
     *
     * @return int le nombre d'essais effacés
     */
    public function purger(): int
    {
        return $this->essais->purger($this->maintenant()->modify('-' . Demos::JOURS_GARDEE . ' days'));
    }

    /** @throws LimiteEssai les offres d'essai du jour sont épuisées, pour ce navigateur, cette adresse IP ou le site */
    private function exigerUnEssaiLibre(string $navigateur, string $ip, \DateTimeImmutable $maintenant, int $dejaCompte): void
    {
        // $dejaCompte : 1 quand l'essai en cours est déjà noté (choix du métier), 0 avant toute écriture (envoi).
        $essais = $this->essais->essais($navigateur, $ip, $maintenant->modify('-24 hours'));
        if ($essais['navigateur'] - $dejaCompte >= self::PAR_NAVIGATEUR || $essais['ip'] - $dejaCompte >= self::PAR_IP || $essais['tous'] - $dejaCompte >= $this->parJour) {
            throw new LimiteEssai(LimiteEssai::ESSAIS, "Vous avez dicté vos offres d'essai du jour.");
        }
    }

    /**
     * @return EssaiSite
     * @throws \DomainException
     */
    private function courant(string $navigateur): array
    {
        $essai = $this->essais->dernier($navigateur);
        if ($essai === null || $essai['artisan_id'] === null || $essai['uuid'] === null) {
            throw new \DomainException("Dictez d'abord votre offre.");
        }
        return $essai;
    }

    /** Le nom d'entreprise tapé : une ligne, sans caractère de commande, 40 caractères au plus ; vide, rien ne change. */
    private function nommer(int $artisanId, string $entreprise): void
    {
        if (!mb_check_encoding($entreprise, 'UTF-8')) {
            return;
        }
        $nom = mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $entreprise)), 0, self::ENTREPRISE_MAX);
        if ($nom !== '') {
            $this->essais->nommerEntreprise($artisanId, $nom);
        }
    }

    /**
     * @return array<string, mixed>|null la structure « Offre » de PLAN.md ; null si l'offre a disparu
     */
    private function offre(Portee $portee, int $enregistrementId, string $entreprise, string $dictee): ?array
    {
        $depot = new DepotOffres($this->base, $portee);
        $offreId = $depot->idParEnregistrement($enregistrementId);
        $offre = $offreId === null ? null : $depot->parId($offreId);
        if ($offre === null) {
            return null;
        }
        $lignes = $depot->lignes($offre['id']);
        $r = (new DepotReglages($this->base, $portee))->lire()->pourOffre($offre['conditions']);
        $noms = array_column($lignes, 'designation', 'id');
        // Rangée comme le document (OffreControleur::grouper) : par pièce dès qu'une ligne en a une, sinon par catégorie
        // du catalogue ; une ligne sans catégorie n'a pas de titre.
        $parPiece = array_filter($lignes, static fn (array $l): bool => $l['nature'] === Options::LIGNE && $l['piece'] !== null) !== [];
        // Un produit sans prix d'exemple à côté : le visiteur y a mis son prix (DepotProduits::fixerPrix).
        $siens = [];
        foreach ((new DepotProduits($this->base, $portee))->tous() as $p) {
            $siens[$p['id']] = $p['prix_exemple_centimes'] === null;
        }
        return [
            'numero' => $offre['numero'],
            'entreprise' => $entreprise === self::ENTREPRISE_PROVISOIRE ? '' : $entreprise,
            'client' => $offre['client_nom'],
            'lieu' => $offre['client_adresse'],
            'titre' => $offre['titre'],
            'dictee' => $dictee,
            'lignes' => array_map(static fn (array $l): array => [
                'id' => $l['id'],
                'groupe' => $parPiece ? ($l['piece'] ?? Piece::GENERAL) : $l['categorie'],
                'designation' => $l['designation'],
                'quantite' => $l['quantite_milliemes'],
                'unite' => $l['unite'],
                'prix' => $l['prix_centimes'],
                'prix_dicte' => $l['prix_dicte_centimes'],
                'prix_exemple' => $l['produit_id'] !== null && ($siens[$l['produit_id']] ?? false) ? null : $l['prix_catalogue'],
                'choix' => self::choix($l, $l['produit_id'] !== null && ($siens[$l['produit_id']] ?? false)),
                'nature' => $l['nature'],
                'remplace' => $l['remplace_id'] === null ? null : ($noms[$l['remplace_id']] ?? null),
                'retiree' => false,
            ], $lignes),
            'total' => Totaux::calculer($lignes, $r->tvaPourDixMille, $r->arrondiCinqCentimes, Rabais::liste($offre['rabais']))['ht'],
        ];
    }

    /**
     * Où en est le prix d'une ligne : « dicte » (prix dicté pris), « mien » (prix tapé par le visiteur), « exemple »
     * (prix du catalogue de départ), null (un prix dicté attend d'être pris ou laissé).
     *
     * @param Ligne $l
     * @param bool $prixDuVisiteur le produit de la ligne porte un prix que le visiteur a tapé
     */
    private static function choix(array $l, bool $prixDuVisiteur): ?string
    {
        if ($l['prix_dicte_centimes'] !== null) {
            if ($l['a_verifier'] === 1 && $l['prix_centimes'] !== $l['prix_dicte_centimes']) {
                return null;
            }
            if ($l['prix_centimes'] === $l['prix_dicte_centimes']) {
                return 'dicte';
            }
        }
        return $prixDuVisiteur || ($l['prix_catalogue'] !== null && $l['prix_centimes'] !== $l['prix_catalogue']) ? 'mien' : 'exemple';
    }

    /** Les premiers mots de la dictée, que le visiteur reconnaît pendant qu'il choisit son métier. */
    private static function debut(string $transcription): string
    {
        $mots = preg_split('/\s+/u', trim($transcription), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode(' ', array_slice($mots, 0, self::DEBUT_MOTS)) . (count($mots) > self::DEBUT_MOTS ? '…' : '');
    }

    private function maintenant(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->horloge->now());
    }
}
