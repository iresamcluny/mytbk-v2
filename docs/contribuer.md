# Contribuer : version courte

Tu veux aider ? Lis dans cet ordre : `LISEZMOI.md` (installer le site en
une commande, comptes de test), puis `AGENTS.md` (les règles : un test par
modification, l'argent seulement par `Journal`, tout en français, dépôt
public sans secret) et la **carte du code** dans `CLAUDE.md`.

Si tu utilises une IA, donne-lui `CLAUDE.md` : elle y trouve les règles et
la carte du code, donc elle n'a pas besoin de relire tout le dépôt.

Site de dev (fausses données) : https://dev-mytbkv2.iresam.net

Ta branche part de `dev` et ta pull request vise `dev` (le site de test). La CI
(formatage + tests) doit être verte ; Adrien relit et fusionne. La prod ne reçoit
que `main`, par une pull request `dev` → `main`.
