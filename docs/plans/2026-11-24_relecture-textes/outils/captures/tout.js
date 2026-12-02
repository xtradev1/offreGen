// Toutes les captures de la page de relecture (chantier 2026-11-24_relecture-textes), dans l'ordre où l'artisan
// découvre Dicta : le site, la démo et son guide, le passage à l'essai, les courriels.
// Site local de la branche (base offregen_relecture, messagerie en fichiers : aucun courriel ne part).
// Chaque capture garde trois choses :
//   - une image JPEG (img/<id>.jpg), la capture d'origine ;
//   - les textes visibles, dans l'ordre de lecture ;
//   - une copie figée de la page (ecrans/<fichier>.txt et .css) : HTML de Dicta sans scripts, styles posés par les
//     scripts convertis en feuille de style, chaque texte marqué data-rl="<capture>:<rang>" pour l'aperçu en direct.
// Usage : node tout.js   (MK_PLAYWRIGHT, MK_CHROMIUM ; serveur local sur le port 8010)
'use strict';
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
const pw = require(process.env.MK_PLAYWRIGHT);

const BASE = 'http://localhost:8010';
const ICI = __dirname;
const IMG = path.join(ICI, 'img');
const ECRANS = path.join(ICI, 'ecrans');
// Adresse des copies figées sur le site : leurs images de canevas y sont lues.
const ECRANS_WEB = '/relecture-textes/ecrans/';
// « node tout.js courriels » ou « node tout.js vente » : seulement cette partie, fusionnée aux captures déjà faites.
const PARTIE = ['courriels', 'vente'].includes(process.argv[2]) ? process.argv[2] : null;
for (const d of [IMG, ECRANS]) {
  if (!PARTIE) fs.rmSync(d, { recursive: true, force: true });
  fs.mkdirSync(d, { recursive: true });
}
const captures = [];
const journal = (...a) => console.log(...a);

