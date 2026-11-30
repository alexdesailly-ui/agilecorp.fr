/* ============================================
   AGILECORP - Outils WebMCP pour les agents intégrés au navigateur
   https://webmachinelearning.github.io/webmcp/
   Les outils de lecture s'appuient sur les versions Markdown du site.
   Le formulaire de contact est exposé de façon déclarative
   (attributs toolname / tooldescription dans index.html) : l'agent le
   pré-remplit, l'utilisateur garde la main sur l'envoi.
   ============================================ */
(function () {
  var mc = navigator.modelContext;
  if (!mc) return;

  var BASE = location.origin;
  var CASES = [
    { slug: 'recette-refonte-si-bancaire', title: "Recette d'une refonte SI bancaire", expertise: 'AMOA / QA', sector: 'Banque', duration: '4 mois', results: "-60 % d'anomalies en production, 380/380 cas de tests exécutés, Go-Live à la date" },
    { slug: 'deploiement-3000-utilisateurs', title: 'Déployer un outil auprès de 3 000 utilisateurs', expertise: 'Conduite du changement', sector: 'Assurance', duration: '6 mois', results: "92 % d'adoption, -40 % de tickets support" },
    { slug: 'sauver-projet-agile', title: 'Sauver un projet en cycle en V avec Scrum', expertise: 'Agilité / Scrum', sector: 'Services financiers', duration: '8 mois', results: 'Cycle de livraison divisé par deux, +35 % de satisfaction métier' },
    { slug: 'migration-applicative-critique', title: 'Migration applicative critique, 15 parties prenantes', expertise: 'Pilotage projet', sector: 'Banque', duration: '5 mois', results: 'Livré à la date, 0 incident post-MEP' }
  ];

  function text(t) { return { content: [{ type: 'text', text: t }] }; }
  function fetchMd(path) {
    return fetch(BASE + path, { headers: { Accept: 'text/markdown' } }).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.text();
    });
  }

  var tools = [
    {
      name: 'get_company_overview',
      description: "Présentation complète d'AgileCorp (cabinet de conseil IT, Aix-en-Provence) en Markdown : expertises (AMOA, QA, pilotage, agilité, conduite du changement), méthode, secteurs, résultats, partenariats ESN, carrières, coordonnées.",
      inputSchema: { type: 'object', properties: {} },
      annotations: { readOnlyHint: true },
      execute: function () { return fetchMd('/index.md').then(text); }
    },
    {
      name: 'list_case_studies',
      description: "Liste les retours de mission AgileCorp (cas clients anonymisés) avec expertise, secteur, durée et résultats. Filtre optionnel par mot-clé.",
      inputSchema: { type: 'object', properties: { query: { type: 'string', description: 'Mot-clé facultatif (ex. QA, banque, Scrum)' } } },
      annotations: { readOnlyHint: true },
      execute: function (args) {
        var q = ((args && args.query) || '').toLowerCase();
        var list = CASES.filter(function (c) {
          return !q || JSON.stringify(c).toLowerCase().indexOf(q) !== -1;
        }).map(function (c) {
          return Object.assign({ url: BASE + '/articles/' + c.slug + '.html' }, c);
        });
        return text(JSON.stringify(list, null, 2));
      }
    },
    {
      name: 'get_case_study',
      description: "Texte complet (Markdown) d'un retour de mission AgileCorp : contexte, diagnostic, actions, livrables, résultats.",
      inputSchema: {
        type: 'object',
        properties: { slug: { type: 'string', enum: CASES.map(function (c) { return c.slug; }) } },
        required: ['slug']
      },
      annotations: { readOnlyHint: true },
      execute: function (args) { return fetchMd('/articles/' + args.slug + '.md').then(text); }
    }
  ];

  try {
    if (typeof mc.registerTool === 'function') {
      tools.forEach(function (t) { mc.registerTool(t); });
    } else if (typeof mc.provideContext === 'function') {
      mc.provideContext({ tools: tools });
    }
  } catch (e) { /* API expérimentale : ne jamais casser la page */ }
})();
