// La fenêtre « Votre première offre » de la page de vente (chantier 2026-11-27_site-vente) : l'essai sans compte.
// Le visiteur dicte (micro du navigateur, une minute au plus), choisit son métier, corrige son offre, voit le haut de
// son PDF et le reçoit par courriel ; son compte gratuit se crée par le bouton de ce courriel, pas ici. Tout passe par
// les routes /essai/… (EssaiControleur) : le
// serveur désigne l'essai par le témoin du navigateur, ce script n'envoie jamais de numéro d'essai ni de compte.
// Montants en centimes et quantités en millièmes, comme le serveur ; l'écran les met en forme.
(function () {
  'use strict';
  var NB = String.fromCharCode(0xA0), AP = String.fromCharCode(0x2019);
  var d = document, fen = d.getElementById('essai');
  if (!fen) { return; }
  var rm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var jeton = (d.querySelector('meta[name="csrf"]') || {}).content || '';
  var ORDRE = ['dicter', 'metier', 'offre', 'pdf'];
  var LIMITE = 60, MINIMUM = 5, RYTHME = 1500, LENT = 30000;
  var PDFJS = '/js/vendor/pdfjs-6.5.438/';
  var ALERTE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17.2v.1"/></svg>';
  var COCHE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
  var TRAIT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 12h12"/></svg>';
  var CROIX = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 12h12M12 6v12"/></svg>';
  var MIEN = '<div class="pris">' + COCHE + '<span>Votre prix.</span></div>';
  // essai : le dernier état rendu par le serveur ; lignes : l'offre telle que le visiteur la voit, corrections comprises.
  var e = { essai: null, lignes: [], retirees: [], retiree: null, vus: {}, dernier: null, total: 0, arrivee: 0, envoyeLe: 0,
    flux: null, rec: null, morceaux: [], debut: 0, duree: 0, horloge: null, image: 0, envoi: null, sonde: null, sale: false, entreprise: '',
    envoye: '', pdfDe: '', demande: 0, dictee: 0, version: 0, echec: '' };

  function $(id) { return d.getElementById(id); }
  function esc(t) { return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }
  // Espaces insécables du texte posé par le script : devant la ponctuation double et entre un nombre et son unité.
  function nb(t) { return String(t).replace(/ ([:;!?])/g, NB + '$1').replace(/« /g, '«' + NB).replace(/ »/g, NB + '»').replace(/(\d) (m²|pce|forfait|%|(?:m|h)(?![A-Za-zÀ-ÿ]))/g, '$1' + NB + '$2'); }
  function fmt(centimes) { var s = (Math.round(centimes) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, AP) + '.' + s[1]; }
  function qte(milliemes) { return String(Math.round(milliemes) / 1000); }
  function deux(n) { return String(n).padStart(2, '0'); }
  function chrono(s) { return Math.floor(s / 60) + ':' + deux(s % 60); }
  function dire(id, texte) { var x = $(id); if (x) { x.textContent = texte ? nb(texte) : ''; x.hidden = !texte; } }
  function montant(l) { return Math.round(l.q * l.prix / 1000); }
  function ht() { return e.lignes.reduce(function (s, l) { return s + (l.n === 'ligne' ? montant(l) : 0); }, 0); }
  function miens() { return e.lignes.some(function (l) { return l.choix === 'mien'; }); }
  function restants() { return e.essai && typeof e.essai.restants === 'number' ? e.essai.restants : 1; }

  function requete(chemin, corps) {
    return fetch(chemin, { method: corps ? 'POST' : 'GET', body: corps || undefined, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) { return { code: r.status, donnees: j }; });
    });
  }
  function formulaire(champs) {
    var corps = new FormData();
    corps.append('_csrf', jeton);
    Object.keys(champs).forEach(function (k) { corps.append(k, champs[k]); });
    return corps;
  }
  function poster(chemin, champs) { return requete(chemin, formulaire(champs)); }

  // Le suivi des affiches (chantier 2026-12-11_affiches-qr) : une visite venue d'une affiche arrive avec ?p=<jeton>. Le
  // jeton est retiré de l'adresse (un lien recopié ne le transmet pas) et gardé pour cette page seulement ; chaque étape
  // part à /affiches/etape, qui répond 204 sans rien dire, jeton connu ou non.
  var parcours = (function () {
    try {
      var u = new URL(location.href), p = u.searchParams.get('p');
      if (!p || !/^[A-Za-z0-9_-]{6,64}$/.test(p)) { return ''; }
      u.searchParams.delete('p');
      history.replaceState(history.state, '', u.pathname + u.search + u.hash);
      return p;
    } catch (x) { return ''; }
  })();
  function etape(nom) {
    if (!parcours) { return; }
    var corps = formulaire({ p: parcours, etape: nom });
    if (navigator.sendBeacon && navigator.sendBeacon('/affiches/etape', corps)) { return; }
    fetch('/affiches/etape', { method: 'POST', body: corps, credentials: 'same-origin', keepalive: true }).catch(function () {});
  }
  etape('page');

  // Le serveur est interrogé tant que l'état attendu n'est pas là ; un seul suivi à la fois.
  function cesser() { clearTimeout(e.sonde); e.sonde = null; e.suivi = null; }
  function suivre(arrive) {
    cesser();
    var debut = Date.now(), moi = {}, vides = 0;
    e.suivi = moi;
    (function tour() {
      e.sonde = setTimeout(function () {
        requete('/essai/etat').then(function (r) {
          // Un suivi coupé ou remplacé pendant la requête : sa réponse ne compte plus.
          if (e.suivi !== moi) { return; }
          var etat = r.code === 200 && r.donnees.etat !== 'aucun' ? r.donnees : null;
          if (etat) { e.essai = etat; vides = 0; } else if (r.code === 200) { vides += 1; }
          // Le serveur ne retrouve pas l'essai : le navigateur ne garde pas son témoin. Inutile d'attendre sans fin.
          if (vides >= 6) {
            cesser();
            echecDictee({ erreur: "Votre navigateur ne garde pas l'essai en mémoire. Autorisez les cookies pour ce site, puis refaites la dictée." }, 200);
            return;
          }
          if (arrive(etat, Date.now() - debut) !== true) { tour(); }
        }).catch(function () { if (e.suivi === moi) { tour(); } });
      }, RYTHME);
    })();
  }

  // Le niveau du micro, mesuré comme sur l'écran de dictée de l'application (public/js/app.js, « ecoute ») : même
  // seuil, même délai, mêmes textes (data-silence de templates/_nouvelle_offre.html.twig). Un micro débranché ou bloqué
  // enregistre du silence, que l'IA transcrirait et rédigerait pour rien (Xavier, 2026-12-04). Le contexte audio naît
  // dans le toucher (Safari le laisse sinon suspendu). S'il manque ou ne tourne pas, l'essai marche comme avant :
  // jamais d'alerte, ni de dictée retenue, sur un micro qu'on n'écoute pas.
  var ContexteAudio = window.AudioContext || window.webkitAudioContext;
  var SILENCE_MS = 5000;
  var SEUIL_VOIX = 0.02;
  var MUET_TITRE = "Le micro n'entend rien", MUET_TEXTE = "Parlez plus près, ou vérifiez qu'un casque Bluetooth ne l'a pas pris.";
  // depuis : la première mesure ; mesureLe : la dernière ; entendu : une voix au moins depuis le début de la dictée.
  var ecoute = { contexte: null, source: null, analyseur: null, donnees: null, boucle: null, depuis: 0, mesureLe: 0, voixLe: 0, entendu: false, muet: false };
  function sansErreur(promesse) { if (promesse && promesse.catch) { promesse.catch(function () {}); } }
  function arreterEcoute() {
    clearInterval(ecoute.boucle);
    if (ecoute.source) { try { ecoute.source.disconnect(); } catch (x) { /* déjà débranchée */ } }
    if (ecoute.contexte) { try { sansErreur(ecoute.contexte.close()); } catch (x) { /* déjà fermé */ } }
    ecoute.contexte = null; ecoute.source = null; ecoute.analyseur = null; ecoute.boucle = null;
    silence(false);
  }
  function preparerEcoute() {
    arreterEcoute();
    try { ecoute.contexte = ContexteAudio ? new ContexteAudio() : null; } catch (x) { ecoute.contexte = null; }
  }
  function brancherEcoute(flux) {
    var c = ecoute.contexte;
    ecoute.depuis = 0; ecoute.mesureLe = 0; ecoute.entendu = false;
    if (!c) { return; }
    try {
      ecoute.source = c.createMediaStreamSource(flux);
      ecoute.analyseur = c.createAnalyser();
      ecoute.analyseur.fftSize = 1024;
      ecoute.donnees = new Uint8Array(ecoute.analyseur.fftSize);
      ecoute.source.connect(ecoute.analyseur);
    } catch (x) { ecoute.analyseur = null; return; }
    if (c.state === 'suspended') { try { sansErreur(c.resume()); } catch (x) { /* reste suspendu : pas de mesure */ } }
    ecoute.boucle = setInterval(ecouter, 90);
  }
  function ecouter() {
    var a = ecoute.analyseur, c = ecoute.contexte, somme = 0, i, v, maintenant = Date.now();
    if (!a || !c || c.state !== 'running') { return; }
    a.getByteTimeDomainData(ecoute.donnees);
    for (i = 0; i < ecoute.donnees.length; i++) { v = (ecoute.donnees[i] - 128) / 128; somme += v * v; }
    // Le silence se compte dès la première mesure : un contexte audio lent à démarrer ne compte pas comme du silence.
    if (!ecoute.depuis) { ecoute.depuis = maintenant; ecoute.voixLe = maintenant; }
    ecoute.mesureLe = maintenant;
    if (Math.sqrt(somme / ecoute.donnees.length) >= SEUIL_VOIX) { ecoute.voixLe = maintenant; ecoute.entendu = true; }
    silence(maintenant - ecoute.voixLe > SILENCE_MS);
  }
  // L'alerte s'affiche dans #rec-refus et s'efface quand la voix revient ; un autre message posé entre-temps reste.
  function silence(oui) {
    if (oui === ecoute.muet) { return; }
    ecoute.muet = oui;
    $('rec').classList.toggle('muet', oui);
    if (oui) { dire('rec-refus', MUET_TITRE + '. ' + MUET_TEXTE); }
    else if ($('rec-refus').textContent === nb(MUET_TITRE + '. ' + MUET_TEXTE)) { dire('rec-refus', ''); }
  }
  // Aucune voix depuis le début, l'alerte affichée, et une mesure encore vivante : la dictée est vide.
  function sansVoix() { return ecoute.muet && !ecoute.entendu && Date.now() - ecoute.mesureLe < 1000; }

  // Écran 1 : la dictée. Le micro s'ouvre au toucher du bouton, s'arrête de lui-même à une minute.
  function liberer() {
    e.demande += 1;
    clearInterval(e.horloge);
    if (e.rec && e.rec.state !== 'inactive') { e.rec.onstop = null; try { e.rec.stop(); } catch (x) { /* déjà arrêté */ } }
    if (e.flux) { e.flux.getTracks().forEach(function (p) { p.stop(); }); }
    arreterEcoute();
    e.flux = null; e.rec = null; e.morceaux = [];
  }
  function refusMicro(titre, texte) {
    arreterEcoute();
    $('rec').classList.remove('on');
    $('rec-etat').textContent = titre;
    dire('rec-refus', texte);
  }
  // L'écran de la dictée attend le toucher de « Commencer l'enregistrement » (Xavier, 2026-12-08, D-0104) : le
  // navigateur ne pose sa question sur le micro qu'à ce moment.
  function pret() {
    liberer();
    e.echec = '';
    $('rec').classList.remove('on');
    $('rec').classList.add('pret');
    $('rec-etat').textContent = 'Prêt';
    microConnu();
    $('rec-temps').textContent = '0:00';
    $('rec-jauge').style.width = '0';
    dire('rec-refus', '');
  }
  // « Votre navigateur va vous demander l'accès au micro » se cache quand le navigateur ne posera pas de question :
  // il le dit (Permissions API) ou un enregistrement a déjà démarré. Sans réponse du navigateur, la ligne reste.
  function microConnu() {
    if (e.microOk) { $('rec').classList.add('micro-ok'); return; }
    try {
      navigator.permissions.query({ name: 'microphone' }).then(function (s) {
        // Accordé ou refusé : aucune question ne viendra (un refus mène au message de « Micro refusé »).
        if (s.state === 'granted') { e.microOk = true; }
        $('rec').classList.toggle('micro-ok', s.state !== 'prompt');
      }, function () {});
    } catch (x) { /* navigateur sans Permissions API : la ligne reste */ }
  }
  function demander() {
    liberer();
    e.echec = '';
    $('rec').classList.remove('on', 'pret');
    $('rec-etat').textContent = 'Autorisez le micro';
    $('rec-temps').textContent = '0:00';
    $('rec-jauge').style.width = '0';
    dire('rec-refus', '');
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
      refusMicro('Micro indisponible', "Ce navigateur n'enregistre pas le son. Ouvrez cette page dans Safari ou Chrome.");
      return;
    }
    // Dans le toucher, avant toute attente.
    preparerEcoute();
    var demande = ++e.demande;
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (flux) {
      // La fenêtre a pu se fermer pendant la question du navigateur, ou une autre demande partir : ce micro se relâche.
      if (demande !== e.demande || !fen.open || fen.dataset.s !== 'dicter') { flux.getTracks().forEach(function (p) { p.stop(); }); return; }
      e.flux = flux;
      e.microOk = true;
      etape('micro');
      $('rec').classList.add('micro-ok');
      demarrer();
    }).catch(function () {
      if (demande !== e.demande) { return; }
      etape('micro_refuse');
      refusMicro('Micro refusé', "Dicta n'a pas accès au micro. Autorisez-le dans les réglages du navigateur, puis touchez « Recommencer ».");
    });
  }
  function demarrer() {
    var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4'].filter(function (t) { return MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t); });
    e.morceaux = [];
    // 32 kbit/s suffisent à la voix : une minute pèse environ 250 Ko, loin de la limite du serveur.
    try { e.rec = types.length ? new MediaRecorder(e.flux, { mimeType: types[0], audioBitsPerSecond: 32000 }) : new MediaRecorder(e.flux, { audioBitsPerSecond: 32000 }); }
    catch (x) { refusMicro('Micro indisponible', "L'enregistrement n'a pas pu démarrer. Touchez « Recommencer »."); liberer(); return; }
    e.rec.ondataavailable = function (ev) { if (ev.data && ev.data.size) { e.morceaux.push(ev.data); } };
    e.rec.start(1000);
    e.debut = Date.now();
    brancherEcoute(e.flux);
    $('rec').classList.add('on');
    $('rec-etat').textContent = 'Enregistrement';
    function battre() {
      var s = Math.min(LIMITE, (Date.now() - e.debut) / 1000);
      $('rec-temps').textContent = chrono(Math.floor(s));
      $('rec-jauge').style.width = (s / LIMITE * 100).toFixed(1) + '%';
      if (s >= LIMITE) { finir(); }
    }
    battre();
    clearInterval(e.horloge);
    e.horloge = setInterval(battre, 200);
  }
  function finir() {
    var rec = e.rec;
    if (!rec || rec.state === 'inactive' || Date.now() - e.arrivee < 600) { return; }
    var duree = Date.now() - e.debut;
    if (duree < MINIMUM * 1000) { dire('rec-refus', 'Parlez ' + MINIMUM + ' secondes au moins, puis touchez « J' + AP + 'ai fini ».'); return; }
    // Rien entendu de toute la dictée : rien ne part, aucun appel payé à l'IA. Le micro se referme ; « Recommencer »
    // en rouvre un, celui qu'on vient de brancher le cas échéant.
    if (sansVoix()) { liberer(); refusMicro(MUET_TITRE, MUET_TEXTE); return; }
    e.duree = duree;
    clearInterval(e.horloge);
    $('rec').classList.remove('on');
    // L'arrêt rend le dernier morceau après coup : l'enregistreur, ses morceaux et le micro sortent de l'état de la
    // fenêtre avant de changer d'écran, pour que rien ne les vide entre-temps.
    var morceaux = e.morceaux, flux = e.flux;
    rec.ondataavailable = function (ev) { if (ev.data && ev.data.size) { morceaux.push(ev.data); } };
    rec.onstop = function () {
      if (flux) { flux.getTracks().forEach(function (p) { p.stop(); }); }
      envoyer(new Blob(morceaux, { type: rec.mimeType || 'audio/webm' }));
    };
    e.rec = null; e.flux = null; e.morceaux = [];
    rec.stop();
    e.essai = null; e.lignes = []; e.retirees = []; e.envoye = ''; e.pdfDe = ''; e.echec = '';
    e.vus.offre = false; e.vus.pdf = false;
    aller('metier');
  }
  function envoyer(son) {
    var corps = formulaire({ duree_ms: String(e.duree), metier: window.dictaMetier || '', parcours: parcours });
    corps.append('audio', son, 'dictee.' + (/mp4/.test(son.type) ? 'm4a' : 'webm'));
    var dictee = ++e.dictee;
    e.envoi = requete('/essai/dictee', corps).then(function (r) {
      if (dictee !== e.dictee) { return false; }
      if (r.code !== 201) { echecDictee(r.donnees, r.code); return false; }
      e.essai = r.donnees;
      recu();
      attendreTexte();
      return true;
    }).catch(function () { if (dictee === e.dictee) { echecDictee(null, 0); } return false; });
  }
  // La transcription arrive pendant que le visiteur choisit son métier : l'écran montre alors ses premiers mots.
  function attendreTexte() {
    if (e.essai && e.essai.etat !== 'transcription') { return; }
    suivre(function (etat) {
      if (!etat || etat.etat === 'transcription') { return false; }
      if (etat.etat === 'echec') { echecDictee(etat, 200); return true; }
      recu();
      return true;
    });
  }
  function echecDictee(donnees, code) {
    cesser();
    e.envoi = Promise.resolve(false);
    if (donnees && donnees.limite === 'essais') { e.essai = e.essai || {}; e.essai.restants = 0; aller('limite'); return; }
    var texte = donnees && donnees.erreur ? donnees.erreur : (code === 0 ? "La dictée n'est pas partie. Vérifiez le réseau, puis refaites-la." : "La dictée n'a pas pu être lue. Refaites-la.");
    e.echec = texte;
    if (fen.dataset.s !== 'metier') { aller('metier'); } else { recu(); }
  }

  // Écran 2 : pendant la transcription, l'entreprise et le métier.
  // L'anneau qui tourne dit « ça travaille » : il se cache quand la dictée est à refaire.
  function temoin(visible) { var t = $('recu-dictee').querySelector('.temoin'); if (t) { t.hidden = !visible; } }
  function recu() {
    var b = $('recu-dictee'), secondes = Math.max(1, Math.round(e.duree / 1000));
    // Une dictée à refaire : son message reste, quel que soit le chemin qui ramène à cet écran.
    if (e.echec) {
      b.classList.remove('ok');
      temoin(false);
      $('recu-titre').textContent = 'Dictée à refaire';
      $('recu-detail').textContent = nb(e.echec);
      return;
    }
    temoin(true);
    var transcrit = e.essai && e.essai.etat !== 'transcription' && e.essai.debut;
    b.classList.toggle('ok', !!transcrit);
    $('recu-titre').textContent = transcrit ? 'Dictée transcrite' : 'Dicta transcrit votre dictée';
    // Pendant la transcription : la durée reçue. Ensuite : les premiers mots, que le visiteur reconnaît.
    $('recu-detail').textContent = transcrit ? '«' + NB + e.essai.debut + NB + '»' : (e.duree ? secondes + NB + (secondes > 1 ? 'secondes reçues.' : 'seconde reçue.') : '');
  }
  function presser(k) {
    $('metiers').querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.metier === k ? 'true' : 'false'); });
  }
  function dePage() { var k = window.dictaMetier; return k && $('metiers').querySelector('[data-metier="' + k + '"]') ? k : null; }
  function choisir(k) {
    if (e.echec) { return; }
    if (e.essai && e.essai.etat === 'pret' && e.essai.metier === k && e.lignes.length) { aller('offre'); return; }
    presser(k);
    dire('metier-refus', '');
    aller('attente');
    var pas = $('etapes-ia').children;
    [].forEach.call(pas, function (li) { li.classList.remove('ok'); });
    dire('attente-note', '');
    Promise.resolve(e.envoi || true).then(function (recue) {
      // La dictée a échoué pendant l'attente : retour à l'écran du métier, où son message dit quoi faire.
      if (!recue) { if (fen.dataset.s === 'attente') { aller('metier'); } return; }
      return poster('/essai/metier', { metier: k, entreprise: $('entreprise').value }).then(function (r) {
        if (r.code === 429) { e.essai = e.essai || {}; e.essai.restants = 0; aller('limite'); return; }
        if (r.code !== 200) { aller('metier'); dire('metier-refus', r.donnees.erreur || "Ce choix n'a pas été enregistré. Réessayez."); return; }
        e.essai = r.donnees;
        rediger();
      });
    }).catch(function () { aller('metier'); dire('metier-refus', "Ce choix n'est pas parti. Vérifiez le réseau, puis réessayez."); });
  }
  // L'attente de l'offre : la transcription finie coche la première étape, l'offre rédigée la seconde.
  function rediger() {
    var pas = $('etapes-ia').children;
    function arrive(etat, attendu) {
      if (attendu > LENT) { dire('attente-note', "C'est plus long que prévu. Gardez cette fenêtre ouverte."); }
      if (!etat) { return false; }
      if (etat.etat === 'echec') { aller('metier'); echecDictee(etat, 200); return true; }
      if (etat.etat !== 'transcription' && pas[0]) { pas[0].classList.add('ok'); }
      if (etat.etat !== 'pret' || !etat.offre) { return false; }
      if (pas[1]) { pas[1].classList.add('ok'); }
      charger(etat.offre);
      setTimeout(function () {
        if (fen.dataset.s !== 'attente') { return; }
        var carte = fen.querySelector('.offre-carte');
        carte.classList.add('arrive');
        aller('offre');
        setTimeout(function () { carte.classList.remove('arrive'); }, 2200);
      }, rm ? 0 : 500);
      return true;
    }
    if (arrive(e.essai, 0) !== true) { suivre(arrive); }
  }

  // Écran 3 : l'offre, que l'on corrige.
  function copie(l) {
    return { id: l.id, groupe: l.groupe, nom: l.designation, q: l.quantite, q0: l.quantite, u: l.unite, prix: l.prix, exemple: l.prix_exemple, dicte: l.prix_dicte,
      choix: l.choix, n: l.nature, base: l.remplace || '', touche: false, retiree: false };
  }
  function charger(offre) {
    // Les lignes d'un même groupe se suivent, dans l'ordre où les groupes paraissent : comme sur le PDF.
    var rang = {}, suivant = 0;
    offre.lignes.forEach(function (l) { var g = l.groupe || ''; if (rang[g] === undefined) { rang[g] = suivant++; } });
    e.lignes = offre.lignes.map(copie).map(function (l, i) { return { l: l, i: i }; })
      .sort(function (a, b) { return (rang[a.l.groupe || ''] - rang[b.l.groupe || '']) || (a.i - b.i); }).map(function (x) { return x.l; });
    e.retirees = []; e.retiree = null; e.sale = false; e.pdfDe = '';
    e.entreprise = offre.entreprise || '';
    if (e.entreprise && !$('entreprise').value) { $('entreprise').value = e.entreprise; }
    e.total = ht();
  }
  function ligne(l, i) {
    var nom = esc(l.nom), attend = l.dicte !== null && l.choix === null;
    var nat = l.n === 'option' ? 'Option, hors du total' : (l.n === 'variante' ? 'Variante, à la place de' + NB + '«' + NB + esc(l.base) + NB + '»' : '');
    var h = '<div class="ligne' + (attend ? ' av' : '') + (nat ? ' hors' : '') + '" data-i="' + i + '" tabindex="-1">' + nb(nom)
      + (nat ? '<span class="nat">' + nat + '</span>' : '')
      + '<div class="q"><span class="saisie"><button type="button" class="pas-q" data-pas="-1" aria-label="Moins, ' + nom + '">' + TRAIT + '</button>'
      + '<input class="qte" type="number" min="0" step="any" inputmode="decimal" value="' + qte(l.q) + '" aria-label="Quantité, ' + nom + '">'
      + '<button type="button" class="pas-q" data-pas="1" aria-label="Plus, ' + nom + '">' + CROIX + '</button>'
      + '<span class="unite">' + esc(l.u) + ' × <input class="prix-u" type="text" inputmode="decimal" maxlength="9" autocomplete="off" value="' + (l.prix / 100).toFixed(2) + '" aria-label="Prix, ' + nom + '"></span></span><b class="montant">' + fmt(montant(l)) + '</b></div>';
    if (l.choix === 'mien') {
      h += MIEN;
    } else if (attend) {
      h += '<div class="rem">' + ALERTE + '<span>Prix dicté ' + fmt(l.dicte) + ', prix d' + AP + 'exemple ' + fmt(l.exemple !== null ? l.exemple : l.prix) + '</span></div>'
        + '<div class="choix-prix"><button type="button" class="okbtn" data-prix="dicte">Prendre ' + fmt(l.dicte) + '</button><button type="button" class="okbtn clair" data-prix="exemple">Garder ' + fmt(l.exemple !== null ? l.exemple : l.prix) + '</button></div>';
    } else if (l.touche && l.choix) {
      h += '<div class="pris">' + COCHE + '<span>' + (l.choix === 'dicte' ? fmt(l.prix) + ' pris pour cette offre.' : 'Prix d' + AP + 'exemple gardé' + NB + ': ' + fmt(l.prix) + '.') + '</span></div>';
    }
    return h + '</div>';
  }
  // Les lignes rangées par groupe (pièce, zone, catégorie) : le premier groupe a son titre dans la page, les suivants
  // reçoivent le leur ici.
  function dessiner() {
    var h = '', premier = true, courant = null;
    e.lignes.forEach(function (l, i) {
      var g = l.groupe || '';
      if (premier) { courant = g; premier = false; }
      else if (g !== courant) { courant = g; h += '<div class="piece"><span>' + esc(g || 'Général') + '</span><b data-sous="' + esc(g) + '"></b></div>'; }
      h += ligne(l, i);
    });
    $('o-lignes').innerHTML = h;
    $('o-piece').textContent = e.lignes.length && e.lignes[0].groupe ? e.lignes[0].groupe : (e.essai && e.essai.offre ? e.essai.offre.titre : '');
  }
  function bloc(i) { return $('o-lignes').querySelector('.ligne[data-i="' + i + '"]'); }
  // Le total suit chaque changement : il défile de l'ancien montant au nouveau.
  function sommes(anime) {
    var n = ht(), b = $('o-total'), pied = $('p-total'), avant = e.total, t0, sous = {}, premier = e.lignes.length ? (e.lignes[0].groupe || '') : '';
    function montrer(v) { var t = 'CHF' + NB + fmt(v); b.textContent = t; pied.textContent = t; }
    e.lignes.forEach(function (l) { var g = l.groupe || ''; sous[g] = (sous[g] || 0) + (l.n === 'ligne' ? montant(l) : 0); });
    $('o-sous').textContent = fmt(sous[premier] || 0);
    $('o-lignes').querySelectorAll('[data-sous]').forEach(function (x) { x.textContent = fmt(sous[x.dataset.sous] || 0); });
    e.total = n;
    cancelAnimationFrame(e.image);
    if (!anime || avant === n || rm) { montrer(n); return; }
    [b, pied].forEach(function (x) { x.classList.remove('bouge'); void x.offsetWidth; x.classList.add('bouge'); });
    t0 = performance.now();
    (function pas(t) {
      var k = Math.min(1, (t - t0) / 420), v = avant + (n - avant) * (1 - Math.pow(1 - k, 3));
      montrer(k < 1 ? Math.round(v / 100) * 100 : n);
      if (k < 1) { e.image = requestAnimationFrame(pas); }
    })(t0);
  }
  function offre() {
    var o = e.essai && e.essai.offre ? e.essai.offre : null, saisie = $('entreprise').value.trim();
    $('o-entreprise').textContent = saisie || 'Votre entreprise';
    $('o-entreprise').classList.toggle('vide', !saisie);
    $('o-numero').textContent = 'Offre n°' + NB + (o ? o.numero : 1);
    $('o-client').textContent = o ? [o.client, o.lieu].filter(Boolean).join(', ') : '';
    $('o-dit').textContent = o ? o.dictee : '';
    lire(false);
    dessiner();
    e.retiree = null; $('o-retiree').hidden = true;
    dire('offre-refus', '');
    sommes(false);
  }
  // Une quantité à zéro retire la ligne (décision de Xavier du 28 novembre). La dernière ligne retirée se reprend.
  function retirer(i) {
    var l = e.lignes.splice(i, 1)[0];
    l.retiree = true; e.sale = true; e.version += 1;
    e.retirees.push(l);
    e.retiree = { i: i, l: l };
    dessiner();
    $('o-retiree-nom').textContent = l.nom;
    $('o-retiree').hidden = false;
    sommes(true);
    $('o-annuler').focus({ preventScroll: true });
  }
  function remettre() {
    if (!e.retiree) { return; }
    var l = e.retiree.l, i = e.retiree.i;
    l.q = l.q0 > 0 ? l.q0 : 1000; l.retiree = false; e.sale = true; e.version += 1;
    e.retirees = e.retirees.filter(function (x) { return x !== l; });
    e.lignes.splice(i, 0, l);
    e.retiree = null; $('o-retiree').hidden = true;
    dessiner();
    sommes(true);
    if (bloc(i)) { bloc(i).focus({ preventScroll: true }); }
  }
  // Sur téléphone, la dictée tient en deux lignes ; un toucher la montre en entier.
  function lire(tout) {
    $('dit-bloc').classList.toggle('ouvert', tout);
    $('dit-plus').setAttribute('aria-expanded', tout ? 'true' : 'false');
    $('dit-plus').textContent = tout ? 'Replier' : 'Tout lire';
  }
  function quantite(b, v) {
    var l = e.lignes[+b.dataset.i];
    l.q = isFinite(v) && v >= 0 ? Math.round(Math.min(9999, v) * 1000) : 0;
    e.sale = true; e.version += 1;
    b.querySelector('.montant').textContent = fmt(montant(l));
    sommes(true);
  }
  // Les corrections partent au serveur d'un coup, avant le PDF et avant le courriel : le PDF porte ce que l'écran montre.
  function synchroniser() {
    var nom = $('entreprise').value.trim();
    if (!e.essai || e.essai.etat !== 'pret' || (!e.sale && nom === e.entreprise)) { return Promise.resolve(true); }
    var version = e.version;
    var saisies = e.lignes.concat(e.retirees).map(function (l) {
      return { id: l.id, quantite: l.q, prix: l.touche && l.choix === 'mien' ? l.prix : null, choix: l.touche ? l.choix : null, retiree: l.retiree };
    });
    return poster('/essai/offre', { entreprise: nom, lignes: JSON.stringify(saisies) }).then(function (r) {
      if (r.code !== 200) { dire('offre-refus', r.donnees.erreur || "Vos changements n'ont pas été enregistrés. Réessayez."); return false; }
      e.essai = r.donnees; e.entreprise = nom; e.pdfDe = '';
      // Une correction faite pendant l'envoi n'est pas partie : tout reste à envoyer au prochain passage.
      if (version === e.version) { e.sale = false; e.lignes.forEach(function (l) { l.touche = false; }); }
      return true;
    }).catch(function () { dire('offre-refus', "Vos changements ne sont pas partis. Vérifiez le réseau, puis réessayez."); return false; });
  }

  // Écran 4 : le haut de la première page du vrai PDF, dessiné par le lecteur PDF de l'application ; le PDF complet
  // part par courriel. Le serveur dit où couper : juste au-dessus des totaux.
  function dessinerPdf() {
    var cadre = fen.querySelector('.vis-img'), image = $('pdf-img'), cle = String(e.total) + '|' + $('entreprise').value.trim() + '|' + e.lignes.length;
    if (!cadre || e.pdfDe === cle) { return; }
    e.pdfDe = cle;
    if (image) { image.hidden = true; }
    cadre.querySelectorAll('canvas').forEach(function (x) { x.remove(); });
    dire('pdf-attente', 'Préparation du PDF…');
    var coupe = 1;
    fetch('/essai/apercu.pdf', { credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) { throw new Error('PDF ' + r.status); }
      coupe = Math.min(1, Math.max(0.2, parseFloat(r.headers.get('X-Dicta-Coupe') || '1') || 1));
      return r.arrayBuffer();
    }).then(function (octets) {
      return import(PDFJS + 'pdf.min.js').then(function (pdfjs) {
        pdfjs.GlobalWorkerOptions.workerSrc = PDFJS + 'pdf.worker.min.js';
        // La CSP interdit eval : isEvalSupported est coupé, comme dans apercu-pdf.js.
        return pdfjs.getDocument({ data: new Uint8Array(octets), isEvalSupported: false }).promise;
      });
    }).then(function (doc) { return doc.getPage(1); }).then(function (page) {
      var vue = page.getViewport({ scale: 1400 / page.getViewport({ scale: 1 }).width }), toile = d.createElement('canvas');
      toile.width = Math.floor(vue.width);
      toile.height = Math.floor(vue.height * coupe);
      toile.setAttribute('role', 'img');
      toile.setAttribute('aria-label', 'Haut de la première page du PDF de votre offre.');
      return page.render({ canvas: toile, canvasContext: toile.getContext('2d'), viewport: vue }).promise.then(function () {
        if (e.pdfDe !== cle) { return; }
        cadre.querySelectorAll('canvas').forEach(function (x) { x.remove(); });
        cadre.insertBefore(toile, cadre.firstChild);
        dire('pdf-attente', '');
      });
    }).catch(function () {
      e.pdfDe = '';
      dire('pdf-attente', "L'aperçu ne s'affiche pas. Vous pouvez quand même recevoir votre offre en PDF par courriel.");
    });
  }
  function pdf() {
    var o = e.essai && e.essai.offre ? e.essai.offre : null, client = o && o.client ? o.client : '';
    $('pdf-nom').textContent = 'Offre n°' + NB + (o ? o.numero : 1) + (client ? ', ' + client : '');
    $('vis-page').classList.toggle('parti', !!e.envoye);
    $('apercu').classList.toggle('parti', !!e.envoye);
    $('e-client').textContent = client || 'votre client';
    $('form-recevoir').hidden = !!e.envoye;
    $('etat-envoye').hidden = !e.envoye;
    $('envoye-courriel').textContent = e.envoye;
  }

  // La limite du jour atteinte : la dernière offre se reçoit par courriel, qui porte aussi le bouton du compte
  // (Xavier, 2026-12-04, variante A). Après une dictée refusée, l'offre n'est plus dans la fenêtre : elle se relit.
  // Sans offre à recevoir (adresse IP partagée, offre encore en rédaction), seul le lien des questions reste.
  function limite() {
    var choix = $('limite-choix');
    function montrer() { choix.hidden = !(e.essai && e.essai.etat === 'pret' && e.lignes.length); }
    montrer();
    if (!choix.hidden) { return; }
    requete('/essai/etat').then(function (r) {
      if (fen.dataset.s !== 'limite' || r.code !== 200 || r.donnees.etat !== 'pret' || !r.donnees.offre) { return; }
      e.essai = r.donnees;
      e.envoye = r.donnees.courriel || '';
      charger(r.donnees.offre);
      e.vus.dicter = true; e.vus.metier = true; e.vus.offre = true;
      montrer();
    }).catch(function () { /* sans réseau, le lien des questions reste */ });
  }

  // D'un écran à l'autre.
  function aller(s) {
    if (s === 'offre') { etape('offre'); }
    // Les offres d'essai du jour sont dictées : la dictée suivante s'arrête sur un message, l'offre en cours reste là.
    if (s === 'dicter' && restants() <= 0) { s = 'limite'; }
    var courant = s === 'attente' ? 'metier' : (s === 'limite' ? 'dicter' : s);
    if (s !== 'dicter') { liberer(); }
    if (s !== 'metier' && s !== 'attente') { cesser(); }
    if (s === 'dicter') { cesser(); e.vus = {}; presser(''); dire('courriel-refus', ''); }
    if (s === 'metier') {
      recu();
      // Le métier de la page, déjà choisi : un bouton pour continuer ; les autres métiers restent au choix.
      var suite = $('metier-suite'), k = dePage();
      if (suite) { suite.hidden = !k; if (k) { suite.textContent = nb('Continuer : ' + $('metiers').querySelector('[data-metier="' + k + '"]').textContent); presser(k); } }
    }
    if (s === 'offre') { offre(); }
    if (s === 'pdf') { pdf(); }
    e.vus[courant] = true;
    e.arrivee = Date.now();
    fen.dataset.s = s;
    fen.querySelectorAll('.essai-pas button').forEach(function (b) {
      var k = b.dataset.aller;
      if (k === courant) { b.setAttribute('aria-current', 'step'); } else { b.removeAttribute('aria-current'); }
      b.classList.toggle('vu', !!e.vus[k]);
      b.disabled = !e.vus[k] || s === 'attente' || s === 'limite' || (k === 'dicter' && courant !== 'dicter');
    });
    // Le nouvel écran reprend en haut et reçoit le focus : la touche Tab part de son contenu.
    var corps = fen.querySelector('.essai-corps');
    corps.scrollTop = 0;
    // La première ligne à confirmer (prix dicté contre prix d'exemple) vient au milieu de l'écran.
    if (s === 'offre') {
      var av = corps.querySelector('.ligne.av');
      if (av) {
        var pied = fen.querySelector('.essai-pied'), cache = pied ? Math.max(0, corps.getBoundingClientRect().bottom - pied.getBoundingClientRect().top) : 0;
        var haut = av.getBoundingClientRect().top - corps.getBoundingClientRect().top;
        corps.scrollTop = Math.max(0, haut - Math.max(16, (corps.clientHeight - cache - av.offsetHeight) / 2));
      }
    }
    if (fen.open) { corps.focus({ preventScroll: true }); }
    if (s === 'dicter') { pret(); }
    if (s === 'limite') { limite(); }
    if (s === 'pdf') {
      synchroniser().then(function (fait) {
        if (fen.dataset.s !== 'pdf') { return; }
        if (fait) { dessinerPdf(); } else { dire('pdf-attente', "Vos changements n'ont pas été enregistrés. Revenez à l'offre, puis réessayez."); }
      });
    }
  }
  function ouvrir() {
    etape('essai');
    if (!fen.open) { if (fen.showModal) { fen.showModal(); } else { fen.setAttribute('open', ''); } }
    // Rouverte après la croix, elle revient au dernier écran ; sans dictée finie, elle repart de la dictée.
    var ou = e.dernier || 'dicter';
    if (ou === 'offre' && !e.lignes.length) { ou = 'dicter'; }
    aller(ou);
    if (ou === 'attente') { rediger(); }
    if (ou === 'metier') { attendreTexte(); }
  }
  // À la fermeture : une dictée en cours est perdue, une attente continue sur le serveur, le reste se retrouve tel quel.
  function quitter() {
    var s = fen.dataset.s;
    liberer(); cesser();
    if (s === 'offre' || s === 'pdf') { synchroniser(); }
    if (s === 'dicter' || s === 'limite') { e.dernier = e.lignes.length ? 'offre' : null; }
    else if (s === 'metier' || s === 'attente') { e.dernier = e.essai && (e.essai.etat === 'redaction' || e.essai.etat === 'pret') && e.essai.metier ? 'attente' : (e.essai || e.envoi ? 'metier' : null); }
    else { e.dernier = s; }
    libelles();
  }
  // Les boutons de la page disent ce qui attend le visiteur : sa première dictée, ou l'offre qu'il a laissée. Un essai
  // devenu compte ne retient personne : le micro ouvre une dictée, « Se connecter » seul mène à la connexion
  // (Xavier, 4 décembre).
  function libelles() {
    var texte = e.dernier ? 'Reprendre mon offre' : 'Dicter ma première offre';
    d.querySelectorAll('.libelle-essai').forEach(function (s) { s.textContent = texte; });
    d.body.classList.toggle('offre-en-cours', !!e.dernier);
  }
  function fermer() { if (fen.close && fen.open) { fen.close(); } else { fen.removeAttribute('open'); quitter(); } }

  // Les métiers rangés par activité, comme la liste du haut de page (E7 de Xavier, 2026-12-02).
  var METIERS = window.DICTA_METIERS || {};
  var GROUPES = [['Bâtiment', ['peintre', 'platrier', 'carreleur', 'macon', 'sanitaire', 'menuisier', 'sols', 'autre']],
    ['Extérieur', ['paysagiste']], ['Prestations', ['informatique', 'conseil', 'marketing', 'prestation']]];
  var ranges = [].concat.apply([], GROUPES.map(function (g) { return g[1]; }));
  Object.keys(METIERS).forEach(function (k) { if (ranges.indexOf(k) < 0) { GROUPES[GROUPES.length - 1][1].push(k); } });
  $('metiers').innerHTML = GROUPES.map(function (g) {
    var ks = g[1].filter(function (k) { return METIERS[k]; });
    return ks.length ? '<p class="metiers-t">' + esc(g[0]) + '</p>' + ks.map(function (k) {
      return '<button type="button" data-metier="' + k + '" aria-pressed="false">' + esc(METIERS[k].libelle) + '</button>';
    }).join('') : '';
  }).join('');

  d.querySelectorAll('[data-essai]').forEach(function (b) { b.addEventListener('click', ouvrir); });
  // Chaque micro de la page ouvre la dictée : le repérage est dans vente.js, chargé avant ce script.
  window.dictaMicros(ouvrir, 'Dicter ma première offre');
  // Sur téléphone, la barre du bas s'efface dès qu'un bouton qui ouvre la dictée, ou la carte du contact, est à l'écran.
  var visibles = new Set();
  if ('IntersectionObserver' in window) {
    var veille = new IntersectionObserver(function (es) {
      es.forEach(function (x) { if (x.isIntersecting) { visibles.add(x.target); } else { visibles.delete(x.target); } });
      d.body.classList.toggle('haut-visible', visibles.size > 0);
    }, { threshold: [0, 0.5] });
    d.querySelectorAll('[data-essai]').forEach(function (x) { if (!x.closest('.pouce') && !x.closest('.bande')) { veille.observe(x); } });
    if ($('agenda')) { veille.observe($('agenda')); }
  }

  fen.addEventListener('click', function (ev) {
    var c = ev.target.closest('[data-fermer],[data-aller],[data-metier],[data-metier-suite],[data-prix],[data-pas],[data-vers-appel]');
    if (ev.target === fen) { fermer(); return; }
    // closest() remonte jusqu'à la page : un attribut de même nom hors de la fenêtre ne doit rien déclencher.
    if (!c || !fen.contains(c)) { return; }
    if (c.hasAttribute('data-vers-appel')) {
      // Le lien ferme la fenêtre, puis pose la section sous la bande collante, quelle que soit sa hauteur.
      var cible = d.querySelector(c.getAttribute('href')), bande = d.querySelector('.bande');
      ev.preventDefault();
      fermer();
      setTimeout(function () {
        if (cible) { window.scrollTo({ top: cible.getBoundingClientRect().top + window.pageYOffset - (bande ? bande.offsetHeight : 0) - 8, behavior: 'instant' }); }
      }, 80);
    }
    else if (c.hasAttribute('data-fermer')) { fermer(); }
    else if (c.dataset.aller) { if (!c.disabled) { aller(c.dataset.aller); } }
    else if (c.dataset.metier) { if (Date.now() - e.arrivee > 450) { choisir(c.dataset.metier); } }
    else if (c.hasAttribute('data-metier-suite')) { if (Date.now() - e.arrivee > 450 && dePage()) { choisir(dePage()); } }
    else if (c.dataset.pas) {
      var b = c.closest('.ligne'), champ = b.querySelector('.qte'), l0 = e.lignes[+b.dataset.i];
      var v = Math.min(9999, Math.max(0, Math.round(l0.q + (+c.dataset.pas) * 1000) / 1000));
      if (v === 0) { retirer(+b.dataset.i); return; }
      champ.value = v;
      quantite(b, v);
    } else if (c.dataset.prix) {
      var b2 = c.closest('.ligne'), i = +b2.dataset.i, l = e.lignes[i];
      l.choix = c.dataset.prix; l.touche = true; e.sale = true; e.version += 1;
      l.prix = l.choix === 'dicte' ? l.dicte : (l.exemple !== null ? l.exemple : l.prix);
      b2.outerHTML = ligne(l, i);
      if (bloc(i)) { bloc(i).focus({ preventScroll: true }); }
      sommes(true);
    }
  });
  fen.addEventListener('close', quitter);
  $('rec-fin').addEventListener('click', finir);
  $('rec-encore').addEventListener('click', demander);
  $('rec-go').addEventListener('click', demander);
  // « Passer la dictée et créer mon compte » (Xavier, 2026-12-05) : l'enregistrement s'arrête sans que rien parte (liberer
  // retire l'envoi de l'arrêt), puis la page du compte gratuit s'ouvre.
  $('rec-passer').addEventListener('click', function (ev) {
    ev.preventDefault();
    liberer();
    location.assign(this.getAttribute('href'));
  });
  $('refaire').addEventListener('click', function () { e.envoi = null; e.dictee += 1; e.echec = ''; aller('dicter'); });
  $('o-annuler').addEventListener('click', remettre);
  $('o-lignes').addEventListener('input', function (ev) {
    var b = ev.target.closest('.ligne'), l = b ? e.lignes[+b.dataset.i] : null;
    if (!l) { return; }
    if (ev.target.classList.contains('prix-u')) {
      var vp = parseFloat(String(ev.target.value).replace(/[\s'\u2019\u00A0\u202F]/g, '').replace(',', '.'));
      l.prix = isFinite(vp) && vp >= 0 ? Math.round(Math.min(99999, vp) * 100) : 0;
      l.choix = 'mien'; l.touche = true; e.sale = true; e.version += 1;
      b.querySelector('.montant').textContent = fmt(montant(l));
      sommes(true);
      return;
    }
    if (ev.target.classList.contains('qte')) { quantite(b, parseFloat(String(ev.target.value).replace(',', '.'))); }
  });
  $('o-lignes').addEventListener('change', function (ev) {
    var b = ev.target.closest('.ligne'), i = b ? +b.dataset.i : -1, l = e.lignes[i];
    if (!l) { return; }
    if (ev.target.classList.contains('prix-u')) {
      // La ligne n'est pas redessinée : un toucher sur « plus » juste après ne doit pas tomber dans le vide.
      if (l.choix !== 'mien') { return; }
      ev.target.value = (l.prix / 100).toFixed(2);
      b.classList.remove('av');
      b.querySelectorAll('.rem, .choix-prix, .pris').forEach(function (x) { x.remove(); });
      b.insertAdjacentHTML('beforeend', MIEN);
      return;
    }
    if (!ev.target.classList.contains('qte')) { return; }
    // Le champ quitté à zéro (ou vidé, ou négatif) retire la ligne ; sinon il reprend la valeur comptée.
    if (l.q === 0) { retirer(i); } else { ev.target.value = qte(l.q); }
  });
  // L'aperçu du PDF ne se glisse pas et n'ouvre pas le menu « Enregistrer l'image ».
  $('vis-page').addEventListener('contextmenu', function (ev) { ev.preventDefault(); });
  $('form-recevoir').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var c = $('courriel').value.trim(), bon = /^[^\s@]+@[^\s@.]+(\.[^\s@.]+)*\.[^\s@.]{2,}$/.test(c), bouton = ev.target.querySelector('[type="submit"]');
    dire('courriel-refus', bon ? '' : (c ? 'Ce courriel ne semble pas valide.' : 'Indiquez votre courriel.'));
    if (!bon) { $('courriel').focus(); return; }
    bouton.disabled = true;
    synchroniser().then(function (fait) {
      if (!fait) { bouton.disabled = false; dire('courriel-refus', "Vos changements n'ont pas été enregistrés. Revenez à l'offre, puis réessayez."); return; }
      return poster('/essai/courriel', { courriel: c }).then(function (r) {
        bouton.disabled = false;
        if (r.code !== 200) { dire('courriel-refus', r.donnees.erreur || "Votre offre n'est pas partie. Réessayez."); return; }
        e.essai = r.donnees;
        e.envoye = r.donnees.courriel || c; e.envoyeLe = Date.now();
        pdf();
        // La consigne du compte (Xavier, 2026-12-04, après un essai où le testeur ne l'avait pas vue) : le bloc de
        // l'offre partie reçoit le focus, et la carte de la consigne vient au milieu de l'écran.
        $('etat-envoye').focus({ preventScroll: true });
        $('consigne-compte').scrollIntoView({ block: 'center' });
      });
    }).catch(function () { bouton.disabled = false; dire('courriel-refus', "Votre offre n'est pas partie. Vérifiez le réseau, puis réessayez."); });
  });
  $('courriel').addEventListener('input', function () { dire('courriel-refus', ''); });
  // Le compte gratuit ne se crée pas ici : le bouton du courriel reçu le crée, et prouve l'adresse (Xavier, 3 décembre).
  // Sur téléphone, un toucher agrandit l'aperçu du PDF (le même dessin, que l'on fait glisser) ; un second le replie.
  $('vis-page').addEventListener('click', function () {
    var v = this, l = v.querySelector('.loupe');
    v.classList.toggle('grand');
    if (l) { l.style.transform = ''; }
    v.scrollLeft = 0;
  });
  // L'indication « Glissez pour tout voir » suit le glissement : elle reste dans le cadre.
  $('vis-page').addEventListener('scroll', function () { var l = this.querySelector('.loupe'); if (l) { l.style.transform = 'translateX(' + this.scrollLeft + 'px)'; } });
  $('dit-plus').addEventListener('click', function () { lire(this.getAttribute('aria-expanded') !== 'true'); });
  // Une adresse mal tapée se corrige : l'offre repart, le lien parti vers l'ancienne adresse ne vaut plus.
  $('corriger').addEventListener('click', function () {
    if (Date.now() - e.envoyeLe < 700) { return; }
    e.envoye = ''; pdf(); $('courriel').focus();
  });

  // Au chargement : l'essai de ce navigateur, s'il en a un, attend derrière « Reprendre mon offre ».
  requete('/essai/etat').then(function (r) {
    if (r.code !== 200 || r.donnees.etat === 'aucun' || fen.open) { return; }
    e.essai = r.donnees;
    e.envoye = r.donnees.courriel || '';
    if (r.donnees.etat === 'pret' && r.donnees.offre) {
      charger(r.donnees.offre);
      e.vus = { dicter: true, metier: true, offre: true };
      e.dernier = e.envoye ? 'pdf' : 'offre';
    } else if (r.donnees.etat === 'redaction') {
      e.vus = { dicter: true, metier: true }; e.dernier = 'attente'; e.envoi = Promise.resolve(true);
    } else if (r.donnees.etat === 'metier' || r.donnees.etat === 'transcription') {
      e.vus = { dicter: true }; e.dernier = 'metier'; e.envoi = Promise.resolve(true);
    }
    libelles();
  }).catch(function () { /* sans réseau, la page reste lisible ; l'essai se lira à l'ouverture */ });
})();