function wsl(cmd) {
  const f = path.join(ICI, '_cmd.sh');
  fs.writeFileSync(f, 'cd /home/xavie/offreGen-relecture\n' + cmd + '\n');
  const unix = '/mnt/c' + f.slice(2).replace(/\\/g, '/');
  return execSync(`wsl -d Ubuntu -e bash ${unix}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } });
}
function sql(q) {
  fs.writeFileSync(path.join(ICI, '_q.sql'), q);
  return wsl(`php /mnt/c${path.join(ICI, '_sql.php').slice(2).replace(/\\/g, '/')}`);
}

// Les textes visibles, regroupés par bloc, dans l'ordre du document, et leur marque data-rl sur l'élément qui les porte.
async function textesVisibles(page, portee, id) {
  return page.evaluate(({ portee, id }) => {
    const racine = portee ? document.querySelector(portee) : document.body;
    if (!racine) return [];
    racine.querySelectorAll('[data-rl]').forEach((e) => e.removeAttribute('data-rl'));
    const vis = (el) => {
      for (let e = el; e && e !== document.documentElement; e = e.parentElement) {
        if (e.hidden) return false;
        const s = getComputedStyle(e);
        if (s.display === 'none' || s.visibility === 'hidden' || +s.opacity === 0) return false;
      }
      const r = el.getClientRects();
      return r.length > 0 && [...r].some((x) => x.width > 0 && x.height > 0);
    };
    const bloc = (el) => {
      for (let e = el; e && e !== racine.parentElement; e = e.parentElement) {
        const d = getComputedStyle(e).display;
        if (!d.startsWith('inline') || ['BUTTON', 'A', 'LABEL', 'OPTION'].includes(e.tagName)) return e;
      }
      return racine;
    };
    // Deux morceaux de texte portés par des éléments différents sont séparés à l'écran si l'un des deux, jusqu'à
    // leur ancêtre commun, est en ligne-bloc, flexible, ou porte une marge ou un retrait de son côté.
    const separe = (el, cote) => {
      const s = getComputedStyle(el);
      return !/^inline$/.test(s.display) || parseFloat(s['margin' + cote]) > 0 || parseFloat(s['padding' + cote]) > 0;
    };
    const separes = (a, b) => {
      if (!a || a === b) return false;
      for (let e = a; e && !e.contains(b); e = e.parentElement) { if (separe(e, 'Right')) return true; }
      for (let e = b; e && !e.contains(a); e = e.parentElement) { if (separe(e, 'Left')) return true; }
      return false;
    };
    const dernier = new Map();
    const ordre = [];
    const parBloc = new Map();
    const w = document.createTreeWalker(racine, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
    const sauts = new Set();
    for (let n = w.nextNode(); n; n = w.nextNode()) {
      if (n.nodeType === 1) {
        if (n.tagName === 'BR') sauts.add(bloc(n.parentElement));
        continue;
      }
      const t = n.textContent.replace(/\s+/g, ' ');
      if (!t.trim()) continue;
      const p = n.parentElement;
      if (!p || ['SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT', 'TITLE'].includes(p.tagName) || p.closest('svg') || !vis(p)) continue;
      const b = bloc(p);
      if (!parBloc.has(b)) { parBloc.set(b, []); ordre.push(b); }
      const morceaux = parBloc.get(b);
      if (morceaux.length && (sauts.has(b) || separes(dernier.get(b), p)) && /\S$/.test(morceaux[morceaux.length - 1]) && /^\S/.test(t)) morceaux.push(' ');
      sauts.delete(b);
      morceaux.push(t);
      dernier.set(b, p);
    }
    const sortie = [];
    const vus = new Set();
    const garder = (t, el) => {
      if (!t || !/[A-Za-zÀ-ÿ]/.test(t) || vus.has(t)) return;
      vus.add(t);
      el.setAttribute('data-rl', id + ':' + sortie.length);
      sortie.push(t);
    };
    for (const b of ordre) garder(parBloc.get(b).join('').replace(/\s+/g, ' ').trim(), b);
    racine.querySelectorAll('input[placeholder], textarea[placeholder]').forEach((i) => {
      if (vis(i) && i.placeholder.trim()) garder('Exemple dans le champ : ' + i.placeholder.trim(), i);
    });
    return sortie;
  }, { portee: portee || null, id });
}

// Copie figée de la page : sans scripts ; les styles écrits sur les éléments (bulles du guide, hauteurs) passent dans
// une feuille à part, car la CSP du site les refuse dans le HTML ; un canevas (PDF dessiné) devient une image.
async function instantane(page, fichier) {
  const r = await page.evaluate(({ fichier, ECRANS_WEB }) => {
    const orig = document.documentElement;
    const copie = orig.cloneNode(true);
    const o = [orig, ...orig.querySelectorAll('*')];
    const c = [copie, ...copie.querySelectorAll('*')];
    const regles = [];
    const canevas = [];
    o.forEach((el, k) => {
      const x = c[k];
      if (el instanceof HTMLInputElement) {
        if (['checkbox', 'radio'].includes(el.type)) { if (el.checked) x.setAttribute('checked', ''); else x.removeAttribute('checked'); }
        else if (!['hidden', 'password', 'file'].includes(el.type)) x.setAttribute('value', el.value);
      }
      if (el instanceof HTMLTextAreaElement) x.textContent = el.value;
      const st = el.getAttribute('style');
      if (st && st.trim()) {
        const cls = 'rls-' + regles.length;
        x.removeAttribute('style');
        x.setAttribute('class', ((x.getAttribute('class') || '') + ' ' + cls).trim());
        const decl = st.split(';').map((d) => d.trim()).filter(Boolean).map((d) => (/!important$/.test(d) ? d : d + ' !important')).join('; ');
        regles.push('.' + cls + ' { ' + decl + ' }');
      }
      if (el.tagName === 'CANVAS') {
        let donnee = null;
        try { donnee = el.toDataURL('image/png'); } catch (e) { /* canevas protégé : reste vide */ }
        if (donnee) {
          const img = document.createElement('img');
          for (const a of x.attributes) img.setAttribute(a.name, a.value);
          img.setAttribute('src', ECRANS_WEB + fichier + '-c' + canevas.length + '.png');
          img.setAttribute('alt', '');
          canevas.push(donnee);
          x.replaceWith(img);
        }
      }
    });
    copie.querySelectorAll('style').forEach((s) => { regles.push(s.textContent); s.remove(); });
    copie.querySelectorAll('script, noscript, link[rel=manifest], link[rel=modulepreload], link[rel=preload], link[rel=icon], link[rel=apple-touch-icon], meta[http-equiv]').forEach((e) => e.remove());
    copie.querySelectorAll('input[name=_csrf]').forEach((e) => e.setAttribute('value', ''));
    copie.querySelectorAll('video').forEach((v) => { v.removeAttribute('src'); v.querySelectorAll('source').forEach((x) => x.remove()); });
    copie.querySelectorAll('[href^="blob:"], [src^="blob:"], [href^="data:"], [src^="data:"]').forEach((e) => { e.removeAttribute('href'); e.removeAttribute('src'); });
    copie.querySelectorAll('*').forEach((e) => [...e.attributes].forEach((a) => { if (/^on/i.test(a.name)) e.removeAttribute(a.name); }));
    const tete = copie.querySelector('head') || copie.insertBefore(document.createElement('head'), copie.firstChild);
    for (const f of ['commun.css', fichier + '.css']) {
      const l = document.createElement('link');
      l.setAttribute('rel', 'stylesheet');
      l.setAttribute('href', ECRANS_WEB + f);
      tete.appendChild(l);
    }
    return {
      html: '<!doctype html>\n' + copie.outerHTML,
      css: regles.join('\n'),
      canevas,
      largeur: innerWidth,
      hauteurVue: innerHeight,
      hauteurPage: Math.max(document.documentElement.scrollHeight, innerHeight),
    };
  }, { fichier, ECRANS_WEB });
  // Maquette du site de vente, ouverte du disque : ses chemins deviennent ceux du site de test.
  const chemins = (t) => t.split('http://localhost:8010').join('').split('../../../public/').join('/')
    .split('MAQUETTE-site-vente-img/').join(ECRANS_WEB + 'vente-img/');
  const html = chemins(r.html);
  fs.writeFileSync(path.join(ECRANS, fichier + '.txt'), html);
  fs.writeFileSync(path.join(ECRANS, fichier + '.css'), chemins(r.css) + '\n');
  r.canevas.forEach((d, k) => fs.writeFileSync(path.join(ECRANS, `${fichier}-c${k}.png`), Buffer.from(d.split(',')[1], 'base64')));
  return { largeur: r.largeur, hauteurVue: r.hauteurVue, hauteurPage: r.hauteurPage };
}

// Une capture : image, textes, copie figée. opts.pleine = false : l'écran visible seulement (bulles du guide).
async function capturer(page, id, section, titre, opts = {}) {
  await page.waitForTimeout(opts.attente ?? 700);
  const pleine = opts.pleine !== false;
  await page.screenshot({ path: path.join(IMG, id + '.jpg'), type: 'jpeg', quality: 72, fullPage: pleine, animations: 'disabled' });
  const textes = await textesVisibles(page, null, id);
  const m = await instantane(page, id);
  const apercu = { fichier: id, largeur: m.largeur, hauteurPage: pleine ? m.hauteurPage : m.hauteurVue, decalage: 0, hauteurVue: pleine ? m.hauteurPage : m.hauteurVue };
  captures.push({ id, section, titre, image: id + '.jpg', url: page.url().replace(BASE, ''), textes, note: opts.note || '', apercu });
  journal('capture', id, textes.length, 'textes', page.url().replace(BASE, ''));
}

async function seConnecter(page, courriel, motDePasse) {
  await page.goto(BASE + '/connexion');
  await page.fill('input[name=courriel]', courriel);
  await page.fill('input[name=mot_de_passe]', motDePasse);
  await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/connexion')), page.click('button[type=submit] >> visible=true')]);
}
async function etape(nom, f) {
  try { await f(); } catch (e) { journal('ÉCHEC', nom, e.message.split('\n')[0]); }
}
async function defiler(page, pas = 500, attente = 300) {
  const h = await page.evaluate(() => document.body.scrollHeight);
  for (let y = 0; y < h; y += pas) { await page.evaluate((y) => window.scrollTo(0, y), y); await page.waitForTimeout(attente); }
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.waitForTimeout(600);
}

(async () => {
  const navigateur = await pw.chromium.launch({
    executablePath: process.env.MK_CHROMIUM,
    args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'],
  });
  const telephone = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-CH', timezoneId: 'Europe/Zurich' };
  const bureau = { viewport: { width: 1280, height: 860 }, deviceScaleFactor: 0.7, locale: 'fr-CH', timezoneId: 'Europe/Zurich' };

  if (!PARTIE) await parcours(navigateur, telephone, bureau);
  if (PARTIE === 'vente') await vente(navigateur, bureau);
  if (PARTIE !== 'vente') await courriels(navigateur);
  await navigateur.close();
  const garde = PARTIE === 'courriels' ? (c) => c.section !== 'courriels' : (c) => !c.id.startsWith('vente');
  const anciens = PARTIE ? JSON.parse(fs.readFileSync(path.join(ICI, 'captures.json'), 'utf8')).filter(garde) : [];
  fs.writeFileSync(path.join(ICI, 'captures.json'), JSON.stringify(anciens.concat(captures), null, 1));
  journal('fini', captures.length, 'captures');
})();

async function parcours(navigateur, telephone, bureau) {
  // ---------- 1. Le site de vente : maquette A (Xavier, 2026-12-02 : « fais la maquette A et avec le témoignage ») ----------
  await vente(navigateur, bureau);

  // ---------- 2. Un compte gratuit préparé par un commercial (onboarding, lots 13 à 15, depuis le 30.11) ----------
  let lien = null;
  const mdpAdmin = wsl('cat ~/.offregen-relecture-admin-compte').split('\n').find((l) => l.startsWith('Mot de passe')).split(': ').pop().trim();
  await etape('compte gratuit préparé', async () => {
    const ctx = await navigateur.newContext(bureau);
    const page = await ctx.newPage();
    await seConnecter(page, 'admin-relecture@exemple.ch', mdpAdmin);
    await page.goto(BASE + '/admin/demos/nouvelle');
    await page.check('input[name=metier][value=peintre]');
    await Promise.all([page.waitForURL(/\/qr$/), page.click('button[type=submit] >> visible=true')]);
    // Le lien n'est plus écrit sur la page, seulement dans le code QR : le même appel que la page le donne.
    const id = page.url().match(/artisans\/(\d+)/)[1];
    lien = wsl(`php /mnt/c${path.join(ICI, '_lien.php').slice(2).replace(/\\/g, '/')} ${id}`).trim().replace(/^https?:\/\/[^/]+/, '');
    await ctx.close();
  });

  // ---------- 3. Le compte gratuit : création, guide, offres gratuites, formules, mise en route ----------
  const ctx = await navigateur.newContext(telephone);
  await ctx.addInitScript(() => { navigator.canShare = () => true; navigator.share = async () => {}; });
  const page = await ctx.newPage();
  const courriel = 'client-relecture-' + Date.now() + '@exemple.ch';
  let compteId = null;
  await etape('création du compte', async () => {
    await page.goto(BASE + lien);
    await capturer(page, 'compte-entrer', 'demo', 'Créer son compte gratuit');
    await page.fill('input[name=courriel]', courriel);
    await Promise.all([page.waitForURL(/\/mot-de-passe\//), page.click('button[type=submit] >> visible=true')]);
    await capturer(page, 'compte-mot-de-passe', 'demo', 'Créer son mot de passe');
    await page.fill('input[name=mot_de_passe]', 'Relecture-des-textes-2026');
    await Promise.all([page.waitForURL((u) => !u.pathname.includes('mot-de-passe')), page.click('button[type=submit] >> visible=true')]);
    compteId = JSON.parse(sql(`SELECT id FROM artisan WHERE courriel = '${courriel}'`))[0].id;
  });
  await etape('guide 1', async () => {
    await page.goto(BASE + '/');
    await capturer(page, 'guide-1-micro', 'guides', 'Guide 1', { attente: 1800, pleine: false });
  });
  await etape('guide 2', async () => {
    await page.locator('.micro-central').first().click();
    await capturer(page, 'guide-2-conseils', 'guides', 'Guide 2', { attente: 1500, pleine: false });
  });
  await etape('guide 3', async () => {
    await page.locator('[data-guide-commencer]').first().click();
    await page.waitForTimeout(6500);
    await capturer(page, 'guide-3-terminer', 'guides', 'Guide 3', { attente: 800, pleine: false });
  });
  await etape('guide 4', async () => {
    await page.locator('[data-terminer]').first().click();
    await capturer(page, 'guide-4-attente', 'guides', 'Guide 4', { attente: 2500, pleine: false });
  });
  let offreDictee = null;
  await etape('guide 5', async () => {
    const dictee = page.locator('a[href^="/offres/"]').filter({ hasNotText: /séjour|Façade/ });
    for (let essai = 0; essai < 3; essai++) {
      await page.waitForTimeout(3000);
      journal(wsl('php bin/traiter-file 2>&1 | tail -1').trim());
      await page.goto(BASE + '/');
      if (await dictee.count()) break;
    }
    await dictee.first().click();
    await page.waitForURL(/\/offres\/\d+/);
    offreDictee = page.url().match(/\/offres\/(\d+)/)[1];
    await capturer(page, 'guide-5-reperes', 'guides', 'Guide 5', { attente: 2000, pleine: false, note: 'La dictée de la capture était muette : l’offre est vide. Avec une vraie dictée, les pastilles 1, 2, 3 se posent sur les lignes.' });
    await page.locator('button').filter({ hasText: /^\s*Compris\s*$/ }).first().click();
    await page.waitForTimeout(800);
  });
  await etape('avant l’envoi', async () => {
    await page.goto(BASE + '/');
    const exemple = page.locator('a[href^="/offres/"]').filter({ hasText: /séjour/ });
    const cible = (await exemple.count()) ? exemple : page.locator('a[href^="/offres/"]');
    await cible.first().click();
    await page.waitForURL(/\/offres\/\d+/);
    const id = page.url().match(/\/offres\/(\d+)/)[1];
    await page.goto(BASE + `/offres/${id}/apercu`);
    await page.waitForTimeout(2500);
    await page.locator('a, button').filter({ hasText: /^\s*Envoyer\s*$/ }).first().click();
    await capturer(page, 'avant-envoi', 'guides', 'Avant l’envoi', { attente: 1200, pleine: false });
  });
  await etape('accueil du compte gratuit', async () => {
    await page.goto(BASE + '/');
    await capturer(page, 'compte-accueil', 'demo', 'Mes offres, compte gratuit', { attente: 1200 });
  });
  await etape('formules', async () => {
    await page.goto(BASE + '/formules');
    await capturer(page, 'compte-formules', 'demo', 'Les formules');
  });
  await etape('dernière offre gratuite', async () => {
    // Le plafond ramené à l'offre déjà dictée : le compte est au bout de ses offres gratuites.
    sql(`UPDATE artisan SET offres_max = 1 WHERE id = ${compteId}`);
    await page.goto(BASE + `/offres/${offreDictee}`);
    await capturer(page, 'compte-fin-gratuite', 'demo', 'Dernière offre gratuite', { attente: 1200, pleine: false });
    await page.goto(BASE + '/formules');
    await capturer(page, 'compte-formules-epuise', 'demo', 'Formules, offres épuisées');
  });
  await etape('lien périmé', async () => {
    const p2 = await ctx.newPage();
    await p2.goto(BASE + '/d/' + 'x'.repeat(43));
    await capturer(p2, 'demo-perimee', 'demo', 'Lien périmé');
    await p2.close();
  });
  for (const nom of ['entreprise', 'joindre', 'logo', 'marque', 'catalogue']) {
    await etape('mise en route ' + nom, async () => {
      await page.goto(BASE + '/bienvenue/' + nom);
      await capturer(page, 'mise-en-route-' + nom, 'guides', nom);
    });
  }
  await etape('vos prix', async () => {
    await page.goto(BASE + '/vos-prix');
    await capturer(page, 'mise-en-route-prix', 'guides', 'prix');
  });
  await ctx.close();
}

async function courriels(navigateur) {
  // ---------- 4. Les courriels, rendus par la classe Courriel ----------
  await etape('courriels', async () => {
    const unix = '/mnt/c' + path.join(ICI, 'courriels.php').slice(2).replace(/\\/g, '/');
    const liste = JSON.parse(execSync(`wsl -d Ubuntu -e php ${unix}`, { encoding: 'utf8', env: { ...process.env, MSYS_NO_PATHCONV: '1' } }));
    const c2 = await navigateur.newContext({ viewport: { width: 390, height: 700 }, deviceScaleFactor: 2 });
    await c2.route('**/*', (r) => (r.request().url().startsWith(BASE + '/') ? r.continue() : r.abort()));
    const p = await c2.newPage();
    for (const c of liste) {
      const id = 'courriel-' + c.id;
      await p.setContent(c.html.replace(/>http:\/\/localhost:8010\/lien-d-exemple</g, '>https://dicta.ch/d/exemple<'), { waitUntil: 'load' });
      await p.evaluate((sujet) => {
        const style = document.createElement('style');
        style.textContent = '.rl-objet { font: 14px/1.4 Arial, Helvetica, sans-serif; color: #4B5058; background: #FFFFFF; border-bottom: 1px solid #E3E0D8; padding: 12px 16px; margin: 0 0 8px; } .rl-objet b { color: #1F2328; }';
        document.head.appendChild(style);
        const objet = document.createElement('div');
        objet.className = 'rl-objet';
        objet.append('Objet\u00A0: ');
        const b = document.createElement('b');
        b.textContent = sujet;
        objet.appendChild(b);
        document.body.insertBefore(objet, document.body.firstChild);
      }, c.champs[0][1]);
      await p.screenshot({ path: path.join(IMG, id + '.jpg'), type: 'jpeg', quality: 72, fullPage: true });
      const textes = c.champs.map(([g, t]) => `${g} : ${t}`);
      // Chaque partie du courriel est marquée sur l'élément qui porte exactement son texte.
      await p.evaluate(({ champs, id }) => {
        // Sans espaces : un saut de ligne du texte devient un <br>, qui ne laisse aucun espace dans textContent.
        const norm = (s) => s.replace(/\s+/g, '');
        // Dans l'ordre de la page, l'élément le plus profond qui porte le texte : l'objet, en tête, avant un titre identique.
        const els = [...document.body.querySelectorAll('*')];
        const profond = (e, test) => ![...e.children].some((x) => test(norm(x.textContent)));
        champs.forEach(([, t], i) => {
          const libre = (e) => !e.hasAttribute('data-rl') && !e.querySelector('[data-rl]');
          const egal = (x) => x === norm(t);
          const debut = (x) => x.startsWith(norm(t));
          const el = els.find((e) => egal(norm(e.textContent)) && libre(e) && profond(e, egal))
            || els.find((e) => debut(norm(e.textContent)) && libre(e) && profond(e, debut));
          if (el) el.setAttribute('data-rl', id + ':' + i);
        });
      }, { champs: c.champs, id });
      const m = await instantane(p, id);
      captures.push({ id, section: 'courriels', titre: c.titre, image: id + '.jpg', url: '', textes, note: '',
        apercu: { fichier: id, largeur: m.largeur, hauteurPage: m.hauteurPage, decalage: 0, hauteurVue: m.hauteurPage } });
      journal('courriel', id, textes.length);
    }
    await c2.close();
  });
}

// La maquette A du site de vente (chantier 2026-11-27_site-vente, copie ~/offreGen-site-vente, non commitée) :
// ses sections, le volet d'essai étape par étape, le courriel qui apporte l'offre. Les notes « Maquette : … » sont
// des remarques internes : elles ne sont pas à relire.
const VENTE = 'file://wsl.localhost/Ubuntu/home/xavie/offreGen-site-vente/docs/plans/2026-11-27_site-vente/';
const VENTE_IMG = '\\\\wsl.localhost\\Ubuntu\\home\\xavie\\offreGen-site-vente\\docs\\plans\\2026-11-27_site-vente\\MAQUETTE-site-vente-img\\';
const sansNotes = (textes) => textes.map((t) => (t && /^Maquette\b/.test(t) ? null : t));

function copierImagesVente() {
  const cites = new Set();
  for (const f of fs.readdirSync(ECRANS)) {
    if (!/\.(txt|css)$/.test(f)) continue;
    for (const m of fs.readFileSync(path.join(ECRANS, f), 'utf8').matchAll(/vente-img\/([A-Za-z0-9._-]+\.(?:jpe?g|png|svg|webp))/g)) cites.add(m[1]);
  }
  fs.mkdirSync(path.join(ECRANS, 'vente-img'), { recursive: true });
  for (const f of cites) {
    if (fs.existsSync(VENTE_IMG + f)) fs.copyFileSync(VENTE_IMG + f, path.join(ECRANS, 'vente-img', f));
    else journal('IMAGE ABSENTE', f);
  }
  journal('images de la maquette', cites.size);
}

async function vente(navigateur, bureau) {
  fs.mkdirSync(path.join(ECRANS, 'vente-img'), { recursive: true });
  await etape('site de vente', async () => {
    const ctx = await navigateur.newContext(bureau);
    const page = await ctx.newPage();
    await page.goto(VENTE + 'MAQUETTE-site-vente-a.html', { waitUntil: 'load' });
    await defiler(page);
    const parties = [['vente-haut', null, 'Haut de la page'], ['vente-video', '#video', 'La vidéo'], ['vente-fil', '#fil', 'Du chantier à la signature'],
      ['vente-clients', '#clients', 'Ce que disent les clients'], ['vente-gain', '#gain', 'Le temps gagné'], ['vente-dicter', '#dicter', 'Dicter sa première offre'],
      ['vente-image', '#image', 'Logo et couleurs'], ['vente-suisse', '#suisse', 'Vos données en Suisse'], ['vente-tarifs', '#tarifs', 'Tarifs'],
      ['vente-questions', '#questions', 'Questions'], ['vente-appel', '#appel', 'Rendez-vous'], ['vente-pied', 'body > footer, main ~ footer', 'Pied de page']];
    const vues = [];
    for (const [id, sel, titre] of parties) {
      const textes = await textesVisibles(page, sel, id);
      let rect;
      if (sel === null) {
        rect = await page.evaluate(() => ({ top: 0, height: document.querySelector('main section').getBoundingClientRect().top + scrollY }));
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.waitForTimeout(300);
        await page.screenshot({ path: path.join(IMG, id + '.jpg'), type: 'jpeg', quality: 72, clip: { x: 0, y: 0, width: 1280, height: Math.ceil(rect.height) } });
      } else {
        const el = page.locator(sel).first();
        await el.scrollIntoViewIfNeeded();
        await page.waitForTimeout(400);
        rect = await el.evaluate((e) => { const r = e.getBoundingClientRect(); return { top: r.top + scrollY, height: r.height }; });
        await el.screenshot({ path: path.join(IMG, id + '.jpg'), type: 'jpeg', quality: 72 });
      }
      vues.push({ id, titre, textes: sansNotes(textes), rect });
    }
    const ailleurs = new Set(vues.slice(1).flatMap((v) => v.textes));
    vues[0].textes = vues[0].textes.map((t) => (t && ailleurs.has(t) ? null : t));
    await page.evaluate(() => window.scrollTo(0, 0));
    const m = await instantane(page, 'vente');
    for (const v of vues) {
      captures.push({ id: v.id, section: 'site', titre: v.titre, image: v.id + '.jpg', url: '', textes: v.textes, note: '',
        apercu: { fichier: 'vente', largeur: m.largeur, hauteurPage: m.hauteurPage, decalage: Math.round(v.rect.top), hauteurVue: Math.ceil(v.rect.height) } });
      journal('capture', v.id, v.textes.filter(Boolean).length, 'textes');
    }

    // Le volet d'essai, une étape après l'autre, comme un visiteur.
    const essai = async (id, titre, opts = {}) => {
      await page.waitForTimeout(opts.attente ?? 900);
      await page.screenshot({ path: path.join(IMG, id + '.jpg'), type: 'jpeg', quality: 72 });
      const textes = sansNotes(await textesVisibles(page, '#essai', id));
      const mm = await instantane(page, id);
      captures.push({ id, section: 'site', titre, image: id + '.jpg', url: '', textes, note: opts.note || '',
        apercu: { fichier: id, largeur: mm.largeur, hauteurPage: mm.hauteurVue, decalage: 0, hauteurVue: mm.hauteurVue } });
      journal('capture', id, textes.filter(Boolean).length, 'textes');
    };
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.locator('[data-essai] >> visible=true').first().click();
    await page.waitForTimeout(6000);
    await essai('vente-essai-dicter', 'Essai, étape 1 : dicter', { attente: 300, note: 'Dans la maquette, la dictée est jouée : le micro reste éteint.' });
    await page.locator('#essai button').filter({ hasText: /J'ai fini/ }).first().click();
    await essai('vente-essai-metier', 'Essai, étape 2 : le métier', { attente: 1500 });
    await page.locator('#essai [data-metier]').first().click();
    await essai('vente-essai-attente', 'Essai : l’offre se prépare', { attente: 700 });
    await page.waitForTimeout(4500);
    await essai('vente-essai-offre', 'Essai, étape 3 : vérifier', { attente: 300 });
    await page.locator('#essai .essai-pied button >> visible=true').last().click();
    await essai('vente-essai-pdf', 'Essai, étape 4 : recevoir', { attente: 1500 });
    const champ = page.locator('#essai input[type=email] >> visible=true');
    if (await champ.count()) {
      await champ.first().fill('artisan@exemple.ch');
      await page.locator('#essai button >> visible=true').filter({ hasText: /Recevoir mon offre/ }).first().click();
      await essai('vente-essai-envoye', 'Essai : l’offre est envoyée', { attente: 1500 });
    }
    // L'écran des dictées épuisées : posé directement, sa seule entrée est la troisième dictée du jour.
    await page.evaluate(() => { document.getElementById('essai').dataset.s = 'limite'; });
    await essai('vente-essai-limite', 'Essai : dictées du jour épuisées', { attente: 500 });
    await ctx.close();
  });
  await etape('courriel de l’offre', async () => {
    const ctx = await navigateur.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, locale: 'fr-CH' });
    const page = await ctx.newPage();
    await page.goto(VENTE + 'MAQUETTE-site-vente-courriel.html', { waitUntil: 'load' });
    await page.waitForTimeout(600);
    await page.screenshot({ path: path.join(IMG, 'vente-courriel.jpg'), type: 'jpeg', quality: 72, fullPage: true });
    const textes = sansNotes(await textesVisibles(page, null, 'vente-courriel'));
    const m = await instantane(page, 'vente-courriel');
    captures.push({ id: 'vente-courriel', section: 'site', titre: 'Le courriel qui apporte l’offre', image: 'vente-courriel.jpg', url: '', textes, note: '',
      apercu: { fichier: 'vente-courriel', largeur: m.largeur, hauteurPage: m.hauteurPage, decalage: 0, hauteurVue: m.hauteurPage } });
    journal('capture', 'vente-courriel', textes.filter(Boolean).length, 'textes');
    await ctx.close();
  });
  copierImagesVente();
}
