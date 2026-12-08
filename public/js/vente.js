// La page de vente de Dicta (chantier 2026-11-27_site-vente) : vidéo, calculette, tarifs, contact. Chargé en fin de
// page, après le balisage. La fenêtre de l'essai sans compte a son propre script (essai.js) ; le réglage par métier
// aussi (metier.js). Aucun script en ligne : la CSP du site est fermée.
(function () {
  'use strict';
  var NB = String.fromCharCode(0xA0), AP = String.fromCharCode(0x2019);
  var d = document;
  function $(id) { return d.getElementById(id); }
  function fmt(n) { var s = (Math.round(n * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, AP) + '.' + s[1]; }
  function mille(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, AP); }
  var rm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var tel = matchMedia('(max-width: 860px)').matches;
  var jeton = (d.querySelector('meta[name="csrf"]') || {}).content || '';

  // Envoi d'un formulaire de la page : le jeton CSRF vient de la balise meta, la réponse est du JSON.
  // Un 403 : la session a changé depuis l'ouverture de la page (compte créé par le lien du courriel dans un autre
  // onglet, constaté le 2026-12-04). La page redemande un jeton et renvoie, une seule fois.
  function poster(chemin, champs, repris) {
    var corps = new FormData();
    corps.append('_csrf', jeton);
    Object.keys(champs).forEach(function (k) { corps.append(k, champs[k]); });
    return fetch(chemin, { method: 'POST', body: corps, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) {
      if (r.status === 403 && !repris) {
        return fetch('/jeton', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
          .then(function (n) { return n.ok ? n.json() : {}; })
          .then(function (n) {
            if (!n.jeton) { return { code: 403, donnees: { erreur: 'Rechargez la page, puis réessayez.' } }; }
            jeton = n.jeton;
            return poster(chemin, champs, true);
          });
      }
      return r.json().catch(function () { return {}; }).then(function (j) {
        return { code: r.status, donnees: r.status === 403 ? { erreur: 'Rechargez la page, puis réessayez.' } : j };
      });
    });
  }
  window.dictaPoster = poster;

  // Chaque micro dessiné dans la page devient un bouton (demande de Xavier, 28 novembre) : celui de la démonstration
  // du haut, ceux de « Comment dicter ». Hors d'un bloc masqué aux lecteurs d'écran, il s'atteint au clavier.
  function micros(action, libelle) {
    d.querySelectorAll('svg').forEach(function (s) {
      // Le repère « vous » de la carte de la Suisse reste hors du lot : le bouton du chantier le recouvre.
      if (s.innerHTML.indexOf('M5 11a7 7 0 0 0 14 0') < 0 || s.closest('button, a, dialog, .pt')) { return; }
      var m = s.closest('.micro, .rond, .dite') || s.parentElement;
      if (m.classList.contains('ouvre')) { return; }
      m.classList.add('ouvre');
      m.addEventListener('click', action);
      if (m.classList.contains('micro')) { m.removeAttribute('aria-hidden'); }
      if (m.closest('[aria-hidden="true"]')) { return; }
      m.setAttribute('role', 'button'); m.setAttribute('tabindex', '0');
      if (!m.classList.contains('dite')) { m.setAttribute('aria-label', libelle); }
      m.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); action(); } });
    });
    // La carte de la Suisse (Xavier, 2026-12-04) : le micro « Votre chantier » ouvre aussi. Le bouton de la ville où
    // le chantier est posé recouvre ce micro : c'est lui qu'on touche. Une autre ville déplace le chantier, comme
    // avant (site.js). L'écoute se fait à la descente, sur la carte : elle lit l'état d'avant le clic, quel que
    // soit l'ordre de chargement des scripts.
    var carte = $('carte-d');
    if (carte) {
      carte.addEventListener('click', function (ev) {
        var lieu = ev.target.closest ? ev.target.closest('.lieu') : null;
        if (lieu && lieu.getAttribute('aria-pressed') === 'true') { action(); }
      }, true);
    }
  }
  window.dictaMicros = micros;

  // L'artisan connecté revoit la page sans fenêtre d'essai : ses boutons et ses micros mènent à ses offres. Sans
  // cela un micro qui bat ne répondait à rien (Xavier, 2026-12-03, sur « /decouvrir »).
  if (!$('essai')) {
    var versDicta = function () { location.href = '/'; };
    d.querySelectorAll('[data-essai]').forEach(function (b) {
      var libelle = b.querySelector('.libelle-essai');
      (libelle || b).textContent = 'Ouvrir Dicta';
      b.addEventListener('click', versDicta);
    });
    micros(versDicta, 'Ouvrir Dicta');
  }

  // La vidéo : verticale sur téléphone, 16:9 sur grand écran.
  var video = $('video-dicta');
  if (video) {
    if (tel && video.dataset.afficheV) { video.poster = video.dataset.afficheV; }
    video.src = tel ? video.dataset.v : video.dataset.h;
  }

  // « Faites le compte avec vos chiffres. » : six réglages que le visiteur change ; la page n'affirme rien à sa place.
  var zone = $('calculette');
  if (zone) {
    var v = function (k) { var e = $('c-' + k); return e ? +e.dataset.v : 0; };
    var duree = function (min) { min = Math.round(min); var h = Math.floor(min / 60), m = min % 60; return h ? h + NB + 'h' + (m ? NB + (m < 10 ? '0' : '') + m : '') : m + NB + 'min'; };
    var long = function (min) { min = Math.round(min); var hh = Math.floor(min / 60), mm = min % 60; return hh ? hh + NB + (hh > 1 ? 'heures' : 'heure') + (mm ? ' ' + mm : '') : mm + NB + (mm > 1 ? 'minutes' : 'minute'); };
    var un = function (x) { return String(Math.round(x * 10) / 10).replace('.', ','); };
    var mettre = function (id, t) { zone.querySelectorAll('[data-v-out="' + id + '"]').forEach(function (e) { e.textContent = t; }); };
    var ecrire = function (id, t) { var e = $(id); if (e) { e.textContent = t; } };
    var calculer = function () {
      var o = v('offres'), mi = v('minutes'), h = v('heure'), mt = v('montant'), sa = v('sans'), ra = v('rappel');
      var minMois = o * mi, tempsFr = minMois / 60 * h, sansNb = o * sa / 10, sign = sansNb * ra / 10, recup = sign * mt, anOff = Math.round(sign * 12);
      // Le prix annuel ramené au mois (Xavier, 2026-12-02 : « met plutôt dès 39 »).
      var solo = o <= 20, abo = solo ? 44 : 88, aboAn = solo ? 468 : 948, ratio = tempsFr / abo;
      mettre('heures-long', long(minMois)); mettre('abo-min-long', long(abo / h * 60));
      mettre('heures', duree(minMois)); mettre('temps-fr', mille(tempsFr) + NB + 'francs'); mettre('heure', h); mettre('offres', o);
      mettre('minutes', mi + NB + 'min'); mettre('sans-nb', un(sansNb)); mettre('sign', un(sign)); mettre('montant', mille(mt));
      mettre('sans', sa); mettre('rappel', ra);
      mettre('recup', mille(recup) + NB + 'francs'); mettre('an-off', anOff + NB + (anOff > 1 ? 'offres' : 'offre'));
      mettre('heures-an', mille(minMois * 12 / 60) + NB + 'heures');
      mettre('jours', mille(minMois * 12 / 60 / 8) + NB + (Math.round(minMois * 12 / 60 / 8) > 1 ? 'journées' : 'journée'));
      mettre('recup-an', mille(recup * 12) + NB + 'francs');
      mettre('abo-nom', solo ? 'Dicta Solo' : 'Dicta Équipe'); mettre('abo', abo); mettre('abo-an', mille(aboAn));
      mettre('abo-min', duree(abo / h * 60)); mettre('abo-an-duree', duree(aboAn / h * 60));
      mettre('ratio', ratio >= 2 ? 'plus de ' + Math.floor(ratio) + NB + 'fois' : (ratio >= 1 ? 'plus que' : 'moins que'));
      // Les sorties de la première calculette, que la feuille garde hors de vue sur cette page.
      var hh = Math.floor(minMois / 60), mm = minMois % 60;
      ecrire('c-heures', !mm ? hh + NB + (hh > 1 ? 'heures' : 'heure') : (!hh ? mm + NB + 'minutes' : hh + NB + (hh > 1 ? 'heures' : 'heure') + ' ' + mm + NB + 'minutes'));
      ecrire('c-gagne', minMois === 60 ? 'rendue' : 'rendues');
      ecrire('c-francs', mille(tempsFr) + NB + 'francs');
      ecrire('c-heure-r', h); ecrire('c-offres-r', o);
      ecrire('c-recup', mille(recup) + NB + 'francs');
      ecrire('c-an', anOff + NB + (anOff > 1 ? 'offres' : 'offre'));
      if (!rm) { zone.querySelectorAll('.saute-f').forEach(function (e) { e.classList.remove('bouge'); void e.offsetWidth; e.classList.add('bouge'); }); }
    };
    zone.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-c]');
      if (!b) { return; }
      var s = $('c-' + b.dataset.c), val = Math.min(+s.dataset.max, Math.max(+s.dataset.min, +s.dataset.v + (+b.dataset.pas)));
      s.dataset.v = val;
      s.textContent = (val >= 1000 ? fmt(val).split('.')[0] : val) + (s.dataset.u ? NB + s.dataset.u.replace(/ /g, NB) : '');
      calculer();
    });
    // Le réglage par métier (metier.js) pose le montant moyen d'une offre, puis demande le calcul.
    zone.addEventListener('dicta-recalcul', calculer);
    calculer();
  }

  // Les tarifs : au mois ou à l'année. Les deux prix sont dans la page, le sélecteur montre l'un ou l'autre.
  var tarifs = $('tarifs');
  if (tarifs) {
    tarifs.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-rythme-choix]');
      if (!b || b.getAttribute('aria-pressed') === 'true') { return; }
      tarifs.dataset.rythme = b.dataset.rythmeChoix;
      tarifs.querySelectorAll('[data-rythme-choix]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      if (!rm) { tarifs.querySelectorAll('.prix b, .prix s').forEach(function (p) { p.classList.remove('saute'); void p.offsetWidth; p.classList.add('saute'); }); }
    });
  }

  // Le contact : une question par écrit, ou une démonstration sur un créneau libre. Les créneaux viennent du serveur.
  var agenda = $('agenda');
  if (agenda) {
    var NOMS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    var MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    var ABR = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    var jours = [], rdv = { jour: 0, heure: '' }, charge = false;
    // « 2026-12-07 » lu à midi : le jour de la semaine ne dépend pas du fuseau du visiteur.
    var date = function (j) { var p = j.split('-'); return new Date(+p[0], +p[1] - 1, +p[2], 12); };
    var quantieme = function (j) { return j.getDate() === 1 ? '1er' : String(j.getDate()); };
    // « 07:30 » s'affiche « 7 h 30 », « 10:00 » s'affiche « 10 h ».
    var heure = function (h) { var p = h.split(':'); return (+p[0]) + NB + 'h' + (p[1] === '00' ? '' : NB + p[1]); };
    var enClair = function (j) { var x = date(j); return NOMS[x.getDay()] + ' ' + quantieme(x) + ' ' + MOIS[x.getMonth()]; };
    var heures = function () {
      var jour = jours[rdv.jour];
      $('heures').textContent = '';
      (jour ? jour.heures : []).forEach(function (h) {
        var b = d.createElement('button');
        if (!h.libre && rdv.heure === h.heure) { rdv.heure = ''; }
        b.type = 'button'; b.dataset.heure = h.heure; b.disabled = !h.libre; b.textContent = heure(h.heure);
        b.setAttribute('aria-pressed', rdv.heure === h.heure ? 'true' : 'false');
        $('heures').appendChild(b);
      });
    };
    var dessiner = function () {
      $('jours').textContent = '';
      jours.forEach(function (j, i) {
        var x = date(j.jour), b = d.createElement('button');
        b.type = 'button'; b.dataset.jour = i; b.setAttribute('aria-pressed', i === rdv.jour ? 'true' : 'false');
        b.setAttribute('aria-label', enClair(j.jour));
        [[NOMS[x.getDay()].slice(0, 3) + '.', 'small'], [quantieme(x), 'b'], [ABR[x.getMonth()], 'small']].forEach(function (p) {
          var e = d.createElement(p[1]); e.textContent = p[0]; b.appendChild(e);
        });
        $('jours').appendChild(b);
      });
      heures();
    };
    var charger = function () {
      return fetch('/demo-creneaux', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : { jours: [] }; })
        .then(function (j) { jours = j.jours || []; rdv.jour = Math.min(rdv.jour, Math.max(0, jours.length - 1)); charge = true; dessiner(); })
        .catch(function () { jours = []; dessiner(); });
    };
    // Typographie des messages : espace insécable devant la ponctuation double.
    var refus = function (id, texte) { $(id).textContent = String(texte || '').replace(/ ([:;!?])/g, NB + '$1'); $(id).hidden = !texte; };
    var viser = function (el) { if (el) { el.scrollIntoView({ block: 'center', behavior: 'instant' }); el.focus({ preventScroll: true }); } };
    var noter = function (texte) {
      [].forEach.call(agenda.children, function (x) { x.hidden = x.id !== 'rdv-ok'; });
      $('rdv-ok').textContent = texte;
      agenda.scrollIntoView({ block: 'center', behavior: 'instant' });
    };
    var occupe = function (f, oui) { var b = f.querySelector('[type="submit"]'); if (b) { b.disabled = oui; } };
    agenda.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-jour],[data-heure],[data-onglet]');
      if (!b || b.disabled) { return; }
      if (b.dataset.jour !== undefined) {
        rdv.jour = +b.dataset.jour;
        $('jours').querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        heures();
      } else if (b.dataset.heure) {
        rdv.heure = b.dataset.heure;
        $('heures').querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        $('heure-refus').hidden = true;
      } else {
        agenda.querySelectorAll('[data-onglet]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        [['moment', 'form-moment'], ['question', 'form-question']].forEach(function (p) { if ($(p[1])) { $(p[1]).hidden = b.dataset.onglet !== p[0]; } });
        if (b.dataset.onglet === 'moment' && !charge) { charger(); }
      }
    });
    if ($('form-question')) {
      $('form-question').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var f = ev.target, c = f.courriel.value.trim(), q = f.question.value.trim(), t = '', champ = null;
        if (!c) { t = 'Indiquez votre courriel.'; champ = f.courriel; }
        else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c)) { t = 'Ce courriel ne semble pas valide.'; champ = f.courriel; }
        else if (!q) { t = 'Écrivez votre question.'; champ = f.question; }
        refus('question-refus', t);
        if (champ) { viser(champ); return; }
        occupe(f, true);
        poster('/question', { courriel: c, question: q }).then(function (r) {
          occupe(f, false);
          if (r.code === 200) { noter('Votre question est partie. La réponse arrive à ' + c + '.'); return; }
          refus('question-refus', r.donnees.erreur || "Votre question n'est pas partie. Réessayez.");
        }).catch(function () { occupe(f, false); refus('question-refus', "Votre question n'est pas partie. Vérifiez le réseau, puis réessayez."); });
      });
    }
    if ($('form-moment')) {
      $('form-moment').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var f = ev.target, nom = f.nom.value.trim(), numero = f.telephone.value.trim(), chiffres = (numero.match(/[0-9]/g) || []).length, t = '', champ = null;
        if (!jours.length) { refus('moment-refus', "Les créneaux ne s'affichent pas. Posez votre question par écrit."); return; }
        if (!rdv.heure) { $('heure-refus').hidden = false; viser($('heures').querySelector('button:not(:disabled)')); return; }
        if (!nom) { t = 'Indiquez votre nom.'; champ = f.nom; }
        else if (!numero) { t = 'Indiquez votre numéro de téléphone.'; champ = f.telephone; }
        else if (chiffres < 9) { t = 'Ce numéro semble incomplet.'; champ = f.telephone; }
        refus('moment-refus', t);
        if (champ) { viser(champ); return; }
        var jour = jours[rdv.jour].jour, h = rdv.heure;
        occupe(f, true);
        poster('/demo-reserver', { jour: jour, heure: h, nom: nom, telephone: numero }).then(function (r) {
          occupe(f, false);
          if (r.code === 200) {
            noter('C' + AP + 'est réservé' + NB + ': ' + enClair(jour) + ' à ' + heure(h) + '. Xavier vous appelle au ' + numero + ' et vous guide dans Dicta, sur votre téléphone ou votre ordinateur.');
            return;
          }
          refus('moment-refus', r.donnees.erreur || "La réservation n'est pas partie. Réessayez.");
          // Créneau pris entre-temps : la grille se remet à jour.
          if (r.code === 409) { rdv.heure = ''; charger(); }
        }).catch(function () { occupe(f, false); refus('moment-refus', "La réservation n'est pas partie. Vérifiez le réseau, puis réessayez."); });
      });
    }
  }
})();

