// offreGen : le suivi des offres (docs/plans/2026-11-28_relance-offres). Trois gestes que le serveur seul ne fait pas :
// - « Envoyer ce message » confie le texte et le PDF au partage du téléphone ; la relance n'est notée que si le partage
//   aboutit (R3). Sans partage (certains PC), le texte est copié et la relance notée. « Renvoyer l'offre » du panneau
//   confie le PDF seul ; le renvoi n'est noté que si le partage aboutit.
// - « Appeler » compose le numéro ; la fenêtre « Résultat de l'appel » prend la place de la fenêtre pendant l'appel,
//   l'artisan la trouve à son retour.
// - Sur une offre acceptée, toucher une ligne ouvre la fenêtre du verrou.
// - « Offre | Suivi » : les deux panneaux sont dans la page, l'onglet bascule sans recharger (Xavier, 2026-12-01 : « ça
//   doit vraiment être switch ») ; l'adresse suit, le retour du navigateur revient à l'onglet d'avant.
// La CSP refuse le JavaScript en ligne : tout passe par ce fichier.
'use strict';

(() => {
  if (window.suiviOffres) return;
  window.suiviOffres = true;

  // « Renvoyer l'offre » du panneau (data-partager-envoi, Xavier, 2026-12-01, S2) : le PDF seul, sans texte. Pas de partage
  // de fichier possible : l'aperçu du PDF s'ouvre, avec son « Renvoyer », et rien n'est noté.
  const partagerPuisNoter = async (form) => {
    const renvoi = form.hasAttribute('data-partager-envoi');
    const texte = form.dataset.texte || '';
    // Sur PC (souris), l'envoi en un clic (refonte 2026-12, D-0119) : le PDF se télécharge et l'offre est notée envoyée
    // (le serveur propose « Annuler »). Le partage du système reste pour le téléphone.
    if (renvoi && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
      try {
        const r = await fetch(form.dataset.pdf, { credentials: 'same-origin' });
        if (!r.ok) { window.location.assign(form.dataset.apercu); return false; }
        const lien = document.createElement('a');
        lien.href = URL.createObjectURL(await r.blob());
        lien.download = form.dataset.fichier || 'offre.pdf';
        document.body.append(lien); lien.click(); lien.remove();
        setTimeout(() => URL.revokeObjectURL(lien.href), 10000);
        // Le message dira « PDF téléchargé : à vous de l'envoyer » (campagne du 10.12, D-0241).
        document.querySelectorAll('form[data-partager-envoi]').forEach((f) => {
          if (f.getAttribute('action') !== form.getAttribute('action') || f.querySelector('input[name="telecharge"]')) return;
          const marque = document.createElement('input');
          marque.type = 'hidden'; marque.name = 'telecharge'; marque.value = '1';
          f.append(marque);
        });
        return true;
      } catch (e) { window.location.assign(form.dataset.apercu); return false; }
    }
    // Une relance sur PC : le texte est copié (à coller dans le courriel ou le SMS) et la relance notée.
    if (!renvoi && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
      try { await navigator.clipboard.writeText(texte); } catch (e) { /* le texte reste lisible dans la fenêtre */ }
      return true;
    }
    if (!navigator.share) {
      if (renvoi) { window.location.assign(form.dataset.apercu); return false; }
      try { await navigator.clipboard.writeText(texte); } catch (e) { /* le texte reste lisible dans la fenêtre */ }
      return true;
    }
    let fichier = null;
    try {
      const r = await fetch(form.dataset.pdf, { credentials: 'same-origin' });
      if (r.ok) fichier = new File([await r.blob()], form.dataset.fichier || 'offre.pdf', { type: 'application/pdf' });
    } catch (e) { fichier = null; }
    const avecFichier = fichier && navigator.canShare && navigator.canShare({ files: [fichier] });
    if (renvoi && !avecFichier) { window.location.assign(form.dataset.apercu); return false; }
    const donnees = renvoi ? { files: [fichier], title: form.dataset.titre || fichier.name } : (avecFichier ? { text: texte, files: [fichier] } : { text: texte });
    try {
      await navigator.share(donnees);
      return true;
    } catch (e) {
      return false; // partage annulé : rien n'est noté
    }
  };

  // En capture : avant la fenêtre (app.js), qui enverrait le formulaire tout de suite, et avant fluide.js.
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !(form.hasAttribute('data-relance-message') || form.hasAttribute('data-partager-envoi'))) return;
    if (form.dataset.partage === '1') { delete form.dataset.partage; return; }
    e.preventDefault();
    e.stopPropagation();
    // Un prix tapé juste avant (le champ quitté par ce toucher) est encore en route : il part d'abord. Sans cela, la
    // question « 1 prix manque » se posait à tort, le PDF pouvait sortir sans ce prix, et la barre du bas, remplacée
    // entre-temps par la réponse, emportait ce formulaire : l'offre partait sans être notée envoyée (testeurs à vue du
    // 2026-12-10, deux sur trois au téléphone).
    const action = form.getAttribute('action') || '';
    const base = (/^\/(offres|factures)\/\d+/.exec(action) || [''])[0];
    const enRoute = () => (base && window.fluide && window.fluide.enAttentePour ? window.fluide.enAttentePour(base).length : 0);
    const vivant = () => (form.isConnected ? form
      : [...document.querySelectorAll('form[data-partager-envoi], form[data-relance-message]')].filter((f) => f.getAttribute('action') === action).sort((x, y) => (y.offsetParent ? 1 : 0) - (x.offsetParent ? 1 : 0))[0] || null);
    (async () => {
      const fin = Date.now() + 8000;
      while (enRoute() && Date.now() < fin) await new Promise((ok) => setTimeout(ok, 120));
      let f = vivant();
      if (!f) return;
      // Un prix manque encore (data-confirmer, D-0202) : la question se pose ici, une fois, avant le partage.
      // « Compléter le prix » mène au premier prix manquant (il fermait seulement la fenêtre, visite du 2026-12-11).
      const versLePrix = () => {
        const champ = [...document.querySelectorAll('.champ-u.manque input, .prix-box.manque input')].filter((c) => c.offsetParent)[0];
        if (champ) { champ.scrollIntoView({ block: 'center' }); champ.focus({ preventScroll: true }); }
      };
      if (f.dataset.confirmer && !(await window.demander(f.dataset.confirmer, { oui: f.dataset.confirmerOui, non: f.dataset.confirmerNon, surNon: versLePrix }))) return;
      if (!(await partagerPuisNoter(f))) return;
      f = vivant() || f;
      f.dataset.partage = '1';
      if (f.requestSubmit) f.requestSubmit(); else f.submit();
    })();
  }, true);

  const SUIVI = /^\/offres\/\d+\/suivi$/;
  const ongletDe = (chemin) => (SUIVI.test(chemin) ? 'suivi' : 'offre');
  // L'onglet voulu, posé sur la page : panneaux, onglet allumé, classe de l'écran. Rappelé après chaque morceau reçu, qui
  // vient d'une page rendue pour l'un ou l'autre onglet.
  const montrer = (onglet) => {
    const offre = document.getElementById('panneau-offre');
    const suivi = document.getElementById('suivi-offre');
    if (!offre || !suivi) return false;
    offre.hidden = onglet !== 'offre';
    suivi.hidden = onglet !== 'suivi';
    document.querySelectorAll('.onglets-offre a[data-onglet]').forEach((a) => {
      if (a.dataset.onglet === onglet) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    });
    const ecran = document.querySelector('main.screen');
    if (ecran) ecran.classList.toggle('en-suivi', onglet === 'suivi');
    return true;
  };
  document.addEventListener('click', (e) => {
    const lien = e.target.closest && e.target.closest('a[data-onglet]');
    if (!lien || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const onglet = lien.dataset.onglet;
    const adresse = new URL(lien.href, window.location.href).pathname;
    if (!montrer(onglet)) return;
    e.preventDefault();
    if (adresse !== window.location.pathname) history.pushState({ onglet }, '', adresse);
    const barre = document.getElementById('onglets-offre');
    if (barre && barre.getBoundingClientRect().top <= 0) window.scrollTo(0, 0);
  });
  window.addEventListener('popstate', () => { montrer(ongletDe(window.location.pathname)); });
  document.addEventListener('morceaux-poses', () => { montrer(ongletDe(window.location.pathname)); });

  document.addEventListener('click', (e) => {
    const appeler = e.target.closest && e.target.closest('a[data-appeler]');
    if (appeler) {
      const fenetre = appeler.closest('[data-feuille-page]') || document;
      const resultat = fenetre.querySelector('a[data-resultat-appel]');
      if (resultat) setTimeout(() => resultat.click(), 1200);
      return;
    }
    const verrou = document.querySelector('a[data-verrou]');
    if (verrou && e.target.closest && e.target.closest('#lignes .row, #options .row')) {
      e.preventDefault();
      verrou.click();
    }
  });
})();
