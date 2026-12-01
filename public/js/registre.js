// La recherche au registre du commerce de l'étape 1 de la mise en route (templates/bienvenue_entreprise.html.twig,
// lot 15, R19) : à l'ouverture si le nom est déjà là, puis pendant la frappe, trois lettres au moins et une courte
// pause. Chaque entreprise trouvée est un formulaire qui la reprend (même HTML que _registre_choix.html.twig). Registre
// muet : la saisie à la main s'ouvre. Sans JavaScript, le bouton « Chercher » envoie la recherche au serveur.
(function () {
  'use strict';
  var champ = document.querySelector('[data-registre]');
  var liste = document.querySelector('[data-registre-resultats]');
  var aucune = document.querySelector('[data-registre-aucune]');
  if (!champ || !liste || !aucune) { return; }
  var PAUSE = 300;
  var minuterie = null, numero = 0;
  document.querySelectorAll('[data-sans-script]').forEach(function (b) { b.hidden = true; });

  function lettres(t) { return (t.match(/[\p{L}\p{N}]/gu) || []).length; }

  function choix(e) {
    var form = document.createElement('form');
    form.method = 'post';
    form.action = '/bienvenue/entreprise/registre';
    var valeurs = { _csrf: liste.dataset.jeton, nom: e.nom, ide: e.ide, rue: e.rue, numero: e.numero, npa: e.npa, localite: e.localite };
    Object.keys(valeurs).forEach(function (k) {
      var i = document.createElement('input');
      i.type = 'hidden';
      i.name = k;
      i.value = valeurs[k] || '';
      form.appendChild(i);
    });
    var b = document.createElement('button');
    b.type = 'submit';
    var nom = document.createElement('b');
    nom.textContent = e.nom;
    var lieu = document.createElement('span');
    lieu.className = 'muted petit';
    lieu.textContent = e.lieu;
    b.append(nom, document.createElement('br'), lieu);
    form.appendChild(b);
    var li = document.createElement('li');
    li.appendChild(form);
    return li;
  }

  function montrer(entreprises) {
    liste.replaceChildren.apply(liste, entreprises.map(choix));
    liste.hidden = entreprises.length === 0;
    aucune.hidden = entreprises.length !== 0;
  }

  function chercher() {
    var texte = champ.value.trim();
    var n = ++numero;
    if (lettres(texte) < 3) {
      liste.replaceChildren();
      liste.hidden = true;
      aucune.hidden = true;
      return;
    }
    champ.setAttribute('aria-busy', 'true');
    fetch(champ.dataset.registre + '?q=' + encodeURIComponent(texte), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw new Error('registre'); } return r.json(); })
      .then(function (d) {
        if (n !== numero) { return; }
        if (d.indisponible) { window.location.assign('/bienvenue/entreprise?saisie=main&panne=1'); return; }
        montrer(d.entreprises || []);
      })
      .catch(function () { if (n === numero) { window.location.assign('/bienvenue/entreprise?saisie=main&panne=1'); } })
      .finally(function () { if (n === numero) { champ.removeAttribute('aria-busy'); } });
  }

  champ.addEventListener('input', function () {
    clearTimeout(minuterie);
    minuterie = setTimeout(chercher, PAUSE);
  });
  champ.form.addEventListener('submit', function (e) {
    e.preventDefault();
    clearTimeout(minuterie);
    chercher();
  });
  // Le nom tapé au rendez-vous : la recherche part à l'ouverture, sauf si le serveur a déjà répondu (?q=).
  if (liste.hidden && aucune.hidden) { chercher(); }
})();
