<?php

declare(strict_types=1);

namespace OffreGen\Systeme;

/**
 * Un courriel mis en forme (maquette v8, direction C validée par Xavier le 2026-11-23) : un bandeau anthracite au
 * nom du produit, un titre, une phrase, un bouton, un pied, une signature. Il part en deux versions, texte et HTML :
 * une messagerie qui n'affiche pas le HTML montre le texte, lien du bouton compris.
 *
 * La ligne de secours « Le bouton ne fonctionne pas ? » et le lien en clair sont retirés (relecture de Xavier,
 * 2026-12-02). Une phrase vide ne fait pas de paragraphe ; un bouton vide, ni bouton ni lien. Dans le texte, une
 * ligne vide ouvre un nouveau paragraphe et un saut de ligne seul passe à la ligne.
 *
 * Le bandeau tient sans image : sa couleur est un fond de cellule et le nom du produit est du texte. Seul le symbole
 * est une image, que beaucoup de messageries bloquent. Pas de SVG : Gmail et Outlook ne l'affichent pas.
 */
final readonly class Courriel
{
    /**
     * @param list<string> $apres phrases placées sous le bouton
     * @param string|null $signataire la personne qui signe, au-dessus du nom du produit ; null : le produit seul
     * @param string|null $repondreA l'adresse où arrive une réponse (en-tête Reply-To) ; null : l'expéditeur
     */
    public function __construct(
        public string $sujet,
        public string $titre,
        public string $texte,
        public string $bouton,
        public string $lien,
        public array $apres = [],
        public ?string $pied = null,
        public ?string $signataire = null,
        public ?string $repondreA = null,
    ) {
    }

    /** Le courriel « offre prête », envoyé quand une offre sort sans que l'artisan soit devant son écran. */
    public static function offrePrete(string $lien): self
    {
        return new self(
            'Votre offre est prête',
            'Votre offre est prête',
            "L'offre préparée à partir de votre enregistrement est prête à relire.",
            'Relire mon offre',
            $lien,
        );
    }

    /**
     * Un geste sur le second facteur d'un compte d'équipe (docs/plans/2026-12-02_second-facteur, SPEC 10 ; maquette,
     * écran e10) : la personne l'apprend, et sait qui prévenir si ce n'était pas elle.
     *
     * @param string $geste une constante de Compte\AlertesSecondFacteur
     * @param string $contact qui prévenir (CONTACT_ALERTE_SECURITE), ou « un administrateur de Dicta »
     */
    public static function secondFacteur(string $geste, \DateTimeInterface $quand, string $contact, string $lienSecurite, string $lienConnexion, string $precision = '', ?string $repondreA = null): self
    {
        // « le mardi 2 décembre à 10 h 00 » : se lit après « Depuis », « tirés », « retiré ».
        $le = 'le ' . self::moment($quand);
        [$sujet, $titre, $texte, $bouton, $lien] = match ($geste) {
            'second_facteur_installe' => ['Code du téléphone installé sur votre compte', 'Code du téléphone installé', "Depuis $le, votre compte demande le code de votre téléphone en plus du mot de passe.", 'Voir la sécurité de mon compte', $lienSecurite],
            'second_facteur_telephone' => ['Nouveau téléphone pour votre code', 'Nouveau téléphone enregistré', "Depuis $le, un nouveau téléphone donne les codes de votre compte. L'ancien ne sert plus.", 'Voir la sécurité de mon compte', $lienSecurite],
            'second_facteur_secours' => ['Un code de secours a servi', 'Code de secours utilisé', "Un code de secours a servi sur votre compte $le. Il ne servira plus.", 'Voir la sécurité de mon compte', $lienSecurite],
            'second_facteur_codes' => ['Nouveaux codes de secours', 'Codes de secours refaits', "Dix nouveaux codes de secours ont été tirés $le. Les anciens ne servent plus.", 'Voir la sécurité de mon compte', $lienSecurite],
            'second_facteur_appareils' => ['Vos appareils retenus sont oubliés', 'Appareils oubliés', "Vos appareils retenus ont été oubliés $le. Chacun redemandera le code à la prochaine connexion.", 'Voir la sécurité de mon compte', $lienSecurite],
            'second_facteur_reinitialise' => ['Votre second facteur a été remis à zéro', 'Second facteur remis à zéro', "Le code du téléphone de votre compte a été remis à zéro $le. À votre prochaine connexion, vous installerez de nouveau l'application.", 'Me connecter', $lienConnexion],
            'second_facteur_dispense' => ['Votre compte entre sans code', 'Compte dispensé du code', "Depuis $le, votre compte entre avec le mot de passe seul, sans le code du téléphone.", 'Voir la sécurité de mon compte', $lienSecurite],
            'second_facteur_soumis' => ['Le code du téléphone est de nouveau demandé', 'Code de nouveau demandé', "Depuis $le, votre compte demande de nouveau le code du téléphone.", 'Me connecter', $lienConnexion],
            'droit_admin_donne' => ['Vous êtes administrateur', 'Droit administrateur donné', "Depuis $le, vous êtes administrateur. Vous voyez tout\u{00A0}: argent, équipe, tous les clients.", 'Me connecter', $lienConnexion],
            'droit_admin_retire' => ['Votre droit administrateur est retiré', 'Droit administrateur retiré', "Votre droit administrateur a été retiré $le.", 'Me connecter', $lienConnexion],
            'second_facteur_bloque' => ['Codes faux sur votre compte', 'Compte bloqué après des codes faux', "$precision Pour taper un code, il faut votre mot de passe\u{00A0}: si ce n'était pas vous, choisissez-en un nouveau tout de suite.", 'Choisir un nouveau mot de passe', rtrim(dirname($lienConnexion), '/') . '/mot-de-passe/oubli'],
            default => throw new \InvalidArgumentException("Geste du second facteur inconnu\u{00A0}: $geste"),
        };
        return new self($sujet, $titre, $texte, $bouton, $lien, ["Si ce n'était pas vous, prévenez $contact tout de suite."], repondreA: $repondreA);
    }

    /**
     * La demande de remise à zéro du second facteur, envoyée à la personne visée (Xavier, 2026-12-02) : le lien mène à
     * une page qui demande de confirmer, rien ne change à l'ouverture (les antivirus de messagerie ouvrent les liens).
     */
    public static function remiseSecondFacteur(string $demandeur, \DateTimeInterface $quand, string $lien, string $contact, ?string $repondreA = null): self
    {
        return new self(
            "Remettre à zéro le code de votre téléphone\u{00A0}?",
            'Demande de remise à zéro',
            "$demandeur demande, le " . self::moment($quand) . ", de remettre à zéro le code du téléphone de votre compte. Si c'est convenu avec vous (téléphone perdu ou changé), confirmez dans l'heure\u{00A0}:",
            'Voir la demande',
            $lien,
            ["Le lien sert une seule fois. Tant que vous ne confirmez pas, votre compte reste tel quel. Après la confirmation, vous installerez de nouveau l'application à votre prochaine connexion."],
            "Cette demande vous surprend\u{00A0}? Ne confirmez pas et prévenez $contact tout de suite.",
            repondreA: $repondreA,
        );
    }

    /**
     * Après un changement de mot de passe (réglages ou « Mot de passe oublié », Xavier, 2026-11-24) : la personne dont
     * le compte est volé l'apprend. Sans bouton ni lien (relecture de Xavier, 2026-12-02).
     */
    public static function motDePasseChange(\DateTimeInterface $quand): self
    {
        return new self(
            'Votre mot de passe Dicta a été changé',
            'Votre mot de passe a été changé',
            'Le mot de passe de votre compte a été changé le ' . self::moment($quand) . '.',
            '',
            '',
            ["Ce n'était pas vous\u{00A0}? Réinitialisez votre mot de passe dans les plus brefs délais et contactez le support."],
        );
    }

    /**
     * Une dictée que le traitement abandonne (Xavier, 2026-11-24) : sans ce courriel, l'artisan qui a rangé son
     * téléphone attend une offre qui ne viendra pas.
     *
     * @param int|null $minutesMax la durée permise si la dictée était trop longue ; null : échec après plusieurs essais
     */
    public static function dicteeEchouee(\DateTimeInterface $recue, string $lien, ?int $minutesMax = null): self
    {
        $quand = self::moment($recue);
        $pied = "Pour ne plus recevoir ce courriel\u{00A0}: Réglages, puis Courriels.";
        if ($minutesMax !== null) {
            return new self(
                "Votre dictée n'a pas pu devenir une offre",
                'Votre dictée est trop longue',
                "Votre dictée du $quand dure plus de $minutesMax\u{00A0}minute" . ($minutesMax > 1 ? 's' : '') . ", la limite pour une offre. Elle ne vous est pas décomptée. Dictez-la à nouveau, plus courte\u{00A0}:",
                'Dicter à nouveau',
                $lien,
                [],
                $pied,
            );
        }
        // Le texte de Xavier (relecture des textes, 2026-12-02). Le bouton ouvre la dictée, dont la page porte
        // « Réessayer maintenant » : la relance est un POST protégé, jamais un lien de courriel.
        return new self(
            "Votre dictée n'a pas pu devenir une offre",
            'Votre offre reste à générer',
            "Un incident technique a interrompu le traitement de votre dictée du $quand.\nVotre crédit est conservé.\n\nVous pouvez relancer la création de votre offre en un clic.",
            'Réessayer maintenant',
            $lien,
            ['Vous pouvez également effectuer une nouvelle dictée.'],
            $pied,
        );
    }

    /**
     * Rappel de fin de démo (Xavier, 2026-11-24) : deux jours avant la fin, puis douze heures avant ; deux en tout.
     *
     * @param bool $dernier le rappel des douze heures
     * @param string|null $signataire la personne qui a présenté la démo
     */
    public static function rappelDemo(bool $dernier, \DateTimeInterface $fin, string $lien, ?string $signataire): self
    {
        $passage = "Pour continuer après la démo, touchez «\u{00A0}Passer à l'essai\u{00A0}» en haut de l'écran\u{00A0}: les offres que vous avez dictées restent sur votre compte.";
        $secret = "Ce lien ouvre votre démo sans mot de passe\u{00A0}: gardez-le pour vous.";
        if ($dernier) {
            return new self(
                'Votre démo Dicta se termine bientôt',
                'Votre démo se termine ' . self::moment($fin),
                "Pour y revenir d'ici là\u{00A0}:",
                'Revenir dans ma démo',
                $lien,
                [$passage],
                "C'est le dernier rappel. $secret",
                $signataire,
            );
        }
        return new self(
            "Votre démo Dicta se termine dans 2\u{00A0}jours",
            "Votre démo se termine dans 2\u{00A0}jours",
            "Votre démo reste ouverte jusqu'au " . self::moment($fin) . ". Pour y revenir\u{00A0}:",
            'Revenir dans ma démo',
            $lien,
            [$passage],
            "Un dernier rappel partira 12\u{00A0}heures avant la fin. $secret",
            $signataire,
        );
    }

    /**
     * Le courriel du lundi et du mercredi (suivi des offres, PLAN.md, lot 7) : les offres à relancer, puis celles qui
     * viennent d'être classées sans réponse, chacune sur sa ligne avec son montant, son client et où elle en est.
     *
     * @param list<array{titre: string, montant: int, qui: string, etat: string}> $aRelancer
     * @param list<array{titre: string, montant: int, qui: string, etat: string}> $classees
     */
    public static function offresASuivre(array $aRelancer, array $classees, string $lien): self
    {
        $nb = "\u{00A0}";
        $chf = static fn (int $centimes): string => 'CHF' . $nb . \OffreGen\Http\Formats::montant($centimes);
        $ligne = static fn (array $o): string => $o['titre'] . ' · ' . $chf($o['montant']) . ($o['qui'] === '' ? '' : ' · ' . $o['qui']) . '. ' . $o['etat'];
        $n = count($aRelancer);
        $c = count($classees);
        $sujet = $n > 0
            ? ($n === 1 ? '1 offre à relancer' : "$n offres à relancer") . ' (' . $chf((int) array_sum(array_column($aRelancer, 'montant'))) . ')'
            : ($c === 1 ? '1 offre classée sans réponse' : "$c offres classées sans réponse");
        $apres = array_map($ligne, $aRelancer);
        if ($c > 0) {
            $apres[] = ($c === 1 ? 'Offre classée sans réponse' : 'Offres classées sans réponse') . "{$nb}:";
            array_push($apres, ...array_map($ligne, $classees));
            $apres[] = "Une offre classée se réactualise depuis son onglet «{$nb}Suivi{$nb}».";
        }
        return new self(
            $sujet,
            $n > 0 ? 'Vos relances de la semaine' : $sujet,
            $n > 0 ? ($n === 1 ? 'Une offre attend votre relance.' : "$n offres attendent votre relance.") : 'Sans réponse, une offre se range seule.',
            'Ouvrir mes offres',
            $lien,
            $apres,
            "Ce courriel part le lundi et le mercredi. Pour ne plus le recevoir{$nb}: Réglages, Courriels.",
        );
    }

    /**
     * Au membre de l'équipe qui a présenté la démo, quand elle devient un essai (Xavier, 2026-11-24). Un constat, sans
     * consigne : le commercial est indépendant (docs/commerciaux, section 3).
     */
    public static function passageEssai(string $entreprise, string $courriel, \DateTimeInterface $quand, int $offres, string $lienFiche): self
    {
        return new self(
            "Passage à l'essai\u{00A0}: $entreprise",
            "$entreprise passe à l'essai",
            "La démo que vous avez présentée à $entreprise ($courriel) est devenue un compte d'essai le " . self::moment($quand) . ", avec $offres\u{00A0}offres.",
            'Voir sa fiche',
            $lienFiche,
        );
    }

    /**
     * Le courriel qui apporte au visiteur de la page de vente l'offre qu'il vient de dicter (chantier
     * 2026-11-27_site-vente ; textes de la maquette du courriel, relus le 28 et le 29.11). Le PDF est joint par
     * envoyerAvecPiece. Le bouton ouvre l'écran « Créer mon compte gratuit », son adresse déjà remplie.
     *
     * @param string|null $client le client de l'offre, tel qu'il a été dicté ; null : l'offre n'en nomme pas
     * @param bool $prixGardes le visiteur a mis au moins un prix à lui (Xavier, 2026-11-29, C2 A)
     */
    public static function offreDuSite(?string $client, string $lienCompte, bool $prixGardes, string $signataire, string $repondreA): self
    {
        $pour = $client === null || trim($client) === '' ? '' : ' pour ' . trim($client);
        return new self(
            'Votre offre' . $pour,
            "Voici votre offre$pour, en PDF",
            $prixGardes
                ? "Gardez vos prix.\n\nCette offre porte les prix que vous avez mis. Votre compte gratuit les reprend dans vos prochaines offres et vous donne 5\u{00A0}offres de plus."
                : "Mettez vos prix et votre logo.\n\nLes prix de cette offre sont des prix d'exemple. Votre compte gratuit la reprend\u{00A0}: vous y mettez vos prix et vous avez 5\u{00A0}offres de plus.",
            'Créer mon compte gratuit',
            $lienCompte,
            ["Un clic suffit\u{00A0}: le compte s'ouvre avec votre adresse. Sans carte bancaire.", "Une question\u{00A0}? Répondez simplement à ce courriel."],
            'Vous recevez ce courriel parce que vous avez demandé cette offre sur le site de Dicta.',
            $signataire,
            $repondreA,
        );
    }

    /**
     * Le courriel de la page « Créer mon compte gratuit », sans offre ni PDF (Xavier, 2026-12-05 ; textes de la maquette
     * MAQUETTE-compte-direct.html, mot pour mot). Son bouton ouvre la page où le compte se crée avec son mot de passe.
     */
    public static function compteDuSite(string $lienCompte, int $offres, string $signataire, string $repondreA): self
    {
        return new self(
            'Créez votre compte Dicta',
            'Votre compte gratuit vous attend.',
            "Le bouton ouvre la page où vous choisissez votre mot de passe. Vous avez $offres\u{00A0}offres gratuites à dicter, sans carte bancaire.",
            'Créer mon compte gratuit',
            $lienCompte,
            ["Une question\u{00A0}? Répondez simplement à ce courriel."],
            "Vous recevez ce courriel parce que cette adresse a été donnée sur le site de Dicta. Ce n'était pas vous\u{00A0}? Ignorez-le\u{00A0}: le compte s'ouvre seulement par ce bouton.",
            $signataire,
            $repondreA,
        );
    }

    /**
     * La même demande, pour une adresse qui a déjà un compte : la page ne le dit pas (aucune énumération des comptes), ce
     * courriel le dit à qui tient la boîte, et le mène à la connexion. Rien ne change sur le compte.
     */
    public static function compteDejaOuvert(string $lienConnexion, string $signataire, string $repondreA): self
    {
        return new self(
            'Vous avez déjà un compte Dicta',
            'Vous avez déjà un compte Dicta.',
            'Le bouton ouvre la page de connexion.',
            'Se connecter',
            $lienConnexion,
            ["Mot de passe oublié\u{00A0}? Sur la page de connexion, cliquez sur «\u{00A0}Mot de passe oublié\u{00A0}»\u{00A0}: vous recevez un lien pour en choisir un nouveau.",
                "Une question\u{00A0}? Répondez simplement à ce courriel."],
            "Vous recevez ce courriel parce que cette adresse a été donnée sur le site de Dicta. Ce n'était pas vous\u{00A0}? Ignorez-le\u{00A0}: votre compte ne change pas.",
            $signataire,
            $repondreA,
        );
    }

    /**
     * Le même courriel, avec un PDF joint. Une messagerie qui ne sait pas joindre refuse : ce courriel annonce sa pièce.
     *
     * @throws \RuntimeException la messagerie ne joint pas de fichier
     */
    public function envoyerAvecPiece(Messagerie $messagerie, string $destinataire, string $nomApplication, string $adresseApplication, string $nomPiece, string $contenu): void
    {
        if (!$messagerie instanceof MessageriePieces) {
            throw new \RuntimeException('Cette messagerie ne sait pas joindre un fichier.');
        }
        $messagerie->envoyerAvecPiece($destinataire, $this->sujet, $this->enTexte($nomApplication), $this->enHtml($nomApplication, $adresseApplication),
            $nomPiece, $contenu, $this->repondreA);
    }

    public function envoyer(Messagerie $messagerie, string $destinataire, string $nomApplication, string $adresseApplication): void
    {
        $texte = $this->enTexte($nomApplication);
        if ($messagerie instanceof MessagerieMiseEnForme) {
            $messagerie->envoyerMisEnForme($destinataire, $this->sujet, $texte, $this->enHtml($nomApplication, $adresseApplication), $this->repondreA);
            return;
        }
        // Une messagerie de texte seul ne connaît pas l'en-tête Reply-To : la réponse va à l'expéditeur.
        $messagerie->envoyer($destinataire, $this->sujet, $texte);
    }

    /** Le lien est seul sur sa ligne : une messagerie en texte le rend cliquable, et il ne se coupe pas. */
    public function enTexte(string $nomApplication): string
    {
        $texte = str_replace("\n", "\r\n", $this->texte);
        $corps = implode("\r\n", array_filter([$texte, $this->bouton === '' ? '' : $this->lien], static fn (string $t): bool => $t !== ''));
        $blocs = array_values(array_filter(['Bonjour,', self::phrase($this->titre), $corps, ...$this->apres], static fn (string $t): bool => $t !== ''));
        if ($this->pied !== null) {
            $blocs[] = $this->pied;
        }
        $blocs[] = $this->signataire === null ? $nomApplication : $this->signataire . "\r\n" . $nomApplication;
        return implode("\r\n\r\n", $blocs);
    }

    public function enHtml(string $nomApplication, string $adresseApplication): string
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Version A validée le 2026-12-11 (D-0314, D-0316 ; skill design-dicta, « Les courriels ») : une lettre sur fond
        // blanc, sans bandeau ni cadre ; l'icône et le nom en tête, le titre, le texte, un bouton à la largeur de son texte,
        // calé à gauche ; le pied sous un filet. Espacements 8, 16, 24, 32 px.
        $police = 'Arial,Helvetica,sans-serif';
        $p = "margin:0 0 16px;font:16px/1.5 $police;color:#1F2328";
        $petit = "margin:0;font:13px/1.5 $police;color:#4B5058";
        $apres = implode('', array_map(static fn (string $t): string => "<p style=\"$p\">{$e($t)}</p>", $this->apres));
        $pied = $this->pied === null ? '' : "<p style=\"$petit;margin-bottom:16px\">{$e($this->pied)}</p>";
        $signature = ($this->signataire === null ? '' : "<b style=\"color:#1F2328\">{$e($this->signataire)}</b><br>") . $e($nomApplication);
        $symbole = $e(rtrim($adresseApplication, '/') . '/img/dicta-icone-180.png');
        // Dans le texte, une ligne vide sépare deux paragraphes, un saut de ligne seul passe à la ligne.
        $texte = $this->texte === '' ? '' : implode('', array_map(
            static fn (string $para): string => "<p style=\"$p\">" . str_replace("\n", '<br>', $e($para)) . '</p>',
            explode("\n\n", $this->texte),
        ));
        $bouton = $this->bouton === '' ? '' : <<<HTML
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 24px"><tr><td bgcolor="#23272D" style="background:#23272D;border-radius:8px">
            <a href="{$e($this->lien)}" style="display:inline-block;padding:12px 24px;font:700 16px $police;color:#FFFFFF;text-decoration:none">{$e($this->bouton)}</a>
            </td></tr></table>
            HTML;
        return <<<HTML
            <!doctype html>
            <html lang="fr">
            <head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{$e($this->sujet)}</title></head>
            <body style="margin:0;padding:0;background:#FFFFFF">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFFFFF"><tr><td align="left" style="padding:0">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px"><tr><td style="padding:32px 24px">
            <div style="margin:0 0 32px"><img src="$symbole" width="24" height="24" alt="" style="vertical-align:middle;border:0;border-radius:6px">
            <span style="font:700 16px $police;color:#23272D;vertical-align:middle;padding-left:8px">{$e($nomApplication)}</span></div>
            <h1 style="margin:0 0 16px;font:700 22px/1.3 $police;color:#23272D">{$e($this->titre)}</h1>
            $texte
            $bouton
            $apres
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:8px"><tr><td style="border-top:1px solid #E3E0D8;padding-top:16px">
            $pied
            <p style="$petit">$signature</p>
            </td></tr></table>
            </td></tr></table>
            </td></tr></table>
            </body>
            </html>
            HTML;
    }

    /** « vendredi 27 novembre à 14 h 19 », à l'heure de Zurich (M4 de Xavier, 2026-11-23 : la date et l'heure). */
    public static function moment(\DateTimeInterface $quand): string
    {
        $f = new \IntlDateFormatter('fr_CH', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'Europe/Zurich', null, "EEEE d MMMM 'à' H'\u{00A0}h\u{00A0}'mm");
        return (string) preg_replace('/ 1 /', ' 1er ', (string) $f->format($quand), 1);
    }

    /** Un titre devient une phrase dans la version texte. */
    private static function phrase(string $titre): string
    {
        return preg_match('/[.!?:]$/u', $titre) === 1 ? $titre : $titre . '.';
    }
}
