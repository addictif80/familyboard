// Lit sur l'entrée standard un tableau JSON de {id, spec} et répond la liste des spécifications que public/js/actions.js refuse d'analyser.
const A = require('../../public/js/actions.js');
const items = JSON.parse(require('fs').readFileSync(0, 'utf8'));
const bad = [];
for (const it of items) { try { A.parse(it.spec); } catch (e) { bad.push({ id: it.id, spec: it.spec.slice(0, 160), error: e.message.slice(0, 160) }); } }
console.log(JSON.stringify(bad));