// Couche « Chat » de la page (Xavier, 2026-12-04) : menu du téléphone, vidéo en fenêtre, contact déplié depuis le bloc
// final ou le pied de page, vignette du modèle choisi gardée visible dans la rangée du téléphone.
(function () {
  'use strict';
  var d = document;
  var burger = d.querySelector('.burger'), menu = d.getElementById('menu-m');
  if (burger && menu) {
    burger.addEventListener('click', function () {
      var ouvrir = menu.hidden;
      menu.hidden = !ouvrir;
      burger.setAttribute('aria-expanded', String(ouvrir));
    });
    menu.addEventListener('click', function (ev) {
      if (ev.target.closest('a')) { menu.hidden = true; burger.setAttribute('aria-expanded', 'false'); }
    });
  }

  // Le logo remonte en haut de la page et referme le menu (Xavier, 2026-12-04 : « elle clique sur Dicta, boum, elle est
  // remontée tout en haut »).
  var logo = d.querySelector('.logo-lien');
  if (logo) {
    logo.addEventListener('click', function (ev) {
      ev.preventDefault();
      if (menu && burger) { menu.hidden = true; burger.setAttribute('aria-expanded', 'false'); }
      scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    });
  }

  var fen = d.getElementById('video-d'), video = d.getElementById('video-dicta');
  if (fen && video && fen.showModal) {
    d.querySelectorAll('[data-video-ouvrir]').forEach(function (b) {
      b.addEventListener('click', function (ev) {
        ev.preventDefault();
        fen.showModal();
        var lecture = video.play();
        if (lecture && lecture.catch) { lecture.catch(function () {}); }
      });
    });
    d.querySelectorAll('[data-video-fermer]').forEach(function (b) { b.addEventListener('click', function () { fen.close(); }); });
    fen.addEventListener('click', function (ev) { if (ev.target === fen) { fen.close(); } });
    fen.addEventListener('close', function () { video.pause(); });
  }

  // Les onglets du formulaire restent dans la page, masqués : c'est eux qu'on actionne, la logique du contact ne change pas.
  var form = d.querySelector('.fin-form');
  d.querySelectorAll('[data-onglet-vers]').forEach(function (a) {
    a.addEventListener('click', function () {
      var voie = a.dataset.ongletVers, onglet = d.querySelector('#agenda [data-onglet="' + voie + '"]');
      if (form) { form.hidden = false; }
      if (onglet) { onglet.click(); }
      d.querySelectorAll('.fin-voies [data-onglet-vers]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.ongletVers === voie)); });
      if (a.tagName === 'BUTTON' && form) {
        var champ = form.querySelector('form:not([hidden]) input, form:not([hidden]) textarea');
        form.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        if (champ && !matchMedia('(pointer: coarse)').matches) { champ.focus({ preventScroll: true }); }
      }
    });
  });

  // Seulement quand la rangée est entière à l'écran, et sans animation : un défilement doux de la rangée interrompait
  // celui de la page (relevé le 04.12 sur la maquette).
  var rangee = d.querySelector('#image .puces');
  if (rangee && 'MutationObserver' in window) {
    new MutationObserver(function () {
      var choisi = rangee.querySelector('[aria-pressed="true"]');
      if (!choisi || rangee.scrollWidth <= rangee.clientWidth) { return; }
      var r = rangee.getBoundingClientRect();
      if (r.top < 0 || r.bottom > innerHeight) { return; }
      rangee.scrollLeft = Math.max(0, choisi.offsetLeft - (rangee.clientWidth - choisi.offsetWidth) / 2);
    }).observe(rangee, { subtree: true, attributes: true, attributeFilter: ['aria-pressed'] });
  }
})();
