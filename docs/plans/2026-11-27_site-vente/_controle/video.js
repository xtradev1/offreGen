// La vidéo de la page A : source choisie selon l'écran (16:9 ou verticale) et la version (?video=a muette, sinon B avec voix),
// durée lue, lecture lancée au clic et avancée, piste son présente ou non. Une capture par cas.
const pw = require(process.env.MK_PLAYWRIGHT);
const path = require('path');
const dossier = process.argv[2];
(async () => {
  const b = await pw.chromium.launch({ executablePath: process.env.MK_CHROMIUM, args: ['--autoplay-policy=no-user-gesture-required'] });
  const cas = [['dec-video-b', { width: 1280, height: 900 }, ''], ['dec-video-a', { width: 1280, height: 900 }, '?video=a'], ['m-dec-video-b', { width: 390, height: 844 }, ''], ['m-dec-video-a', { width: 390, height: 844 }, '?video=a']];
  for (const [nom, vue, q] of cas) {
    const p = await (await b.newContext({ viewport: vue, isMobile: vue.width < 500, hasTouch: vue.width < 500 })).newPage();
    const err = []; p.on('pageerror', (e) => err.push(e.message));
    await p.goto('file:' + path.join(dossier, 'MAQUETTE-site-vente-a.html').replace(/\\/g, '/') + q);
    await p.waitForTimeout(600);
    await p.evaluate(() => document.getElementById('video').scrollIntoView({ block: 'start' }));
    await p.waitForFunction(() => document.getElementById('video-dicta').readyState >= 1, null, { timeout: 15000 });
    const avant = await p.evaluate(() => { const v = document.getElementById('video-dicta'); return { src: v.currentSrc.split('/').pop(), duree: Math.round(v.duration * 10) / 10, l: v.videoWidth + 'x' + v.videoHeight }; });
    await p.locator('#video').screenshot({ path: path.join(dossier, 'MAQUETTE-site-vente-img', nom + '.jpg'), type: 'jpeg', quality: 72 });
    await p.evaluate(() => document.getElementById('video-dicta').play());
    await p.waitForTimeout(3000);
    const apres = await p.evaluate(() => { const v = document.getElementById('video-dicta'); return { t: Math.round(v.currentTime * 10) / 10, son: typeof v.mozHasAudio !== 'undefined' ? v.mozHasAudio : (v.webkitAudioDecodedByteCount > 0 || (v.audioTracks && v.audioTracks.length > 0)) }; });
    const cadre = await p.evaluate(() => { const r = document.getElementById('video-dicta').getBoundingClientRect(); return Math.round(r.width) + 'x' + Math.round(r.height); });
    console.log(nom + ' : ' + avant.src + ', ' + avant.l + ', ' + avant.duree + ' s, cadre ' + cadre + ' ; après 3 s de lecture : ' + apres.t + ' s, son décodé ' + apres.son + ' ; erreurs ' + (err.join(' ; ') || 'aucune'));
  }
  await b.close();
})();
