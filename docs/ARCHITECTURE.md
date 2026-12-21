# Architecture v12 - delta (PRIME sur v11 et l'historique) : XIII ci-dessous ; XII (v11) reste en vigueur

> **Equilibrage 5 h (prime sur les cibles XII.9 et les chiffres de l historique)** : progression complete ramenee d environ 9 h a environ 5 h par des valeurs du catalogue seulement (aucune mecanique, aucune migration : une partie existante garde son etat, seuls prix, chances et durees changent). Gains de revenus en debut de partie (trefle 8 $, trefle 4 f. 55 $ / 120 s), rapport de rentabilite d environ x3 par palier ($/min/case : 8, 27, 100, 300, 1000, 2900), ventes de graines et plans moins chers et moins gourmands en plante nouvelle, chances de mutation de base relevees (max_bp decales d autant), marche plus actif (clients toutes les 5 min, plancher 3 min ; ouverture 2 orchidees ; plan lotus 250 jetons ; lotus 12 %/min). Mesure : `SIMLOTUS=1 [SIMPROFILE=opti|normal|novice] php tests/sim_progression.php 11 12` ; medianes du lotus opti ~297 min, normal ~339, novice ~408 (avant : 638 / 691 / > 720). Le bot sim achete aussi les ameliorations de mutation et wilt_time, garde de quoi payer les graines du motif vise et produit de l argent dans les cases du motif tant que ces graines sont hors de portee.
>
> **Prix des ameliorations (prime sur toute mention de `n x base`)** : exponentiels, une seule formule `Rules::upgradeCost($cat, $id, $niveau)`, tous les reglages dans `src/config/economy.php`. `level_costs` reste prioritaire. `Rules::refundCost` garde l ancien tarif pour les remboursements de migration. Outils : `tests/sim_costs.php` (table, cumuls, remboursement) et `tests/sim_progression.php`.
>
> **Mastery (prime sur XII.7)** : chaque niveau donne +2 niveaux max a TOUTES les ameliorations de la famille. Engrais : au-dela du max classique, chaque niveau retire `per_level` % du temps RESTANT ; `min_grow_seconds` ne borne que les niveaux classiques.
>
> **Jardinier** : `gardener_cleanup` (type `gardener_clean`) retire les fanees de toute sa zone (meme recolte auto coupee), replante selon CFG_REPLANT et les graines. `target.kind` vaut `gardener` ou `garden` : deux sections dans la boutique.
>
> **Build statique** : tout le jeu est dans `dist/v-<empreinte>/` (css, js, app/bundle.json) pour que le cache du navigateur ne melange jamais deux versions. Une sauvegarde d une version plus recente renvoie 409 `outdated`, partie intacte.
>
> **Sauvegarde v10** : chaque jardin a sa taille (`GameState::sizeOf($g)`, `gardens[].size` dans le state). `grid_size` ne concerne que le jardin 1 ; `second_garden_size` le jardin 2 (3x3, 4x4 a l orchidee, 5x5 au lotus). Migration v<10 : niveaux equivalents offerts, aucune case perdue.

## XIV. Mobile / tactile (PROPOSITION v13, client seul : public/css, public/js, src/View/shell.php ; aucun changement serveur/API/sauvegarde ; vaut aussi pour le build statique XIII)
### XIV.1 Inventaire (grep)
- OK déjà : meta viewport (shell.php:14,27) ; panzoom.js = Pointer Events, pinch 2 doigts + pan 1 doigt (l.55-101), `touch-action:none` sur le jardin (garden.css:20) ; drag jardinier en pointerdown/move/up (garden.js:217,284-297) ; @media 900/600 px et reduced-motion (layout.css:12,78,91,98).
- CASSE : (a) menus cellule/jardinier = `contextmenu` seul (garden.js:94,232), pas d'appui long fiable sur iOS ; (b) semer = HTML5 `draggable`/`dragstart` (garden.js:344,356), inopérant au toucher ; (c) cases `.cell` en :hover seul (garden.css:56,203) ; (d) onglets absolus en haut, 5 libellés dans 360 px, hauteur ~1.9 rem < 44 px (layout.css:57-68,98) ; (e) `.tray 62vh`/`.notebook-page 72vh` : vh instable avec la barre d'URL, body `min-height:100vh` (base.css:6) ; (f) dialogue jardinier `calc(100% - 2rem)` sans max-height (garden.css:223) ; (g) cibles < 44 px : `.zoom-btn` 2 rem, `.btn` ~2.4 rem, `.ctx-item`, `.sell-row .slider`, `.sachet` ; (h) pas de safe-area (viewport-fit absent) ; (i) rubans `.notebook::before/after` à -1.2 rem débordent en x ; (j) menu `.ctx` position:fixed sans clamp bas/droite.
### XIV.2 Breakpoints (mobile-first additif, ordinateur inchangé > 900 px)
- `@media (max-width:900px)` (existant, conservé) ; `@media (max-width:600px)` = téléphone ; `@media (pointer:coarse)` = cibles 44 px (indépendant de la largeur) ; `@media (hover:none)` remplace les effets :hover par :active/:focus-visible.
- Unités : `100dvh` avec repli `100vh` (@supports) ; `.tray` hauteur 55dvh, `.notebook-page` 100% du reste ; `viewport-fit=cover` ajouté aux 2 meta de shell.php ; `padding: max(.8rem, env(safe-area-inset-*))` sur header, barre d'onglets, toast, dialogues.
- Aucune barre de défilement de page ajoutée au bureau (body overflow:hidden conservé > 900 px) ; en mobile le défilement vertical de page existant (layout.css:92) est gardé, le jardin garde `touch-action:none`, le carnet `overscroll-behavior:contain`.
### XIV.3 Mise en page mobile (<= 600 px)
- Header/comptoir compact : `.register-brand` masquée ou 1 ligne, `.money` 1.6 rem, stats en `flex-wrap`, options/langue en icônes 44 px.
- Onglets : `.tabs` passe de absolute à `position:sticky; bottom:0` (barre basse, 5 boutons `flex:1`, min-height 44 px, safe-area-inset-bottom), `.notebook` sans rubans, `padding-top:0` ; désactivés = `aria-disabled` visuel inchangé. Repli si > 5 libellés : `overflow-x:auto; scroll-snap-type:x proximity`.
- Boutique/améliorations, Golden Market, guide : grilles en 1 colonne (`.upgrade` grid-areas empilées, bouton pleine largeur), `.bubble-foot .btn` pleine largeur, `.sell-row` en colonne, curseur hauteur 44 px.
### XIV.4 Gestes (JS ; modules ui/gestures.js NOUVEAU + garden.js + panzoom.js)
- Appui long = clic droit : `pointerdown` touch/pen, minuteur 500 ms, annulé si déplacement > DRAG_PX (panzoom) / pointerup / pointercancel / 2e doigt ; déclenche le même handler que `contextmenu` (onCellMenu, menu jardinier) avec clientX/Y ; `contextmenu` natif reste (souris) ; un `contextmenu` suivant l'appui long est ignoré (anti-doublon 700 ms) ; `-webkit-touch-callout:none; user-select:none` sur `.cell`, `.gardener`.
- Semis tactile : pas de DnD HTML5 ; tap sur un sachet = le sélectionne (classe `.armed`), tap sur une case vide = plante (même `actions.plant`), re-tap annule ; le DnD souris reste. Le serveur reste maître (aucune règle client).
- Jardinier : déjà pointer ; ajouter `touch-action:none` sur l'élément fantôme, seuil DRAG_PX pour distinguer tap/appui long ; cible dépôt via `elementFromPoint` (pas de :hover).
- Pan : 1 doigt sur fond ou case ; pinch 2 doigts (existant) ; boutons zoom 44 px ; `wheel` souris inchangée. Un glissement annule le tap (panzoom.js:104).
- Menus `.ctx` : clamp dans `visualViewport` ; sur `max-width:600px` en bottom-sheet (largeur 100 %, items 44 px).
### XIV.5 Dialogues
- `dialog.gardener-dialog`, blueprints, options : <= 600 px = plein écran (`width/height:100dvh; max-width:none; margin:0; border-radius:0`), contenu `overflow-y:auto`, bouton Fermer collant en haut, safe-area ; bureau inchangé. Échap/backdrop inchangés ; focus rendu à l'ouvreur.
### XIV.6 Contraintes
- CSP stricte, pas d'inline, pas d'innerHTML (createElement/textContent) ; toute couleur (dont `.armed`, bottom-sheet) uniquement dans themes.css via variables ; nouveaux libellés (ex. aria « Sélectionné », « Appui long : menu ») dans i18n/en.js ET fr.js, parité testée ; localStorage en try/catch ; reduced-motion couvre les nouveaux effets.
### XIV.7 Fichiers et tests
- dev : public/css/{layout,garden,shop,market,options,base}.css, themes.css (variables), public/js/ui/{gestures(new),garden,panzoom}.js, i18n/{en,fr}.js, src/View/shell.php (viewport-fit seul). qa : tests/mobile_css.mjs (statique : présence viewport-fit, @media 600/coarse/hover:none, dvh, safe-area, pas de couleur littérale hors themes.css, `min-height:44px`/2.75rem sur .tabs button/.zoom-btn/.ctx-item, pas de `style=`/innerHTML) ; tests/gestures.mjs (faux DOM : appui long 500 ms déclenche onCellMenu, annulé par mouvement/up/2e doigt, pas de doublon avec contextmenu ; tap sachet + tap case => actions.plant ; pinch/pan existants non régressés ; clamp menu) ; parité i18n étendue dans la suite existante ; régression : suites actuelles vertes.
### XIV.8 Objections qa intégrées - SCHÉMA FIGÉ v13 (remplace XIV.4/XIV.7 en cas de conflit)
- Pan vs appui long : le pan démarre au-delà de DRAG_PX ; l'appui long (500 ms) s'annule au-delà de DRAG_PX, au pointerup/cancel ou au 2e doigt ; un appui long déclenché supprime le tap/clic suivant ; le `contextmenu` qui suit est `preventDefault` + ignoré 700 ms.
- Jardinier : drag et appui long mutuellement exclusifs (le premier qui s'arme annule l'autre) ; `setPointerCapture` sur le pointeur primaire, pointeurs secondaires ignorés (le pinch reste au jardin).
- gestures.js ne réagit qu'à `pointerType` touch ou pen ; mouse ne déclenche rien (test dédié) ; le DnD souris reste.
- Sachet : tap = arme (`aria-pressed=true`, `.armed`) ; tap sur case vide = plante ; sur case occupée = no-op sans erreur, sachet reste armé ; désarmé par Échap, changement d'onglet, fermeture de dialogue, sachet épuisé ou verrouillé (tap sur verrouillé : rien), tap hors du jardin.
- Clavier : sachet armable par Entrée/Espace ; case plantable par Entrée/Espace si armé ; menu contextuel par Shift+F10 ou touche Menu (même handler).
- iOS : `-webkit-touch-callout:none; user-select:none` sur `.cell`, `.gardener`, `.sachet`, libellés.
- Tests : étendre tests/js_v7b.mjs (pas de gestures.mjs) ; minuteurs injectables, stubs PointerEvent et setPointerCapture ; tests/mobile_css.mjs reste pour le statique CSS.
SCHÉMA FIGÉ v13

## XIII. Build statique GitHub Pages via PHP-WASM (FIGÉ, voir XIII.7)
### XIII.1 Faisabilité (npm view du jour ; API de @php-wasm à confirmer par un spike dev)
- Paquets Playground : `@php-wasm/web` 3.1.71 (runtime + `loadWebRuntime`) et `@php-wasm/web-8-3` 3.1.71 (binaire PHP 8.3, ~50 Mo non empaqueté dont variantes asyncify/JSPI ; ~un seul .wasm à servir, quelques Mo en gzip, GitHub Pages gzippe). Versions ÉPINGLÉES exactes + package-lock. Installés par `npm ci` dans `node_modules`, puis COPIÉS dans `dist/vendor/php-wasm/` (aucun CDN, CSP 'self').
- Extensions Playground : mbstring, json, ctype, hash, random_bytes présents ; le code n'utilise aucun `mb_*` (grep) et `hash_equals`/`random_bytes` sont natifs. Dev vérifie par `php_ini_loaded_file`/`extension_loaded` dans le spike ; échec => on retire la dépendance, pas de réécriture du moteur.
- API attendue : `PHP` (`@php-wasm/universal`) : `writeFile`/`mkdir` sur MEMFS, `run({ scriptPath, env, $_SERVER, body })` ou `request()`. Si l'API diffère, seul `public/js/static/runtime.js` change.
### XIII.2 Contrats
- Refactor pur (déplacement) : corps de `public/api.php` -> `src/Http/ApiHandler.php` : `handle(string $method, ?string $lang, array $server, string $raw, StateStore $store, ?string $csrfSession, float $now): array{status:int,body:array}`. `api.php` ne garde que headers/session/`microtime`/`out`. Mode `php -S` inchangé octet pour octet ; tests existants inchangés (tests/http.php est le garde-fou).
- `src/Static/entry.php` (nouveau) : lit l'enveloppe JSON d'entrée `{method, lang, ctype, body, now, game}` (game = `toArray()` précédent ou null), utilise `ArrayStateStore`, CSRF sauté (un seul utilisateur, pas de serveur ; jeton `static` dans la meta), appelle `ApiHandler`, imprime `{status, body, game}` sur stdout (une ligne JSON). Mêmes codes d'erreur et corps qu'en XII ; 500 => `server_error`.
- `public/js/static/shim.js` (nouveau, chargé AVANT le module principal, script externe) : remplace `window.fetch` UNIQUEMENT pour `api.php` (URL relative, déjà le cas dans api.js:25) ; file d'attente promise série (remplace le verrou de session) ; `now = Date.now()/1000` ; `lang` = en-tête X-Lang ; retourne `new Response(JSON.stringify(body), {status, headers:{'Content-Type':'application/json'}})`. `HEAD` => 200 vide.
- Persistance : localStorage clé `mg.static.v1` = JSON `{game}` (try/catch partout ; échec d'écriture => on garde en mémoire et on affiche l'erreur existante `server_error`). Migration = celle de `GameState::fromArray` (inchangée). Export/Import utilisent `SaveCodec` comme avant ; événement `storage` : une autre onglet => relire avant chaque requête (dernier écrit gagne).
- Chargement paresseux du runtime à la 1re requête ; si WASM échoue => réponse 500 `server_error` (message i18n existant), jamais d'exception non gérée.
### XIII.3 Build et fichiers
- `tools/build_static.mjs` (dev, node ; appelle `php tools/render_shell.php` qui imprime `View\shell('static')`) produit `dist/` : `index.html` (shell pré-rendu, meta csrf=`static`, + `<script src="js/static/shim.js">`, + meta CSP), `css/`, `js/` (copie de public/), `app/` (bundle `bundle.json` : chemin -> contenu de `src/**` + `src/config/**`, monté en MEMFS au démarrage), `vendor/php-wasm/`, `.nojekyll`. Aucune URL absolue `/...` ; tout est relatif (sous-chemin `/Mutation_Garden/`).
- CSP meta : `default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; connect-src 'self'; img-src 'self'; worker-src 'self' blob:; base-uri 'none'; form-action 'none'` (`frame-ancestors`/X-Frame-Options impossibles en meta : limite assumée). `worker-src blob:` seulement si le spike prouve que le runtime l'exige.
- `package.json` + lockfile (racine, dev seulement ; `tests/*.mjs` sans dépendance restent valides). `.github/workflows/pages.yml` (dev) : checkout, `shivammathur/setup-php` 8.3, `setup-node`, `npm ci`, `node tools/build_static.mjs`, `actions/upload-pages-artifact` (path dist) + `actions/deploy-pages`, permissions `pages: write, id-token: write`. Aucun push par l'équipe.
### XIII.4 Attribution des fichiers
- dev : `src/Http/ApiHandler.php`, `public/api.php` (réduit), `src/Static/entry.php`, `tools/render_shell.php`, `tools/build_static.mjs`, `public/js/static/{shim,runtime}.js`, `package.json`, `.github/workflows/pages.yml`, `.gitignore` (node_modules, dist). qa : `tests/` seul. architect : docs/.
### XIII.5 Écarts et risques (à relire par qa)
- Invariant « serveur maître du temps/tirages » inapplicable : tout est client (horloge et localStorage falsifiables) ; tricher n'est plus empêchable, assumé et documenté. Invariants de non-fuite (plantes non découvertes) : le PHP calcule toujours la vue, mais le catalogue est téléchargé dans bundle.json => non secret en statique.
- Taille/démarrage : plusieurs Mo de wasm + init (1-3 s typiques) ; mesurer ; `bundle.json` < 1 Mo. Pas de service worker (v1). Cache navigateur : noms de fichiers wasm versionnés par la version du paquet.
- Sessions : aucune (`session_start` jamais appelé en statique) ; `random_bytes`/`microtime` non utilisés par le handler (now injecté ; RNG = `random_int` (voir XIII.7 pt 1)).
- Multi-onglets : dernier écrit gagne. Quota localStorage : sauvegarde < 100 Ko, négligeable.
### XIII.6 Tests qa (étendre l'existant)
- `tests/static_smoke.mjs` : (a) shim avec `fetch`/`localStorage` factices : file série, persistance, localStorage qui jette ; (b) contrat entry.php exécuté par `php` CLI avec enveloppe fixée : GET, plant, 409, import invalide 400, 413, now injecté déterministe, sortie JSON valide ; (c) si `node_modules/@php-wasm` présent, même scénario dans php-wasm (saut sinon) ; (d) audit de `dist/` : aucun `src="/`/`href="/`, aucun script/style inline, meta CSP présente, pas de `innerHTML`. Tests `tests/http.php` inchangés et verts après le refactor ApiHandler.

### XIII.7 Amendements après objections qa (PRIMENT sur XIII.1-XIII.6)
1. RNG = `random_int` (Engine.php:30,58,206,409), pas `mt_rand`. Le spike doit prouver que `random_int` fonctionne dans php-wasm ; sinon STOP et remontée à l'architecte.
2. Refactor ApiHandler NON pur (api.php:39-119). Restent dans `api.php` : `out`/`proto_error`/exit, header `Allow`, HEAD, `Boot::session` + `Csrf::verify`, lecture `php://input` et `CONTENT_LENGTH`. `ApiHandler` reçoit `$raw`, `$ct`, `$len` déjà lus et renvoie `{status, body}`. Ordre des erreurs inchangé : 405, 403, 415, 413, 400. `tests/http.php` vert AVANT et APRÈS le refactor (dev lance avant de toucher).
3. En statique, l'état localStorage passe par `SaveCodec::decode`/import avec les bornes de XII.0.2 (pas `ArrayStateStore`->`fromArray` brut). JSON corrompu, hostile ou version inconnue => partie neuve, sans exception ni 500.
4. Multi-onglets : `mg.static.v1` est relu DANS la file série, juste avant chaque requête (remplace la relecture sur événement `storage`).
5. Horloge : `now = max(Date.now()/1000, last_tick)` (un recul est borné) ; l'absence longue est plafonnée côté moteur/entrée (plafond = valeur déjà appliquée par Engine, sinon cap dev documenté dans entry.php).
6. Échec d'écriture localStorage : message visible DISTINCT (clé i18n EN+FR `save_failed`, parité testée), différent de `server_error` ; l'état reste en mémoire.
7. Test XIII.6 (c) (php-wasm vs entry.php en CLI, mêmes enveloppes, mêmes sorties) OBLIGATOIRE en CI ; sauté seulement en local sans `node_modules`.

SCHÉMA FIGÉ v12

## XII. v11 Golden Market (FIGÉ, voir XII.0)
SCHÉMA FIGÉ v11

### XII.0 Amendements après objections qa (PRIMENT sur XII.1-XII.13)
1. `Rules::effectiveMaxLevel` est la SEULE source de `max_level` (achat, level_requires, effets, clamp d'import, vue) ; test qui l'impose (grep : aucun autre accès à `['max_level']` hors catalogue/validation). Mastery seed exclue : écart assumé vs la spec (seed déjà 100 %, limite absolue) ; à signaler à l'utilisateur.
2. Import hostile (normatif) : `tokens` int borné `[0, MAX_TOKENS]` ; `rep`, `stats`, `streak`, `best_streak` entiers bornés >= 0 (`streak <= best_streak`) ; `last_deliver_at`/`next_at` finis, `next_at <= now + 600` sinon `now + délai` ; marché `open=false` => `customer=null`, `ups` marché 0, `tokens=0` ; `customer` validé (type connu, plantes du catalogue ET découvertes, pas de doublon, qty dans `[1, qtyMax(type, contracts)]`, nombre d'espèces <= max du type, indices nom/ligne en bornes) sinon `null` ; aucune récompense lue de la sauvegarde (recalculée).
3. `fromArray` : parser `market` AVANT `upgrades` (niveaux Mastery légitimes ni écrêtés ni remboursés) ; test aller-retour JDM7 avec Mastery maximale.
4. Atomicité : on suppose le verrou de session PHP (`session_start` Boot.php:21, aucun `session_write_close` avant la fin de l'action), donc requêtes d'une session sérialisées ; de plus `deliver` est idempotent par `customer === null`. Test HTTP : 2 `deliver` successifs, un seul gain.
5. Étape marché exécutée HORS des `return` précoces de `Engine::tick`, ordre : mutations, jardinier, marché. 10 h d'absence = 1 seul client, `arrived_at = now`, plantes demandées = découvertes à cet instant (après mutations).
6. Blueprint lotus absent de la vue tant qu'orchid non découverte ou marché fermé ; `cost = {tokens}` seul ; non-fuite testée sur le JSON complet ET sur les messages d'erreur (aucune chaîne lotus/celestial dans les erreurs d'une partie neuve).
7. EXCEPTION autorisée (revue qa) : `Rules::mutationCandidates` évalue, par case cible, les recettes par nombre de supports décroissant (tri stable, égalité = ordre du catalogue ; le sandwich historique garde la priorité maximale, les 4 recettes existantes sont inchangées), sinon `golden_orchid_corners` (4 lys diagonaux) masquait le motif lotus.
8. EXCEPTION autorisée (revue qa) : les jetons par unité `U` de XII.6 sont doublés (2/4/10/28/80/320) dans `src/config/market.php` pour ramener la découverte médiane du lotus dans la cible (389 min mesurés avec les valeurs initiales).
Non bloquants retenus : tests recettes (3x3 et 4x4 sans lotus, centre 5x5 seul, 4 recettes existantes inchangées) ; récompense recalculée = écart assumé (test : achat `deals` avec client présent) ; marché fermé = zéro tirage RNG ; compteurs dynamiques ; `SIMLOTUS` requis (qa l'ajoute ; valeurs lotus ajustables après mesure) ; parité EN/FR de tous les nouveaux textes.
Source : docs/SPEC_golden_market.md. Attribution : dev = `src/`, `public/` ; qa = `tests/` (dont sim) ; architect = `docs/`. Valeurs chiffrées = point de départ, à valider par la sim (XII.9).

### XII.1 Vérifications préalables (faits lus dans le code)
| point | constat | conséquence |
|---|---|---|
| Taille de grille max | `Rules::gridSizeFor` = `min(5, 3 + grid_size)` (Rules.php:154) ; `MAX_GRID_SIZE = 8` ne sert qu'au clamp d'import v<6 (GameState.php:145) | 5x5 atteignable (upgrade `grid_size` niv.2, existant) ; max effectif 5 |
| Moteur offsets/rotations | `patternVariants`, `patternMinGrid`, `neighborAt` génériques ; offset `abs <= 4`, `min_grid <= 5` OK ; bords NON toriques (`neighborAt` renvoie null hors grille) | 5x5 géré ; avec offsets ±2 la cible ne peut être que le centre exact |
| BLOQUANT 1 | `validateCatalog` rejette `count(cells) > 8` (Rules.php:~608) | passer à `<= 16` ; le motif lotus a 12 cases |
| BLOQUANT 2 | `validateCatalog` impose `blueprint = {money, plants:{prev:n}}` (Rules.php:~641) ; `buyBlueprint`/`StateView::blueprints` supposent `prev` | nouvelle forme `blueprint = {tokens:int, requires_market:true}` (sans money/plants), prev = orchid ; branches dédiées |
| `mutationCandidates`/`tick` | motif évalué sur les cases vides de chaque jardin à chaque pas de 60 s | aucun système parallèle ; coût 25 cases x 5 recettes x 12 offsets négligeable |
| `upgradeCost(n)` | `level_costs[n]` sinon `n x base` (Rules.php:257) | les niveaux Mastery au-delà du max classique coûtent `n x base` : aucun changement |

### XII.2 Incohérence de la recette, tranchée
La spec texte dit « 8 orchids + 4 lilies » ; son dessin et le § 9 condensé disent 4 orchids + 8 lilies. DÉCISION : **4 Golden Orchids aux 4 sommets cardinaux à distance 2 (±2,0 / 0,±2) + 8 Moon Lilies sur l'anneau 3x3**. Raisons : (1) géométrie : il n'existe que 4 positions cardinales à distance 2 ; 8 orchids imposeraient des positions non symétriques absentes du dessin ; (2) cohérence avec les recettes existantes (la plante la plus rare en petit nombre) ; (3) 8 orchids mûres simultanées (72 000 $) rendraient la fin de jeu infaisable. Les 12 cases restantes (coins du 5x5 hors anneau) sont indifférentes. À signaler dans le rapport utilisateur.

### XII.3 Modèle d'état, VERSION 8 -> 9, migration
`GameState::VERSION = 9`. Deux nouveaux champs (constructeur, `with`, `toArray`, `fromArray`), avec défauts pour les anciennes sauvegardes.
| champ | type | défaut / bornes |
|---|---|---|
| `tokens` | int | 0 ; clamp `[0, MAX_TOKENS = 1 000 000 000]` |
| `market` | array | voir ci-dessous |
`market` : `open` bool (false) ; `next_at` float (0) ; `serial` int (0, id croissant du client, borné 2^31) ; `customer` null ou `{id:int, type:'normal'|'rich'|'vip'|'golden', persona:int 0..3, name:[int,int], line:int 0..2, items:[{plant:string, qty:int 1..200}], arrived_at:float}` ; `rep` int (points, 0..1 000 000) ; `streak`, `best_streak`, `last_deliver_at` (float, 0) ; `stats:{delivered,earned,vip_seen}` ints >= 0 ; `ups` map id -> niveau (11 ids de XII.7, tous à 0).
Non stockés (recalculés, donc jamais désynchronisés) : récompense, niveau de réputation, textes. Le lotus n'ajoute aucun champ : `discovered`, `seeds`, `plants`, `blueprints` sont indexés par le catalogue (`GameState::new` et `fromArray` bouclent déjà dessus).
Migration `fromArray` : `v <= 8` => `tokens = 0`, `market` par défaut (fermé), ids de plantes/recettes/améliorations absents complétés à 0/false (comportement existant). Aucune perte. `v > 9` => `import_unsupported_version` (existant). Pas de remboursement.
Validation d'import du `market` (tout écart est réparé, jamais d'exception) : types forcés ; `customer` invalide (type inconnu, plante inconnue ou non découverte, qty hors `[1, qtyMax(plante,type,contracts)]`, indices hors catalogue, items vides ou doublons) => `customer = null` et `next_at = now + délai` ; `next_at` > `now + 2 x 600` => `now + délai` ; `ups[id] > max_level` => clamp sans remboursement (jetons) ; marché `open=false` => `customer=null`, `ups` remis à 0 (rien d'exploitable fermé). Profondeur JSON max 5 <= limite 6 de `SaveCodec` (json_decode depth 6) ; taille bien sous `MAX_LEN` 32768.

### XII.4 Format de sauvegarde JDM7
Préfixe `JDM7.` + base64url + `.` + crc32b : INCHANGÉ. Le payload JSON gagne `"v":9`, `"tokens"`, `"market"` (clés ci-dessus). Les codes `v` 1..8 s'importent avec migration. L'export v9 n'est pas lisible par une build v8 (`import_unsupported_version`), comportement existant et accepté.

### XII.5 API : actions et erreurs
`ApiRequest::SCHEMAS` (aucun paramètre libre ; ni commande ni prix côté client) :
| action | champs | succès | échecs (ordre de vérification, après tick) |
|---|---|---|---|
| `open_market` | aucun | tokens 0, `open=true`, `next_at = now + 60`, stock `golden_orchid` -5 | `market_open` ; `market_locked` (orchid non découverte) ; `insufficient_plants` |
| `deliver` | aucun | voir XII.6 | `market_locked` ; `no_customer` ; `insufficient_plants` (aucune livraison partielle) |
| `buy_market_upgrade` | `upgrade:id` | -tokens, niveau +1 | `market_locked` ; `unknown_upgrade` ; `locked` (rep/prérequis) ; `max_level` ; `insufficient_tokens` |
| `buy_mastery` | `upgrade:id` | idem (ids `mastery_*`) | idem `buy_market_upgrade` + `locked` si aucune amélioration de la famille n'est au max classique |
| `buy_blueprint` (existant) | `recipe:id` | lotus : -500 tokens | `blueprint_locked` (orchid non découverte ou marché fermé) ; `blueprint_owned` ; `insufficient_tokens` ; `unknown_recipe` |
Un échec ne modifie que le tick (invariant existant). Nouveau en plus de `*_garden` : `garden` n'est pas accepté sur ces actions.
Nouveaux messages (StateView MESSAGES_EN/FR ; parité testée) :
| code | EN | FR |
|---|---|---|
| `market_locked` | The market is not open yet. | Le marché n'est pas encore ouvert. |
| `market_open` | The market is already open. | Le marché est déjà ouvert. |
| `no_customer` | There is no customer at the stand. | Aucun client au stand. |
| `insufficient_tokens` | Not enough Golden Tokens. | Pas assez de Golden Tokens. |
`unknown_upgrade`, `locked`, `max_level`, `insufficient_plants`, `unknown_recipe`, `blueprint_*` réutilisés. Rien d'autre côté `api.php` : router les 3 nouvelles actions vers `Engine::openMarket/deliver/buyMarketUpgrade` (`buy_mastery` = même fonction, ids filtrés par préfixe).

### XII.6 Clients : génération dans le tick, livraison
**Tick** : le pas marché est une étape distincte exécutée à CHAQUE `Engine::tick` (y compris quand `steps < 1` ou `now < mutLast` : refactoriser, ne pas la placer après les `return` précoces). Condition : `market.open && customer === null && now >= next_at`. Alors UN SEUL client est généré, `arrived_at = now` (pas `next_at` : l'absence ne consomme pas la fenêtre de série), pas de rattrapage, jamais de boucle. Client présent : conservé tel quel, jamais expiré. Marché fermé : zéro tirage RNG (les tests/sim existants restent identiques).
**Ordre des tirages** (RNG injecté `rng(a,b)`, déterministe) : 1) type `rng(1,10000)` ; 2) nombre d'espèces si variable ; 3) espèces (tirage pondéré sans remise) ; 4) quantité par espèce `rng(lo,hi)` ; 5) persona `rng(0,3)` ; 6) prénom `rng(0,N1-1)`, titre `rng(0,N2-1)` ; 7) ligne `rng(0,2)`. Noms et phrases : `src/config/customers.php` (EN/FR, 12 prénoms, 8 titres, 4 personas x 3 lignes) ; la vue les traduit via `X-Lang`.
**Délai** : `delay = max(300, 600 x (100 - 10 x niv_frequency) / 100)` s (600/540/480/420/360/300). `next_at = now_de_la_livraison + delay`. Pas de jitter.
**Livraison** (`deliver`) : tick ; contrôles ; retire `qty` du stock `plants` (pas seeds ni cases) ; crédite ; `customer = null`, `next_at = now + delay` ; `serial` inchangé ; stats/rep/série. Idempotence : le 2e appel trouve `customer === null` => `no_customer`, aucun double gain.
**Types** (poids en points de base sur 10 000 ; tirage du plus rare au plus commun : golden, vip, rich, sinon normal ; un type non autorisé est reversé sur normal) :
| type | poids base | + par niv. VIP Attraction | condition | espèces | quantité | `typeBp` récompense | rep gagnée |
|---|---|---|---|---|---|---|---|
| normal | reste (8160 -> 6610) | - | - | 1 (2 à 25 % si contracts >= 1) | x1 | 10000 | 1 |
| rich | 1500 | +200 | rep >= 1 | 1 (2 à 30 % si contracts >= 1) | x2 | 12000 | 2 |
| vip | 300 | +100 | rep >= 3 et contracts >= 2 | 2 (candidats >= sunflower) | x1,5 | 15000 | 4 |
| golden | 40 | +10 | rep >= 4 et contracts >= 3 | 3 (candidats >= moon_lily) | x2 | 20000 | 8 |
Max niv.5 attraction : rich 2500, vip 800, golden 90 ; jamais garanti. Si moins d'espèces candidates que demandé : on prend ce qui existe (min 1).
**Choix de plante** (parmi les DÉCOUVERTES, pondération) : tableau suivant. Poids x2 pour orchid/lotus si contracts >= 3. Plante exigeant plus de réputation que le joueur n'en a : exclue.
| plante | unité jetons `U` | poids | rep min | quantité normale (min-max) |
|---|---|---|---|---|
| clover | 1 | 10 | 0 | 20-40 |
| lucky_clover | 2 | 20 | 0 | 10-20 |
| sunflower | 5 | 30 | 0 | 5-10 |
| moon_lily | 14 | 25 | 1 | 3-6 |
| golden_orchid | 40 | 15 | 2 | 1-3 |
| celestial_lotus | 160 | 10 | 3 | 1-2 |
Quantité finale = `round(rand(lo,hi) x qtyMult)` bornée à `[1,200]` ; contracts >= 2 : `hi` x 1,5 avant mult. Réputation : niveaux 0..5 à 0/5/15/35/70/120 points.
**Récompense** (entiers) : `base = somme(qty x U)` ; `bonus_bp = deals x 1000 + niv_rep x 200 + (type != normal ? generous x 1000 : 0) + perfect x 1000 + streakBp` ; `reward = clamp(1, MAX_TOKENS, intdiv(base x typeBp x (10000 + bonus_bp) + 50 000 000, 100 000 000))`.
**Perfect Delivery** : au `deliver` réussi seulement, `rng(1,10000) <= 800` (8 %) => +1000 bp et +1 point de réputation ; le message de succès l'indique.
**Delivery Streak** : si `arrived_at`-livraison <= 1800 s (fenêtre) et `last_deliver_at` récent (`now - last_deliver_at <= 1800 + delay`) => `streak+1`, sinon `1` ; palier `streakBp` : >= 3 : 500 ; >= 5 : 1000 ; >= 10 : 2000. Aucune pénalité autre que la remise à 1. `best_streak = max`.
**Daily Special** : HORS périmètre v11 (le seul slot de client rend l'intégration non propre ; spec : optionnel).
**Aperçu** (vue) : `reward` sans perfect, avec `streakBp` du prochain palier atteint.

### XII.7 Améliorations du marché et Mastery (catalogue `src/config/market.php`, EN/FR, validé par `Rules::validateCatalog`)
| id | niveaux | effet par niveau | coûts jetons (niv.1..n) | condition |
|---|---|---|---|---|
| `market_frequency` | 5 | délai -10 % (plancher 300 s) | 40, 90, 160, 260, 400 | marché ouvert |
| `market_deals` | 5 | +10 % jetons (additif) | 60, 120, 200, 320, 500 | marché ouvert |
| `market_attraction` | 5 | poids rich/vip/golden XII.6 | 50, 100, 180, 300, 460 | rep >= 1 |
| `market_generous` | 3 | +10 % sur clients non normaux | 120, 250, 450 | rep >= 2 |
| `market_contracts` | 3 | niv.1 : 2 espèces ; niv.2 : quantités +50 % + VIP ; niv.3 : poids x2 rares + golden | 80, 200, 400 | rep >= 2 |
| Réputation | 5 niveaux auto | +2 % jetons/niveau + déblocages XII.6 | non achetable (affichée en lecture seule) | - |
| `mastery_speed` | 2 | +2 niveaux max aux `*_speed` | 250, 600 | rep >= 2 + une `*_speed` au max classique |
| `mastery_price` | 2 | +2 niveaux max aux `*_price` | 400, 900 | idem pour `*_price` |
| `mastery_mutation` | 2 | +2 niveaux max aux `*_mutation` ; `max_bp` + bonus x per_level (plafond dur 3000 = 30 %) | 500, 1100 | idem pour `*_mutation` |
Total : 4 740 jetons (marché) + 3 750 (Mastery) + 500 (plan lotus).
**Règle Mastery** : `effMax(u) = max_level + 2 x niv_mastery(famille)` où famille = `effect.type` dans {grow_time_pct, sell_price_pct, mutation_chance_bp}. Limites absolues conservées : `*_speed` : `effMax` borné au premier niveau qui atteint `min_grow_seconds` (la durée reste > 0) ; `*_mutation` : `max_bp` relevé comme ci-dessus ; `*_price` : somme `<= 1000 %` (invariant existant). Famille **seed EXCLUE** : tous les `*_seed` atteignent déjà 100 % au niveau max (invariant v10 XI.3), un niveau de plus serait vide. Conséquence honnête : `mastery_speed` n'a d'effet réel que sur `clover_speed` (3->5) et `moon_lily_speed` (3->4, plancher 150 s) ; les autres `*_speed` sont déjà au plancher, d'où le prix bas. Coûts des niveaux bonus : `Rules::upgradeCost` inchangé (`n x base`), donc non plafonnés par `level_costs` (voir choix éco 5). Tous les points de lecture de `max_level` (achat, `levelUnlocked`, effets, clamp d'import, vue) passent par `Rules::effectiveMaxLevel($cat,$s,$id)` : source unique. Migration/clamp d'import v10 XI.6.5 utilise `effectiveMaxLevel` calculé avec `market.ups` DÉJÀ chargé (parser `market` avant `upgrades`), sinon un niveau Mastery serait remboursé à tort.

### XII.8 Celestial Lotus
| élément | valeur |
|---|---|
| plante `celestial_lotus` (dernière de `plants.php`) | EN « Celestial Lotus », FR « Lotus céleste », icône ✿ ; `grow_seconds` 720 ; `wilt_seconds` 420 ; `sell_price` 35000 ; `seed_free` false ; `seed_chance` 75 ; `seed_price` 35001 ; `start_discovered` false |
| recette `celestial_alignment` (dernière de `mutations.php` : id opaque `bp5`, numérotation existante intacte) | `result` celestial_lotus ; `chance_bp` 500 (5 %/min) ; pattern `offsets`, `mature` true, `rotations` 1 (motif invariant par rotation de 90 deg : 4 serait redondant), 12 cellules : `golden_orchid` en (-2,0),(2,0),(0,-2),(0,2) ; `moon_lily` en (-1,-1),(-1,0),(-1,1),(0,-1),(0,1),(1,-1),(1,0),(1,1) ; `min_grid` 5 |
| blueprint | `['tokens' => 500, 'requires_market' => true]` ; payable seulement en jetons ; conditions : `golden_orchid` découverte ET `market.open` ; le plan révèle la recette mais n'est pas requis techniquement |
| améliorations classiques (condition : `discovered celestial_lotus`) | `lotus_speed` 5 x 10 %, `min_grow_seconds` 360, base 20000 $ + 1 lotus ; `lotus_price` 5 x 20 %, base 30000 $ + 1 lotus, requires `lotus_speed` >= 2 ; `lotus_seed` 5 x 5 (75+25 = 100), base 40000 $ + 1 lotus ; `lotus_mutation` cible `celestial_alignment`, 5 x 100, `max_bp` 1000 (= 500 + 5 x 100), base 50000 $ + 1 lotus |
| compteurs | plantes 5 -> 6 ; recettes 4 -> 5 ; améliorations 22 -> 26 |
Dev : (1) `validateCatalog` : cells <= 16 ; blueprint = soit forme existante, soit `{tokens, requires_market}` (prev = plante précédente, vérifiée découverte) ; (2) `buyBlueprint` : branche tokens ; (3) `StateView::blueprints` : carte lotus absente tant que conditions fausses ; non possédée : `cost:{tokens}` (plus `money/plants`) ; nom du résultat masqué tant que ni plan ni plante découverte (règle existante) ; (4) `public/js` : `icons.js` (✿ + sprite), `blueprints.js` (mini-grille 5x5, coût en jetons, légende pour 12 cases, l'affichage de grille existant doit supporter 5x5 : vérifier), i18n ; (5) nouvelle plante dans jardinier/stocks/vente/graines : tout est piloté par le catalogue, vérifier par grep tout tableau d'ids codé en dur (`golden_orchid`) dans `public/js`.

### XII.9 Équilibrage et simulateur
La progression jusqu'à `golden_orchid` NE BOUGE PAS : aucun coût, probabilité ni durée existants modifié ; le marché s'ouvre après la découverte (jalon mesuré à la découverte) ; zéro tirage RNG marché fermé. Test de non-régression : `sim_progression` médiane orchid dans [150,180] min (166 / 180 SIMGARDENER=1 en v10), identique à la v10.
**Cible lotus** : découverte médiane 240-300 min (visée 270), garde-fou [210, 330]. Décomposition visée : orchid ~170 ; marché ouvert +3 ; plan lotus (500 jetons) ~ +85-100 min ; agencement 5x5 + chance 5 %/min (orchids mûrs 8 min : ~34 % de réussite par cycle, 3 cycles attendus) ~ +15-30 min.
**Mesure** (qa, `tests/sim_progression.php`, `SIMLOTUS=1`, par défaut le sim s'arrête à orchid comme avant) : après l'orchid, le bot paie `open_market` (5 orchids), livre chaque client dès que le stock suffit (en gardant ses productions), achète dans l'ordre frequency 1-2, deals 1-3, attraction 1, puis le plan lotus dès 500 jetons, construit le motif 5x5 (grille niv.2 déjà acquise), mesure la découverte du lotus ; 11 graines SIMOVR, médiane et min/max. Rapports : tokens/h, délai ouverture -> plan, plan -> lotus. Ajustement si hors cible, dans l'ordre : 1) `U` (table XII.6) x0,8 ou x1,25 ; 2) coût du plan 500 -> 400/700 ; 3) `chance_bp` lotus 500 -> 800 ; 4) délai de base.
**Choix économiques à signaler** : (1) ouverture du marché = 5 orchids (45 000 $ eq.) ; (2) jetons par plante `U` : rapport jeton/$ décroissant (le lotus vaut 160 jetons pour 35 000 $) ; (3) récompense recalculée à la livraison (acheter `deals` bénéficie au client déjà présent) et non stockée, contrairement à la liste de sauvegarde de la spec ; (4) clients sans expiration (aucune perte à l'absence ; la série seule en pâtit) ; (5) niveaux Mastery payés `n x base` en $ + plantes : puits de fin de jeu volontaire (ex. `golden_orchid_mutation` niv.9 = 135 000 $ + 27 orchids) ; (6) seed exclue de Mastery ; (7) réputation automatique, non achetable ; (8) Daily Special reporté ; (9) jetons non acquérables en échange d'argent.

### XII.10 StateView et non-fuite
`market` (toujours présent) selon l'état :
| situation | contenu |
|---|---|
| orchid non découverte | `{status:'locked'}` uniquement : ni coût, ni stats, ni catalogue |
| découverte, fermé | `{status:'closed', open_cost:{golden_orchid:5}, can_open:bool}` |
| ouvert | `{status:'open', tokens, next_in:int (s, serveur), customer:null ou {type, name, persona, line (texte localisé), items:[{plant, name, qty, owned}], reward, can_deliver}, stats, rep:{level, points, next_at_points}, upgrades:[...], mastery:[...]}` |
`upgrades`/`mastery` : entrée verrouillée (rep ou famille) = `{id, locked:true}` sans nom, prix ni effet. `customer.items` : seulement des plantes découvertes (par construction). Lotus : tant que non découvert, entrée `plants` sans nom/prix (règle existante), améliorations `lotus_*` absentes, carte blueprint absente avant orchid + marché ouvert ; `tokens` n'est exposé qu'ouvert. Classiques : `max_level` = `effMax`, plus `bonus_levels:int` (UI « Lv. 7 / 10 » avec marque des niveaux Mastery). Aucun champ interne (`serial`, `arrived_at` brut, `perfect`, graine RNG) n'est exposé. Test : parcourir tout le JSON d'une partie neuve et d'une partie « orchid découverte, marché fermé » : aucune chaîne `lotus`, `Lotus`, `celestial`, ni nom des plantes non découvertes.

### XII.11 Découpage UI/JS (lot C)
| fichier | rôle |
|---|---|
| `public/js/ui/market.js` (nouveau) | onglet GOLDEN MARKET : état locked/closed/open, trois parties (stand+client, stats, améliorations/Mastery), compte à rebours depuis `next_in` (le client ne décide pas : il réaffiche après un `state`), bouton DELIVER (désactivé si `can_deliver` faux, anti double clic : désactivé pendant la requête) |
| `public/js/ui/customer-svg.js` (nouveau) | personnage client via `createElementNS` (comme le jardinier) : 4 apparences (normal, riche, vip, golden) ; bulle (nom, type, phrase, items avec icône quantité demandée/possédée, récompense) |
| `public/js/ui/menu.js` (modif) | ajoute l'onglet à droite d'OPTIONS (ordre : ... UPGRADES, BLUEPRINTS, OPTIONS, GOLDEN MARKET) ; verrouillé si `status:'locked'` |
| `public/js/ui/shop.js` (modif) | `max_level` effectif + marque `bonus_levels` |
| `public/js/ui/blueprints.js`, `icons.js`, `format.js` | XII.8 ; format jetons |
| `public/js/i18n/en.js`, `fr.js` | libellés UI, noms d'améliorations ne sont PAS ici (catalogue) ; parité testée |
| `public/css/` | stand (bois, kraft, dorures) via `data-theme` existant ; mobile : pas de débordement du carnet (wrap, `min-width:0`) |
Contraintes : textContent uniquement, aucun style inline (classes), localStorage en try/catch, aucune horloge client décisive.

### XII.12 Lots d'implémentation (dev)
| lot | contenu | fichiers |
|---|---|---|
| A serveur + économie | VERSION 9, `tokens`/`market` (GameState, fromArray migration/validation), `Engine` : étape marché dans le tick, `openMarket`, `deliver`, `buyMarketUpgrade`, réputation/série/perfect ; `Rules` : formules XII.6, `effectiveMaxLevel` (Mastery), validation catalogue marché ; `market.php`, `customers.php` ; `ApiRequest`, `api.php`, StateView (market, erreurs, non-fuite) | `src/Game/*`, `src/config/market.php`, `src/config/customers.php`, `src/Http/ApiRequest.php`, `public/api.php`, `src/View/StateView.php` |
| B Lotus + Mastery | plante + recette + 4 améliorations, blueprint jetons (`validateCatalog` cells<=16, `buyBlueprint`, vue), `mastery_*` branchés sur `effectiveMaxLevel` et `max_bp` ; dépend de A | `src/config/{plants,mutations,upgrades}.php`, `Rules.php`, `Engine.php`, `StateView.php` |
| C UI | XII.11 ; dépend de A (contrat de vue) ; B pour la carte lotus | `public/js/**`, `public/css/**` |
Ordre : A puis B, C en parallèle de B dès que la vue de A est figée.

### XII.13 Plan de tests (qa, étendre les fichiers existants ; compteurs en comptant, non supposés)
| zone | cas |
|---|---|
| Clients | génération déterministe (RNG fixe), un seul client après 10 h d'absence, client conservé, 4 types et conditions rep/contracts, plante non découverte jamais demandée, fermé = zéro tirage RNG, deliver : succès, stock insuffisant (rien ne change hors tick), double livraison (`no_customer`), perfect, série (paliers 3/5/10, reset >30 min) |
| Jetons | gain, dépense, `insufficient_tokens`, jamais négatif, plafond, aller-retour JDM7 |
| Améliorations | achat, MAX, `locked` (rep), délai et plancher 300, récompense = formule XII.6 (table de cas), Mastery : niveaux bonus, plancher de croissance > 0, `max_bp` plafond 3000, seed non affectée, import sans remboursement |
| Lotus | plan (verrou orchid+marché, achat jetons, `blueprint_owned`), grille 3x3/4x4 refusée (aucun motif), 5x5 conforme muté, motif incomplet (1 case manquante), case non mûre, centre non central impossible, maturité/récolte/graines/vente, 4 améliorations (verrou tant que non découvert) |
| Compat | `validateCatalog` (cells<=16, blueprint tokens, rejet des formes invalides), sauvegarde v8 -> v9, sauvegardes v1..8 de `tests/fixtures`, jardinier, deux jardins, hors ligne, parité EN/FR (messages, catalogue, i18n JS), non-fuite XII.10, CSP/innerHTML grep, HTTP : CSRF et schémas stricts des 3 actions |
| Sim | extension `SIMLOTUS` XII.9 ; non-régression orchid [150,180] min |

---

# Architecture v10 - delta (PRIME sur v9 pour les valeurs listées ; le reste inchangé)

## XI. Spécification v10 : fanaison globale + diversification des niveaux max (FIGÉ, voir XI.6)
SCHÉMA FIGÉ v10
Attribution : dev = `src/` (Rules, Engine, GameState, StateView, config), `public/js/` (format.js, i18n). qa = `tests/` (compteurs, invariants, sim). architect = `docs/`.

### XI.1 Nouvel effet `wilt_time_pct` (global, sans cible ni limite)
- `Rules::EFFECT_TARGET['wilt_time_pct'] = null`, `EFFECT_LIMIT[...] = null`. `validateCatalog` : effet `['type'=>'wilt_time_pct','per_level'=>50]`, per_level int 1..100, aucune clé `plant`/`recipe`, une seule amélioration de ce type.
- Fonction pure `Rules::wiltSeconds(cat, state, plantId): int` = `round(wilt_seconds * (100 + 50*niveau) / 100)` (x1,5 / x2 / x2,5 / x3 ; "+200 %" = durée triple). Seule source de vérité : `newCell` (`wilt_at = ready_at + wiltSeconds`) et le clamp de `GameState::fromArray` (ligne ~237 : borne haute = `ready_at + wiltSeconds` du niveau importé, sinon une sauvegarde valide serait rognée).
- Plantes existantes : au succès de `buy_upgrade` sur cette amélioration, après le tick, chaque case NON fanée (`now < wilt_at`) de tous les jardins reçoit `wilt_at = ready_at + wiltSeconds(nouveau niveau)`. Une case déjà fanée reste fanée (jamais ressuscitée). Échec d'achat : rien ne change hors tick.
- State API : `wilt_seconds` exposé par plante = valeur EFFECTIVE (`wiltSeconds`), toujours `null` pour une plante non découverte (inchangé). `wilt_at` des cases reste la valeur stockée. Aucune migration : amélioration absente => niveau 0 => comportement actuel. `GameState::VERSION` inchangé (8, GameState.php:8).
- Affichage : `format.js` formate l'effet en `+{n} %` (même rendu que `sell_price_pct`, valeur = per_level x niveau) ; description "Increases the time before plants wither" / "Augmente le délai avant que les plantes ne fanent".

### XI.2 Nouvelle amélioration `wilt_time`
`name` EN/FR : « Everlasting Soil / Terreau durable » ; `max_level` 4 ; per_level 50 ; `requires` : `discovered lucky_clover` ; `level_requires` : niv.3 `discovered sunflower`, niv.4 `discovered moon_lily`. `level_costs` : 1 = 300 $ + 4 lucky_clover ; 2 = 1200 $ + 8 lucky_clover ; 3 = 4000 $ + 4 sunflower ; 4 = 15000 $ + 4 moon_lily. Le simulateur ne l'achète pas (aucun impact sur les jalons ; la fanaison est sans effet sur un joueur actif toutes les 30 s).

### XI.3 Niveaux max diversifiés (valeur par niveau x max ; coût niv.n = n x base)
| id | max x per_level (avant) | base (avant -> après) | limite / invariant |
|---|---|---|---|
| clover_speed | 3 x 10 (5) | inchangée | min_grow 30 |
| clover_price | 4 x 10 (5) | inchangée | - |
| lucky_speed | 5 x 10 (5) | inchangée | - |
| lucky_price | 6 x 10 (5) | 50 + 2 -> 25 $ + 1 lucky | - |
| lucky_seed | 5 x 10 (5) | inchangée | 50 + 50 = 100 |
| lucky_mutation | 5 x 100 (5) | inchangée | max_bp 1200 |
| sunflower_speed | 5 x 10 (5) | inchangée | min_grow 100 |
| sunflower_price | 8 x 10 (5) | 300 + 4 -> 120 $ + 1 sunflower | - |
| sunflower_seed | 3 x 10 (5) | inchangée | 75 + 30 >= 100 |
| sunflower_mutation | 4 x 100 (5) | inchangée | max_bp 1600 |
| moon_lily_speed | 3 x 15 (5) | inchangée | min_grow 150 |
| moon_lily_price | 10 x 10 (5) | 2500 + 4 -> 900 $ + 1 moon_lily | - |
| moon_lily_seed | 2 x 15 (5) | inchangée | 75 + 30 >= 100 |
| moon_lily_mutation | 6 x 100 (5) | 4000 + 3 -> 3000 $ + 3 | max_bp 2100 |
| golden_orchid_speed | 10 x 5 (5) | 6000 + 2 -> 1200 $ + 1 golden_orchid | min_grow 240 |
| golden_orchid_price | 5 x 20 (5) | inchangée | - |
| golden_orchid_seed | 5 x 5 (5) | inchangée | 75 + 25 = 100 |
| golden_orchid_mutation | 8 x 100 (5) | 25000 + 3 -> 15000 $ + 3 | max_bp 2300 |
| grid_size 2, second_garden 1, gardener 3 | inchangés | inchangés | - |
| wilt_time (nouveau) | 4 x 50 | XI.2 | - |
Invariants révisés : `*_mutation.max_bp = chance_bp + max_level x per_level` (remplace "+500") ; `*_seed` : `seed_chance + max_level x per_level >= 100` ; `*_speed` : `max_level x per_level <= 50` et min_grow < grow (inchangé). Les prérequis `speed >= 2` des `*_price` restent valides (max_level >= 3). Les bases à coût de plantes réduites évitent l'explosion quadratique (somme n = N(N+1)/2).
Total : `upgrades.php` passe de 21 à 22 entrées (qa : mettre à jour les compteurs ; compter, ne pas supposer).

### XI.4 Résultats simulateur (SIMOVR, 11 graines, médianes en min)
| scénario | lucky | sunflower | moon_lily | golden_orchid (cible 150-180) |
|---|---|---|---|---|
| actuel | 13 | 47 | 101 | 171 |
| proposé XI.3 (final) | 13 | 50 | 100 | 166 (sans jardinier) |
| actuel, SIMGARDENER=1 | 13 | 47 | 93 | 179 |
| proposé, SIMGARDENER=1 | 13 | 50 | 91 | 180 (limite ; mesuré après objection qa 8) |
Sunflower +3 min : hors tolérance de l'ancien jalon 40 (+-20 %) mais déjà hors avant (47) ; le critère retenu est le jalon golden_orchid dans [150,180] min. Le simulateur n'achète pas les `*_mutation` : leur diversification est neutre pour la mesure. Si qa mesure > 180 avec les valeurs finales, ajuster d'abord `golden_orchid_speed` base (1200 -> 1000) puis `moon_lily_price` base (900 -> 750).

### XI.5 Tests, i18n, migration (qa/dev)
Tests : `validateCatalog` (wilt_time_pct, invariants XI.3), `wiltSeconds` niveaux 0-4, plantation avec niveau, achat étend `wilt_at` des cases vivantes et ignore les fanées, import clamp, achat échoué = seul le tick, `wilt_seconds` null si plante non découverte, parité EN/FR (noms/descriptions de `wilt_time`), pas d'exposition (nom/prix) de `wilt_time` tant que verrouillée. Migration : aucune ; un niveau supérieur au max_level réduit (ex. save avec `sunflower_seed` 5) est clampé au nouveau max par `fromArray` (dev : vérifier le clamp existant ; les niveaux perdus ne sont pas remboursés).

### XI.6 Amendements après objections qa (PRIMENT sur XI.1-XI.5)
1. VERSION = 8 : aucun bump. Les valeurs du tableau XI.3 ne changent pas, sauf `lucky_price` base 25 $ + 1 (final, simulateur 11 graines : orchid 166 min, 180 avec SIMGARDENER=1).
2. `validateCatalog` : `wilt_time_pct` unique, sans `plant`/`recipe`, per_level int 1..100, `max_level x per_level <= 300` ; tests de rejet (doublon, cible présente, produit > 300). Invariant `max_bp = chance_bp + max_level x per_level` (tests/v9.php:206) ; compteurs 21 -> 22 (v7, v9).
3. Clamp d'import (GameState.php:~237) : borne haute = `ready_at + Rules::wiltSeconds` calculée avec les niveaux d'amélioration DÉJÀ chargés (parser `upgrades` avant les jardins) ; test JDM7 niveau 4. `wiltSeconds` >= 1 et `wilt_at > ready_at` (arrondi int vérifié).
4. Achat de `wilt_time` : tick, puis pour TOUS les jardins, case vivante (`now < wilt_at`) : `wilt_at = ready_at + wiltSeconds(nouveau niveau)` ; case `now >= wilt_at` laissée strictement identique (test d'égalité exacte). Le jardinier replante via `newCell`, donc au bon niveau.
5. Migration `fromArray` (niveaux au-dessus du nouveau `max_level`) : pour chaque amélioration connue, `lvl > max_level` => niveau = `max_level` ET remboursement de la somme des coûts des niveaux `max_level+1..lvl` (`Rules::upgradeCost`, donc `level_costs` pris en compte) : argent ajouté (plafonné au maximum d'argent existant), plantes ajoutées au stock plafonné à `Rules::MAX_COUNT`. Appliqué à tout chargement (sauvegarde et import JDM7), idempotent (après clamp, plus de remboursement). Ids d'amélioration inconnus : ignorés comme avant. Niveaux au-dessus du max mais `lvl` non entier/négatif : réparation existante.
6. Pas de fuite : `wilt_time` verrouillée absente du state (ni nom, ni prix, ni valeurs), test sur tout le JSON.
7. Ordre de remboursement : appliqué après lecture des niveaux et avant le calcul de `gridSize`/jardins dérivés.

---

# Architecture v9 - delta (PRIME sur v8 et tout l'historique ci-dessous)

> Seul le delta v9 est écrit ici. Tout ce qui n'est pas mentionné reste comme en v8. Le marqueur de gel, s'il existe, est la dernière ligne de la section X.

## X. Spécification v9

### X.1 Résumé
1. Shop : barre = 2 boutons `Show Maxed` / `Hide Maxed` (Show All, Collapse All et indicateur « n hidden » supprimés).
2. 3 nouvelles plantes (5 au total) ; motifs de mutation déclaratifs `kind: offsets`.
3. Multi-jardins : amélioration `second_garden`. Taille de grille : amélioration `grid_size` (3 -> 4 -> 5), commune à tous les jardins.
4. Onglet Blueprints : achat des plans (`buy_blueprint`).
5. Équilibrage cible : 5e plante vers 2 h 30 (X.9).
Attribution : dev = `src/`, `public/` (dont `src/config/*`, nouveau `public/js/ui/blueprints.js`, CSS). qa = `tests/` (dont `tests/sim_v9.php`, simulateur). architect = `docs/` et seul juge des retouches de valeurs d'équilibrage après simulation (dev applique mes valeurs).

### X.2 Modèle des motifs (`config/mutations.php`)
Recette = `result`, `chance_bp`, `pattern`, `blueprint`. Deux kinds valides : `sandwich` (inchangé, `clover_sandwich` NE CHANGE PAS) et `offsets` :
`pattern: ['kind'=>'offsets','mature'=>true,'rotations'=>1|2|4,'cells'=>[['dr'=>int,'dc'=>int,'plant'=>id|list<id>], ...]]`
- Offsets relatifs à la case VIDE cible (dr = lignes, dc = colonnes, (0,0) interdit). `plant` en liste = au choix parmi (mélange). Aucune case absolue.
- Rotations : 1 = telle quelle ; 2 = + rotation 180 ; 4 = + 90/180/270 (rotation 90 : (dr,dc) -> (dc,-dr)). Le motif correspond si UNE variante correspond en entier.
- Correspondance : cible vide ; chaque case décalée est DANS la grille, occupée, plante autorisée, et si `mature` : `ready_at <= t < wilt_at`. Aucune case hors grille ne correspond (un motif large ne se déclenche donc qu'avec la grille assez grande).
- `min_grid` DÉRIVÉ (jamais saisi) = plus grande boîte englobante (cible + cases) des variantes. Validation `validateCatalog` : 1..8 cases, |dr|,|dc| <= 4, offsets distincts, plantes existantes ET d'indice catalogue strictement inférieur à `result`, `rotations` dans {1,2,4}, `min_grid` <= 5, `chance_bp` int 1..10000, `result` unique par recette.
- `blueprint` : `['money'=>int>=1,'plants'=>[prev=>int>=1]]`, `prev` = plante précédant EXACTEMENT `result` dans l'ordre du catalogue (une seule clé). Obligatoire pour toutes les recettes, `clover_sandwich` comprise (voir X.5).
- Tick : par pas k, jardins en ordre croissant, dans un jardin cases croissantes puis recettes dans l'ordre du catalogue ; UN `rng(1,10000)` par (case encore vide, recette correspondante) ; instantané (snapshot) par jardin et par pas. Un jardin unique donne exactement la suite de tirages de v8. Découverte : `discovered[result]` global. Mutation NON conditionnée à l'achat du plan (le plan ne donne que l'information).

### X.3 Multi-jardins, taille de grille, état
- `GameState::VERSION` = 6. Champs : `gridSize` (dérivé : `3 + niveau(grid_size)`, jamais saisi par le client) ; `cells` remplacé par `gardens` : `list<list<cell|null>>`, longueur = `1 + niveau(second_garden)` (1 ou 2), chaque liste de `gridSize^2` ; `mut_last` unique (partagé) ; `blueprints` : `list<string>` d'ids de recettes possédées.
- Persisté (toArray) : `v:6, money, seeds, plants, discovered, upgrades, grid_size, gardens, blueprints, mut_last`.
- Migration `fromArray` : v4/v5 acceptés comme avant (`cells` -> `gardens[0]`), v6 natif. Une sauvegarde < v6 reçoit `blueprints = ['clover_sandwich']` (acquis gratuitement : elle connaissait déjà le motif). Import JDM7 : préfixe INCHANGÉ, corps v4/v5/v6 acceptés, mêmes réparations/clamps qu'avant ; `grid_size` brut hors [3,5] clampé ; la taille effective est dérivée du niveau d'amélioration ; si la taille brute diffère, les cases sont re-mappées (X.4). `gardens` mal formé : garde le nombre dérivé de jardins, jardins vides. `blueprints` : ids inconnus ignorés, doublons supprimés.
- State API : ajoute `gardens` (`[{"cells":[...]}]`, même forme de cellule qu'avant), `grid_size` (int) et `blueprints` (X.5) ; `grid` RESTE comme alias de `gardens[0]` (`{size, cells}`) pour la compatibilité des tests existants.
- Adressage : `plant`, `harvest`, `remove` acceptent la clé OPTIONNELLE `garden` (int >= 0, défaut 0). `ApiRequest::SCHEMAS` : clés exactes OU clés + `garden` (toute autre clé => `400 bad_request`). Erreur nouvelle `409 garden_out_of_range` (garden < 0 ou >= nombre de jardins) ; ordre des contrôles : jardin, puis case (`cell_out_of_range`), puis règles existantes.

### X.4 Améliorations structurelles (types d'effet nouveaux)
`validateCatalog` accepte deux effets SANS cible ni limite : `['type'=>'grid_size','per_level'=>1]` (max_level DOIT être 2) et `['type'=>'extra_garden','per_level'=>1]` (max_level 1). Coût = formule existante n x coût de base.
- `grid_size` (niv. 1 : 4x4 ; niv. 2 : 5x5). Au succès : tick, puis chaque jardin est re-mappé par (ligne,colonne) vers la nouvelle taille (ancre en haut à gauche : `idx' = r*newSize + c`) ; les plantations, `origin` et timings sont conservés ; les nouvelles cases sont vides ; `mut_last` inchangé.
- `second_garden` : crée un second jardin vide de `gridSize^2` cases. Les deux jardins sont indépendants (plantations, fanaison, mutations) et partagent argent, stocks, découvertes, améliorations.
- Ces deux améliorations sont de vraies entrées de `upgrades.php` : mêmes erreurs (`locked`, `max_level`, `insufficient_funds`, `insufficient_plants`) et même visibilité (verrouillées = absentes).

### X.5 Blueprints : API et visibilité
`buy_blueprint` : schéma `['recipe'=>'id']` exact (clé en trop ou absente => `400 bad_request`). `Engine::buyBlueprint(GameState,$cat,$now,string $recipeId,?callable $rng)` : tick d'abord, puis, PREMIER ÉCHEC GAGNE, tous `409` :
1. `unknown_recipe` : id absent du catalogue.
2. `blueprint_locked` : plante `prev` NON découverte (aucune information de coût dans l'erreur ; contrôle avant tout).
3. `blueprint_owned` : déjà possédé.
4. `insufficient_funds` : argent < coût.
5. `insufficient_plants` : stock de `prev` < quantité.
Succès : débit argent et plantes `prev`, ajout à `blueprints` ; `200 {"ok":true,"state":...}`.
State `blueprints` : liste (ordre du catalogue) des recettes dont `prev` est découverte OU déjà possédées. Une recette dont `prev` n'est pas découverte est ABSENTE (ni id, ni nombre). Chaque entrée : `recipe` (id), `result` (id plante), `owned` (bool), `result_name` (null si `result` non découverte et plan non acquis, le client affiche `???`), `cost` `{money, plants:{prev:q}}` seulement si `!owned`. Si `owned` seulement : `pattern` `{rotations, mature, cells:[{dr,dc,plants:[ids]}]}` (un `sandwich` est exposé sous forme `offsets` équivalente : cases (-1,0) et (1,0) avec `plants:[plant]`, `rotations: 2`, `mature` de la recette ; le client ne connaît qu'un seul format), `min_grid`, `chance_bp` effectif (`mutationChanceBp`). Sans plan : jamais de `pattern`, `min_grid` ni `chance_bp`. `unknown_recipe` ne s'applique qu'aux ids du catalogue ; les ids ne sont connus du client que via cette liste.
Note : les motifs ne figurent dans AUCUNE autre partie du state (vérifier `StateView` ligne ~164 : `recipe` des effets n'expose pas le motif).

### X.6 Catalogue (valeurs de départ ; X.9 les ajuste)
**plants.php** (toutes `seed_free:false`, `start_discovered:false`, `seed_chance:50`, `seed_price > sell_price`) :
| id | EN / FR | grow s | wilt s | sell | seed_price |
|---|---|---|---|---|---|
| clover | inchangé | 60 | 600 | 5 | - |
| lucky_clover | inchangé | 180 | 600 | 40 | 50 |
| sunflower | Sunflower / Tournesol | 300 | 480 | 250 | 400 |
| moon_lily | Moon Lily / Lys lunaire | 600 | 420 | 1200 | 2000 |
| golden_orchid | Golden Orchid / Orchidée dorée | 1200 | 360 | 6000 | 9000 |
**mutations.php** (`chance_bp` ; `blueprint`) :
- `clover_sandwich` : inchangé ; 500 ; plan 25 $ + 15 clover.
- `sunflower_cross` -> sunflower ; 400 ; kind offsets, rotations 2 : (-1,0) lucky_clover, (1,0) lucky_clover, (0,-1) clover, (0,1) clover ; min_grid 3 ; plan 1500 $ + 25 lucky_clover.
- `moon_lily_line` -> moon_lily ; 300 ; rotations 4 : (0,1) sunflower, (0,2) [clover, lucky_clover], (0,3) sunflower ; min_grid 4 ; plan 12000 $ + 20 sunflower.
- `golden_orchid_corners` -> golden_orchid ; 200 ; rotations 4 : (0,4) moon_lily, (4,0) moon_lily, (4,4) moon_lily, (2,2) sunflower, (0,2) [clover, lucky_clover], (2,0) [clover, lucky_clover] ; min_grid 5 ; plan 60000 $ + 20 moon_lily.
**upgrades.php** (coût niveau n = n x base ; `max_level` 5 sauf mention ; toutes `requires` incluent `discovered <plante>`) :
| id | effet | base (argent + plantes) | requires en plus | limite |
|---|---|---|---|---|
| `sunflower_speed` | grow -10 %/niv | 120 + 2 sunflower | - | min_grow 150 |
| `sunflower_price` | sell +10 %/niv | 300 + 4 sunflower | speed >= 2 | - |
| `sunflower_mutation` | recette sunflower_cross +100 bp | 500 + 3 sunflower | - | max_bp 900 |
| `sunflower_seed` | graine +10 %/niv | 400 + 2 sunflower | - | max_pct 100 |
| `moon_lily_speed` | -10 % | 1000 + 2 moon_lily | - | min_grow 300 |
| `moon_lily_price` | +10 % | 2500 + 4 moon_lily | speed >= 2 | - |
| `moon_lily_mutation` | moon_lily_line +100 bp | 4000 + 3 moon_lily | - | max_bp 800 |
| `moon_lily_seed` | +10 % | 3000 + 2 moon_lily | - | max_pct 100 |
| `golden_orchid_speed` | -10 % | 6000 + 2 golden_orchid | - | min_grow 600 |
| `golden_orchid_price` | +10 % | 15000 + 4 golden_orchid | speed >= 2 | - |
| `golden_orchid_mutation` | golden_orchid_corners +100 bp | 25000 + 3 golden_orchid | - | max_bp 700 |
| `golden_orchid_seed` | +10 % | 18000 + 2 golden_orchid | - | max_pct 100 |
| `grid_size` | grid_size, max_level 2 | 5000 + 10 sunflower (niv.2 : 10000 + 20) | discovered sunflower | - |
| `second_garden` | extra_garden, max_level 1 | 8000 + 15 sunflower | discovered sunflower | - |
Invariant testable : chaque `*_seed` : `seed_chance 50 + 5 x 10 >= 100`. Les `*_mutation` : `max_bp = chance_bp + 500`. `lucky_*` inchangées. Noms/descriptions EN/FR pour chacune (gabarit des upgrades lucky : « Sunflower Fertilizer / Engrais du tournesol », « Sunflower Price / Prix du tournesol », « Sunflower Mutation Chance / Chance de mutation du tournesol », « Sunflower Seed Chance / Chance de graine du tournesol » ; idem Moon Lily / Lys lunaire (« du lys lunaire »), Golden Orchid / Orchidée dorée (« de l'orchidée dorée »)) ; `grid_size` : « Garden Size / Taille du jardin » (« Expands every garden to 4x4, then 5x5 » / « Agrandit chaque jardin en 4x4, puis 5x5 ») ; `second_garden` : « Second Garden / Second jardin » (« Unlocks a second, independent garden » / « Débloque un second jardin indépendant »).

### X.7 UI
- Shop : barre `.viewbar` = deux boutons `button.btn` « Show Maxed » / « Hide Maxed » ; chacun `aria-pressed` ("true"/"false" chaînes), exactement un à true ; clic = `hide_maxed` (préférence `jdm.view.v1`, try/catch, défaut false = Show). En Hide : toute amélioration maximale a `hidden` (aucun indicateur ni compteur) ; un groupe dont toutes les cartes sont cachées a `hidden`. Supprimer Collapse All, Show All, `hiddenCount`, `.hidden-note`. Les sections repliables restent individuelles (dev décide du sort de `collapse.js`).
- Garden : sélecteur de jardin (`role="tablist"` ou boutons `aria-pressed`) visible seulement si 2 jardins ; mémorise le jardin actif côté client uniquement ; actions envoyées avec `garden` si > 0. Grille rendue avec `grid_size` (4x4, 5x5 sans débordement à 320 px).
- Onglet « Blueprints / Plans » (nouvel onglet, `ui/blueprints.js`) : liste des plans ; plan non acquis : nom (ou `???`), coût (argent + plante `prev`), bouton Acheter `disabled` si fonds/stock insuffisants ; plan acquis : mini-grille du motif (boîte englobante, cible marquée, plantes par nom), `min_grid`, orientation, chance effective. Aucun innerHTML ; état vide : « No plans available yet. ».

### X.8 Chaînes
**Serveur** (32 messages) :
| code | EN | FR |
|---|---|---|
| `garden_out_of_range` | This garden does not exist. | Ce jardin n'existe pas. |
| `unknown_recipe` | Unknown plan. | Plan inconnu. |
| `blueprint_locked` | This plan is not available yet. | Ce plan n'est pas encore disponible. |
| `blueprint_owned` | You already own this plan. | Vous possédez déjà ce plan. |
**Client** (FR : espace insécable avant `:` `%` `$`) :
| clé | EN | FR |
|---|---|---|
| `showMaxed` | Show Maxed | Afficher les maximisées |
| `hideMaxed` | Hide Maxed | Masquer les maximisées |
| `tabBlueprints` | Blueprints | Plans |
| `gardenN(n)` | Garden {n} | Jardin {n} |
| `gardenSelectLabel` | Garden | Jardin |
| `bpBuy` | Buy plan | Acheter le plan |
| `bpBuyAria(name,cost)` | Buy the {name} plan | Acheter le plan de {name} |
| `bpOwned` | Owned | Acquis |
| `bpUnknown` | ??? | ??? |
| `bpBought(name)` | Plan bought: {name} | Plan acheté : {name} |
| `bpMinGrid(n)` | Needs a {n}x{n} grid | Nécessite une grille {n}x{n} |
| `bpChance(pct)` | Mutation chance: {pct}% per minute | Chance de mutation : {pct} % par minute |
| `bpRot1` / `bpRot2` / `bpRot4` | Fixed orientation / Can be flipped 180° / Can be rotated | Orientation fixe / Peut être retourné de 180° / Peut être pivoté |
| `bpTarget` | Target | Cible |
| `bpEmpty` | No plans available yet. | Aucun plan disponible pour l'instant. |
Supprimés : `showAll`, `collapseAll`, `hiddenCount`. Parité EN/FR des clés et arités testée ; `bpUnknown` est dans la liste blanche des identiques.

### X.9 Équilibrage et jalons
Jalons visés (médiane de 11 graines RNG, tolérance +-20 %) : découverte lucky_clover 12 min [9,6-14,4] ; sunflower 40 min [32-48] ; moon_lily 90 min [72-108] ; golden_orchid 150 min [120-180]. Jalons secondaires (informatifs) : plan sunflower acheté 25-35 min, grid_size niv.1 55-70 min, second_garden 95-115 min, grid_size niv.2 115-135 min.
Simulateur (`tests/sim_v9.php`, qa, déterministe) : appelle le vrai `Engine` avec `now` injecté et RNG LCG semé ; pas de 30 s ; le joueur agit à chaque pas (récolte, vend le surplus en gardant le stock nécessaire aux plans, achats, replante). Priorité d'achat : plan de la prochaine plante > amélioration de mutation de la prochaine recette > speed > seed > price des plantes actuelles > grid_size > second_garden. Il place les plantes selon le motif visé sur la grille disponible (disposition codée en dur dans le simulateur, jamais dans le moteur), laisse les cases cibles vides. Il affiche une ligne par jalon (min et graine). Hors tolérance : qa envoie l'écart ; moi seul retouche X.6 (ordre : `chance_bp`, coûts de plans, `sell`, coûts des améliorations de grille), puis dev applique et qa relance. Maximum 3 itérations ; ensuite le jalon réel est documenté ici.

### X.10 Cas limites
- Grille 3x3 : `moon_lily_line` / `golden_orchid_corners` ne correspondent jamais (cases hors grille) ; aucune erreur.
- Upgrade grille avec cases occupées : tout est conservé (X.4). Achat avec second jardin : les deux jardins sont re-mappés.
- `garden` = 1 sans `second_garden` => `409 garden_out_of_range` ; `garden` négatif ou non entier => `400`.
- Reset : 1 jardin 3x3, `blueprints` vide, préférences client inchangées.
- Plan visible mais plante `result` non découverte : nom `???`, pattern absent tant que non acquis.
- Plan acheté sur une sauvegarde importée dont `prev` n'est plus découverte : reste acquis ; son entrée reste listée (`owned`).
- Deux mutations ciblant la même case dans un pas : première (ordre X.2) gagne, la case n'est plus vide.
- Aucune valeur de motif ne dépend de la taille de grille ; `min_grid` est calculé.

### X.11 Tests attendus (qa)
Motifs : rotations 1/2/4, mélanges (liste), mature/fanée, bords de grille, déterminisme avec RNG injecté, équivalence v8 (suite de tirages à 1 jardin identique), `validateCatalog` (chaque règle X.2/X.4/X.6 invariants). Multi-jardin : indépendance, tick sur 2 jardins, re-mappage grille, `garden_out_of_range`, schéma `garden` optionnel. Blueprints : 5 erreurs dans l'ORDRE, absence de pattern/min_grid/chance sans plan, absence des recettes dont `prev` non découverte (aussi dans tout JSON du state). Migration : v4/v5/JDM7 -> v6, `blueprints=['clover_sandwich']`. JS : barre Show/Hide, aria-pressed, aucune trace de « hidden », parité EN/FR (32 messages), sélecteur de jardin, onglet plans, pas d'innerHTML. Simulateur X.9.


### X.12 Amendements après objections qa (PRIMENT sur X.3, X.5, X.9)
- **Id opaque** : le state et `buy_blueprint` utilisent `recipe` = `"bp" . (rang_catalogue_1_based)` (`bp1` = clover_sandwich, `bp2`...). Le serveur résout l'ordinal vers l'id interne ; tout autre id (y compris les ids internes) => `409 unknown_recipe`. `result` et `result_name` sont ABSENTS (clé non émise) tant que la plante résultat n'est pas découverte et que le plan n'est pas acquis ; ensuite `result` = id de plante. Les ids internes de recette ne sortent de nulle part dans le JSON.
- **Bornes d'import** : `gardens` : seuls les N premiers éléments sont lus (N = jardins dérivés du niveau, 1 ou 2), le reste est ignoré ; chaque liste de cases n'est lue que si `count === rawSize^2` avec rawSize clampé dans [3,5], sinon jardin vide ; jamais d'itération sur une longueur non bornée (contrôle de `count` avant boucle). `blueprints` : lu jusqu'à 16 éléments.
- **Taille brute > taille dérivée** : voulu (anti-triche : la taille dépend des niveaux). Les plantations hors de la grille dérivée sont perdues sans erreur ni exception ; taille brute plus petite : cases re-mappées, nouvelles cases vides.
- **Reset** : `gridSize` redevient 3 (niveaux remis à 0). `garden` non entier (bool, float, chaîne, null) => `400`.
- **Équilibrage** : les valeurs de golden_orchid_corners (X.6) sont PROVISOIRES jusqu'aux mesures de qa.

### X.13 Retouche d'équilibrage 1 (PRIME sur X.6 pour les valeurs listées ; le reste de X.6 inchangé)
Mesures qa (médianes) : lucky 21 min, sunflower 90, lily 338, orchid jamais. Nouvelles valeurs :
- `clover_sandwich` chance_bp 500 -> 700 ; `lucky_mutation` max_bp 1000 -> 1200 (invariant max = base + 500).
- sunflower : sell 250 -> 400, seed_price 400 -> 650 ; moon_lily : sell 1200 -> 1800, seed_price 2000 -> 2800 ; golden_orchid : sell 6000 -> 9000, seed_price 9000 -> 13000, wilt 360 -> 420.
- chance_bp : sunflower_cross 400 -> 500 (max_bp 1000), moon_lily_line 300 -> 400 (max_bp 900), golden_orchid_corners 200 -> 350 (max_bp 850).
- Plans : sunflower 400 $ + 15 lucky_clover ; moon_lily 4000 $ + 10 sunflower ; golden_orchid 15000 $ + 10 moon_lily ; clover inchangé (25 $ + 15 clover).
- `grid_size` base 1500 $ + 5 sunflower (niv.2 : 3000 $ + 10) ; `second_garden` 3000 $ + 8 sunflower.
Les autres valeurs (améliorations par plante) restent. Prochaine retouche selon les mesures qa.

### X.14 Retouche d'équilibrage 2 (PRIME sur X.6 et X.13 pour les valeurs listées)
Mesures qa après X.13 : lucky 13 min, sunflower 72, moon_lily 290, orchid jamais. La règle `seed_price > sell_price` est CONSERVÉE (aucun changement de schéma) ; on joue sur la chance de graine.
- `seed_chance` de base 75 pour sunflower, moon_lily, golden_orchid (invariant 75 + 50 >= 100, plafonné à 100). lucky_clover inchangé.
- sunflower : sell 500, seed_price 700, wilt 600. moon_lily : sell 2500, seed_price 3500, wilt 540. golden_orchid : wilt 480 (sell 9000 et seed_price 13000 inchangés).
- chance_bp : sunflower_cross 800 (max_bp 1300), moon_lily_line 600 (max_bp 1100), golden_orchid_corners 500 (max_bp 1000).
- Plans : moon_lily 2500 $ + 10 sunflower ; golden_orchid 8000 $ + 10 moon_lily (sunflower et clover inchangés).
- `grid_size` base 1000 $ + 5 sunflower (niv.2 : 2000 $ + 10) ; `second_garden` inchangé (3000 $ + 8 sunflower).

### X.15 Équilibrage final (VALIDÉ, PRIME sur X.6, X.13, X.14 pour les valeurs listées)
Mesuré par qa (SIMOVR, 11 graines) : lucky 13 / sunflower 45 / moon_lily 104 / golden_orchid 170 min (cibles 12/40/90/150, tolérance +-20 % respectée).
- grow_seconds : sunflower 200, moon_lily 300, golden_orchid 480.
- seed_price : sunflower 501, moon_lily 2501, golden_orchid 9001 (`seed_price > sell_price` conservé ; sell : 500 / 2500 / 9000).
- chance_bp : sunflower_cross 1200, moon_lily_line 1500, golden_orchid_corners 1500, clover_sandwich 700. `max_bp` des upgrades `*_mutation` = chance_bp + 500 (1700, 2000, 2000 ; `lucky_mutation` 1200).
- Plans : sunflower 200 $ + 8 lucky_clover ; moon_lily 800 $ + 5 sunflower ; golden_orchid 2500 $ + 5 moon_lily.
- `grid_size` base 400 $ + 2 sunflower (niv.2 : 800 $ + 4) ; `second_garden` inchangé (3000 $ + 8 sunflower).
- Autres valeurs inchangées (X.14 : seed_chance 75, wilt 600/540/480). Les `min_grow_seconds` des `*_speed` doivent rester < grow (sunflower 100, moon_lily 150, golden_orchid 240).
SCHÉMA FIGÉ v9

---

# Architecture v8 - Jardin de mutation (incrémental de culture)

> **La section IX (v8) PRIME sur la section VIII (v7), VII (v6), VI (v5), V (v4) et les sections 1 à 11 (v3).** Statut v8 : le marqueur de gel, s'il est présent, est la dernière ligne de la section IX. Là où IX contredit VIII (liste noire `buy_seed`, `seed_price` rejeté, 80 %, tableau des thèmes, `seedItem` avec chance, 27 messages), IX gagne.

## IX. Spécification v8

### IX.1 Résumé et attribution
1. Achat unitaire de graines (`buy_seed`) pour les plantes découvertes non gratuites (aujourd'hui : `lucky_clover`).
2. Chance de graine de base 50 % ; `lucky_seed` : +10 points x 5 niveaux = 100 %.
3. Thèmes Meadow, Autumn, Ocean en variantes SOMBRES ; Night reste le plus sombre.
4. Garden : l'affichage de la chance de graine disparaît.
5. Shop : nouvelle section « Seeds » en cartes carrées ; barre d'affichage (Show All / Hide Maxed / Collapse All) ; nouvel ordre.
6. Migration : aucune ; `GameState::VERSION` reste 5, préfixe `JDM7` inchangé.
Attribution : dev = `public/` et `src/`, qa = `tests/`, architect = `docs/`. Aucun nouveau fichier imposé ; dev peut créer `public/js/ui/viewbar.js` (barre) et `public/js/viewprefs.js` (préférence) s'il le souhaite, sinon dans `shop.js`.

### IX.2 Catalogue
**`config/plants.php`** (valeurs v8) :
- `clover` : inchangé (`seed_free: true`, `seed_chance: null`, **`seed_price: null`**).
- `lucky_clover` : `seed_free: false`, **`seed_chance: 50`**, **`seed_price: 50`**, `sell_price: 40` inchangé.
Chaque plante porte désormais la clé `seed_price` (obligatoire, comme `seed_chance`).
**`config/upgrades.php`, `lucky_seed`** : `per_level: 10`, `max_level: 5`, `max_pct: 100`, `cost: ['plants' => ['lucky_clover' => 2], 'money' => 60]`. Le coût du niveau n est `n x` coût de base (formule existante) :

| niveau | chance effective | coût argent | coût trèfles à 4 feuilles |
|---|---|---|---|
| 0 | 50 % | - | - |
| 1 | 60 % | 60 | 2 |
| 2 | 70 % | 120 | 4 |
| 3 | 80 % | 180 | 6 |
| 4 | 90 % | 240 | 8 |
| 5 | 100 % | 300 | 10 |
Total 900 $ + 30 trèfles à 4 feuilles. Justification : l'amélioration vaut une graine sur deux au départ, donc plus que les niveaux v7 (4 niveaux 75/3) ; le total reste sous `lucky_mutation` (1500 $ + 45), qui est moins critique pour la boucle. `Rules::seedChancePct` est inchangée (`max(base, min(limite, 100, base + somme))`) : 50 + 5x10 = 100 exactement. **Invariant testable** : `seed_chance + max_level x per_level >= 100` et le résultat est plafonné à 100.
**Prix 50 $ (justification)** : > prix de vente de base 40 $ (aucun gain immédiat : une graine ne se revend pas, elle ne rapporte qu'après `grow_seconds` >= 90 s, une case occupée, et au plus 1 plante). Avec `lucky_price` au max (+50 %), une plante vaut 60 $ pour 50 $ de graine : gain <= 10 $ par graine achetée, borné par cases x temps ; ce n'est pas une pompe à argent (aucune boucle instantanée ni sans plafond de croissance). Les graines récupérées à la récolte (50 à 100 %) restent la source principale ; l'achat sert à amorcer ou rattraper la malchance. Assumé et documenté.

### IX.3 Validation (`Rules::validateCatalog`)
- v5 rejetait `seed_price` : règle SUPPRIMÉE et remplacée. Pour chaque plante : la clé `seed_price` DOIT exister ; `seed_free === true` <=> `seed_price === null` ; sinon `seed_price` est un `int` dans `[1, 1000000000]` ET `seed_price > sell_price` (anti-arbitrage de catalogue). Message d'erreur : `plante $id: seed_price`.
- `seed_chance` : règle inchangée (`null` ssi `seed_free`, sinon int 1..100). `seed_chance_pct` toujours interdit sur une plante `seed_free`.
- Les autres règles (upgrades, `max_pct` <= 100, etc.) sont inchangées. Tests v5 à mettre à jour par qa : « seed_price présent rejeté » devient « seed_price requis, null ssi seed_free, entier 1..1e9, > sell_price ».

### IX.4 Engine et API `buy_seed`
`ApiRequest::SCHEMAS['buy_seed'] = ['plant' => 'id']` : achat STRICTEMENT unitaire ; clés EXACTES, donc `qty` (ou toute clé en plus, ou `plant` manquant/non-id) => `400 bad_request`. `Engine::buySeed(GameState $s, array $cat, float $now, string $plantId, ?callable $rng = null): ActionResult` : `tick` d'abord (comme toute action, sans RNG consommé par l'achat), puis contrôles, PREMIER ÉCHEC GAGNE (tous `409`, `{"ok":false,"error":code,"message":<localisé>,"state":State}` (état tické inclus, comme les autres erreurs de règles ; aucune écriture)) :
1. `unknown_plant` : id absent du catalogue.
2. `not_discovered` : plante non découverte (aucun prix, nom ni autre information dans l'erreur ; contrôle placé AVANT `seed_free` et AVANT les fonds pour ne jamais révéler le prix ou la gratuité d'une plante cachée). Les ids sont déjà visibles dans `plants_catalog` (`???`), l'existence d'un id n'est pas un secret.
3. `not_for_sale` (NOUVEAU code) : plante `seed_free` (la graine est gratuite, non achetable).
4. `inventory_full` : `seeds[id] >= Rules::MAX_COUNT` (AVANT le débit : jamais d'argent prélevé sans graine).
5. `insufficient_funds` : `money < seed_price`.
Succès : `money -= seed_price`, `seeds[id] += 1` ; `200 {"ok":true,"state":State}` (sans `seed_gained`). Pas de CSRF/Content-Type particuliers (ordre POST inchangé : méthode, CSRF, type, taille, JSON/schéma, règles). Précision (qa) : comme toute action, api.php sauvegarde l'état tické même sur erreur de règle ; l'achat lui-même n'est appliqué qu'en cas de succès (aucun débit ni graine sur échec). Remarque : en cas de clé JSON dupliquée, la dernière gagne (comportement de json_decode).

### IX.5 State (`StateView::build`)
`plants_catalog[id]` :
- plante DÉCOUVERTE : ajoute `seed_price` (`int` si `!seed_free`, `null` si `seed_free`).
- plante NON découverte : AUCUNE clé `seed_price` (absente, pas `null`) ; `seed_free` reste exposé comme en v7 (déjà le cas).
- `seed_chance` et `seed_chance_effective` restent dans le state (la chance reste visible dans la ligne de l'amélioration `lucky_seed`), mais le Garden ne les affiche plus.
Ajoute `max_count` au niveau racine du state (`Rules::MAX_COUNT`, entier) pour que l'UI désactive « Buy » quand le stock est au plafond (le serveur reste juge).
Graine achetable côté UI = `discovered === true && seed_free === false && typeof seed_price === 'number'`. Stock = `s.seeds[id] ?? 0`. Aucune plante verrouillée ou non découverte n'est exposée ; les améliorations verrouillées restent absentes (règle v6).

### IX.6 Migration et sauvegarde
- `GameState::VERSION` RESTE 5 : la FORME de l'état persistant ne change pas (pas de nouveau champ ; `seeds` existait). Un bump de version ne ferait que forcer une migration vide. La partie de l'utilisateur est donc conservée telle quelle (session et import).
- Format `JDM7.` inchangé, aucun `JDM8` : le préfixe versionne le format de chaîne, qui ne change pas. Les codes JDM7 exportés avant v8 restent importables et les exports v8 sont identiques en forme.
- **lucky_seed** : le NIVEAU acheté est conservé (aucun remboursement ni rééquilibrage automatique), la chance est recalculée par la formule v8 : niveau 0 : 80 % -> 50 % ; niveau 1 : 85 -> 60 ; 2 : 90 -> 70 ; 3 : 95 -> 80 ; 4 (ancien max, ex. 100 %) : -> 90 %. Le niveau 5 devient achetable (300 $ + 10 trèfles à 4 feuilles) pour retrouver 100 %. Aucune valeur ne dépasse 100 ni n'est clampée en dessous du max_level (5 >= 4). Un niveau persistant > 5 serait clampé à 5 par `fromArray`. La baisse de chance est un effet voulu de la demande (50 % de base) ; la compensation est l'achat de graines.
- Les préférences client nouvelles (`jdm.view.v1`) sont indépendantes de la partie.

### IX.7 Thèmes (sombres)
Tous les thèmes sont `color-scheme: dark`. Meadow reste le thème PAR DÉFAUT (`:root`, `data-theme="meadow"` côté `shell.php` ; les tests de défaut ne changent pas). Night reste le plus sombre (`--bg` L=0.0079, contre 0.0127-0.0145 pour les trois autres) et distinct par sa teinte bleu ardoise ; les autres sont teintés vert forêt, brun chaud, bleu-vert profond. Fonds (`--bg-image`) : inchangés (mêmes dégradés sur `--bg/--bg2/--bg3`, donc contraste valable).

| jeton | meadow | night (inchangé) | autumn | ocean |
|---|---|---|---|---|
| `--bg` | `#16231a` | `#11161f` | `#2a1a10` | `#0b2230` |
| `--bg2` | `#203a27` | `#1b2740` | `#3d2414` | `#10364c` |
| `--bg3` | `#101b14` | `#0d1119` | `#20130b` | `#08192a` |
| `--fg` | `#e4efdc` | `#e6ebf5` | `#f5e6d3` | `#e0f3fa` |
| `--muted` | `#a9bda4` | `#a3aec4` | `#d2b393` | `#9fc4d6` |
| `--panel` | `#1e2d22` | `#1b2433` | `#34211a` | `#12293a` |
| `--border` | `#6f9468` | `#6f82a8` | `#a97f58` | `#4f93b0` |
| `--accent` | `#7fd07f` | `#6fb7ff` | `#f0954f` | `#5fc8ea` |
| `--accent-fg` | `#0c1a0c` | `#0b1220` | `#1d0d03` | `#04141c` |
| `--warn` | `#ff9f8a` | `#ff9a86` | `#ff9a86` | `#ff9d8c` |
| `--warn-fg` | `#1a0a06` | `#1a0a06` | `#1a0a06` | `#1a0a06` |
| `--shadow` | `rgba(0,0,0,.55)` | `rgba(0,0,0,.6)` | `rgba(0,0,0,.55)` | `rgba(0,0,0,.55)` |
| `color-scheme` | dark | dark | dark | dark |

**Contrastes WCAG calculés** (script de l'architecte ; minimums par thème) :
| thème | texte min (fg, muted, warn sur bg, bg2, bg3, panel ; accent-fg/accent ; warn-fg/warn ; bg/fg) | non-texte min (accent/panel, border/panel) |
|---|---|---|
| meadow | 6.19 (muted sur bg2) ; fg/bg 13.71, accent-fg/accent 9.61, warn-fg/warn 9.71 | 4.20 (border/panel) ; accent/panel 7.73 |
| night | 6.67 (muted sur bg2) ; fg/bg 15.16 | 4.04 ; accent/panel 7.35 |
| autumn | 6.99 (warn sur bg2) ; fg/bg 13.67 | 4.25 ; accent/panel 6.61 |
| ocean | 6.32 (warn sur bg2) ; fg/bg 14.29 | 4.37 ; accent/panel 7.79 |
Toutes les valeurs dépassent 4.5 (texte) et 3 (non-texte). Les états `disabled` sont exemptés (WCAG) mais doivent rester lisibles : `opacity: .55` sur le bouton, jamais de couleur en dur. Pastilles `.swatch[data-swatch]` (couleurs en dur, fond | accent) : meadow `#16231a` / `#7fd07f`, night `#11161f` / `#6fb7ff`, autumn `#2a1a10` / `#f0954f`, ocean `#0b2230` / `#5fc8ea`. Les noms de thème traduits ne changent pas. Une retouche de dev doit rester conforme (qa recalcule depuis `themes.css`).

### IX.8 UI Garden
`seedItem(name, stock)` : l'argument `chance` et le texte ` (Seed chance: x%)` / ` (Chance de graine : x %)` DISPARAISSENT (rendu, `title`, `aria-label`, clé de cache `seedsKey` : `seed_chance_effective` sort de la clé de re-rendu). EN : `{name}: {stock}` ; FR : `{name} : {stock}`. Arité 2 dans les deux dictionnaires.

### IX.9 UI Shop
**Ordre des sections (de haut en bas)** : barre d'affichage, puis **Sell, Seeds, Upgrades**. Justification : la barre est un contrôle global posé juste au-dessus de Sell (demande) ; la boucle de jeu est récolter -> vendre -> racheter des graines -> améliorer ; Sell est la source d'argent, Seeds la dépense immédiate et courte, Upgrades la liste longue et filtrable en dernier.
**Section Seeds** : `collapsible('shop_seeds', T.seeds, 'seeds')` (clé de repli `jdm.collapse.v1`, défaut ouvert). Corps : `<div class="seed-grid">` (CSS grid) de cartes `<div class="seed-card" data-plant="<id>">` créées une fois par plante et mises à jour en place (ordre du catalogue), contenant : `<span class="seed-name">` (nom), `<span class="seed-price">` (`T.costMoney(seed_price)`), `<span class="seed-stock">` (`T.seedStock(n)`), `<button class="btn" data-i18n="buy">` (`T.buy`, `aria-label` = `T.buyAria(name, price)`), `disabled` (attribut réel) si `money < seed_price` OU `stock >= s.max_count`. Un clic envoie `{"action":"buy_seed","plant":id}` (toast `seedBought(name)` au succès ; erreur = `message` serveur). Aucune plante achetable => la SECTION ENTIÈRE est masquée (`hidden` sur le `<details>`), choix : aucune annonce inutile et aucune fuite de l'existence d'une graine non découverte.
**CSS (`shop.css`)** : `.seed-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: .6rem; }` ; `.seed-card { aspect-ratio: 1; min-width: 0; display: flex; flex-direction: column; justify-content: space-between; padding: .6rem; overflow-wrap: anywhere; background: var(--panel); border: 1px solid var(--border); border-radius: 8px; }` ; bouton `min-height: 44px`. Aucun débordement à 320 px (une colonne ou deux). Jetons de thème seulement.
**Barre d'affichage** : `<div class="viewbar" role="group" aria-label=T.viewBarLabel>` avec trois `<button type="button" class="btn">` dans l'ordre : `Show All`, `Hide Maxed`, `Collapse All`. Sémantique à deux axes indépendants :
- **Hide Maxed** (filtre, préférence client persistante) : bascule. `aria-pressed="true"|"false"` (chaîne) et classe `active` ; seul bouton avec `aria-pressed` (c'est le seul état). `localStorage['jdm.view.v1'] = {"hide_maxed":true|false}` ; lecture et écriture dans `try/catch` (y compris le getter `window.localStorage`) ; JSON invalide, non-objet, valeur non booléenne => `false`. Appliqué dès le premier rendu. Quand actif, chaque amélioration dont `next_cost === null` (niveau max) reçoit l'attribut `hidden` (et la classe `is-maxed`). Une amélioration non maximale (déverrouillée, achetable ou non) n'est JAMAIS cachée.
- **Show All** : action ponctuelle : met `hide_maxed = false` (persisté, `aria-pressed` de Hide Maxed repasse à `false`) ET déplie toutes les sections et groupes du shop (`details.open = true`).
- **Collapse All** : action ponctuelle : `details.open = false` sur toutes les `details.section` du shop (Sell, Seeds, Upgrades ET groupes de plantes). Passe par les événements `toggle` existants : l'état replié est enregistré dans `jdm.collapse.v1` (pas de nouvelle clé). N'altère pas le filtre.
- **Groupes d'améliorations** : un groupe dont toutes les cartes sont cachées reçoit `hidden` (disparaît proprement). Indicateur : `<p class="muted hidden-note">` dans le corps d'Upgrades, texte `T.hiddenCount(n)` (n = nombre total de cartes cachées par le filtre), `hidden` quand n = 0. La ligne « More upgrades will unlock » dépend uniquement de `locked_upgrades` (inchangé). Si tout est caché, le corps d'Upgrades ne montre que l'indicateur (et l'éventuelle ligne « more upgrades »).
- Sell et Seeds ne sont pas affectés par le filtre. L'état vide de Sell reste « No plants to sell. ». Le filtre est 100 % client ; `data-i18n` est utilisé pour les textes de la barre.
- Le reset/import ne touche pas `jdm.view.v1` (préférence d'interface, comme `jdm.collapse.v1`).

### IX.10 Chaînes EN / FR
**Serveur** : nouveau message (28 codes au total) :
| code | EN | FR |
|---|---|---|
| `not_for_sale` | This seed is not for sale. | Cette graine n'est pas en vente. |
Les erreurs `unknown_plant`, `not_discovered`, `inventory_full`, `insufficient_funds` sont réutilisées telles quelles. `lucky_seed` : noms et descriptions inchangés.
**Client** (`{x}` paramètre ; FR : espace insécable avant `:`, `%`, `$`) :
| clé | EN | FR |
|---|---|---|
| `seedItem(name,stock)` | `{name}: {stock}` | `{name} : {stock}` |
| `buy` | Buy | Acheter |
| `buyAria(name,price)` | Buy one {name} seed for ${price} | Acheter une graine {name} pour {price} $ |
| `seedStock(n)` | Owned: {n} | Possédées : {n} |
| `seedBought(name)` | Seed bought: {name} | Graine achetée : {name} |
| `showAll` | Show All | Tout afficher |
| `hideMaxed` | Hide Maxed | Masquer les maximisées |
| `collapseAll` | Collapse All | Tout replier |
| `viewBarLabel` | Shop display | Affichage de la boutique |
| `hiddenCount(n)` | `{n} hidden` | `1 masquée` si n = 1, sinon `{n} masquées` |
`seeds` (Seeds / Graines) existe déjà. Parité de clés et d'arités EN/FR (qa). `buyAria` et `seedStock` ne sont pas dans la liste blanche des chaînes identiques. Le test anti-français EN s'applique aux nouvelles clés.

### IX.11 Cas limites
- Acheter clover (gratuit) => `409 not_for_sale` ; plante cachée => `409 not_discovered` (jamais le prix) ; id inconnu => `409 unknown_plant` ; stock 1 000 000 => `409 inventory_full` sans débit ; fonds 49 => `409 insufficient_funds` sans changement ; fonds 50 => 0 $, +1 graine.
- Corps `{"action":"buy_seed","plant":"lucky_clover","qty":1}` => `400 bad_request` (clé en trop) ; `{"action":"buy_seed"}` => `400`.
- Deux clics rapides : deux requêtes séquentielles (file `api.js`), chacune vérifiée (fonds) ; pas de double débit côté serveur.
- Plante découverte dont la graine devient gratuite par édition de catalogue : `seed_price` null, section Seeds sans carte.
- `localStorage` indisponible : le filtre vaut `false` pour la page seulement, aucun crash.
- Import d'une sauvegarde v7 avec `lucky_seed` niveau 4 : chance 90 % (voir IX.6) ; niveau > 5 clampé à 5.
- Hide Maxed actif et tout maximisé : groupes masqués, indicateur « n hidden » ; Show All les rétablit.
- Seeds : nom FR long (« Trèfle à 4 feuilles ») : retour à la ligne dans la carte, carte toujours carrée.
- Mutation : `lucky_clover` découvert par mutation => la carte Seeds apparaît au prochain state.

### IX.12 Tests attendus (qa)
PHP : `validateCatalog` (seed_price requis / null ssi seed_free / int 1..1e9 / > sell_price) ; `Rules::seedChancePct` (50, 60..100, plafond 100) et invariant `seed_chance + max_level x per_level >= 100` ; `Engine::buySeed` (5 erreurs dans l'ORDRE, succès, sans RNG, aucun débit sur échec, stock plafond) ; StateView (`seed_price` présent seulement si découvert ; absent pour `???` ; `max_count`) ; 28 messages exacts EN/FR ; HTTP : `buy_seed` 200/409x5, `qty` => 400, sans CSRF 403, localisé `X-Lang` ; ancienne liste « buy_seed => 400 » (tests/http.php, tests/v5.php, tests/js_unit.mjs) inversée ; import JDM7 v7 avec `lucky_seed` 4 => chance 90 ; reset OK. JS : parité clés/arités, `seedItem` à 2 arguments, absence de `chance` dans garden.js, contraste calculé (IX.7), swatches, `jdm.view.v1` (try/catch, valeurs invalides), `aria-pressed` chaîne, ordre Sell/Seeds/Upgrades, `hidden` sur max seulement, groupe entièrement caché `hidden`, indicateur, Collapse All, Show All, section Seeds masquée si vide, cartes (`aspect-ratio`, `repeat(auto-fill`), bouton `disabled`, pas d'innerHTML, anti-français.


SCHÉMA FIGÉ v8

---
# (Historique v7, la section IX prime)

## VIII. Spécification v7

### VIII.1 Résumé et décisions
1. Nouvel onglet « Options » (3e onglet, après Garden et Shop, dans le `nav.tabs` centré de la barre du haut) : thème, langue, sauvegarde/chargement, hard reset.
2. **Thème** : 4 préréglages en CSS pur, variables CSS + `data-theme` sur `<html>`. Préférence 100 % CLIENT (localStorage), jamais envoyée au serveur.
3. **Langue** : `en` (défaut) / `fr`. Préférence CLIENT (localStorage), transportée au serveur PAR REQUÊTE dans l'en-tête `X-Lang` (liste blanche, repli `en`). Le serveur n'a AUCUN état de langue (pas de `set_lang`, rien dans la session ni dans `GameState`). Architecture hybride justifiée en VIII.5.
4. **Hard reset** : action `reset` (POST, CSRF, `confirm:true` strict). Remet la PARTIE à neuf ; thème et langue conservés (ils ne sont pas dans l'état de jeu).
5. **Sauvegarde** : actions `export` (POST) et `import` (POST). Chaîne `JDM7.<base64url>.<crc32b>` ; import non fiable, tout ou rien.
6. `GameState::VERSION` RESTE 5 : la forme de l'état persistant ne change pas. Le préfixe `JDM7` versionne le FORMAT DE LA CHAÎNE, pas l'état ; la version d'état est le champ `v` du JSON (4 ou 5 acceptés à l'import via `fromArray`).
7. Nouveaux codes d'erreur : `import_too_large`, `import_bad_format`, `import_bad_checksum`, `import_bad_json`, `import_unsupported_version`, `import_invalid_state`.

Attribution : dev = `public/` et `src/`, qa = `tests/`, architect = `docs/`. Fichiers nouveaux (dev) :
```
public/js/boot-prefs.js        script CLASSIQUE (non module), exécuté dans <head> avant le premier rendu
public/js/prefs.js             THEMES, LANGS, loadPrefs/savePrefs, applyTheme/applyLang
public/js/i18n/en.js fr.js     dictionnaires UI (export default, objet gelé)
public/js/ui/modal.js          confirmDialog()
public/js/ui/options.js        rendu de l'onglet Options
public/css/themes.css options.css
src/Game/SaveCodec.php         encode/decode de la chaîne (pur) + SaveException
src/Game/Locale.php            LANGS, DEFAULT, pick(), text()  (pur)
```
`public/js/ui/i18n.js` (existant) devient la façade : `T`, `getLang()`, `setLang()`, `onLangChange(cb)`, `applyStatic()`.

### VIII.2 Thèmes
**Application** : `<html lang="en" data-theme="meadow">` rendu par `shell.php` (défauts). `js/boot-prefs.js` est un script classique SYNCHRONE placé dans `<head>` AVANT les `<link rel=stylesheet>` (`<script src="js/boot-prefs.js"></script>`, autorisé par `script-src 'self'`, aucun inline). Il lit `localStorage['jdm.prefs.v1']` (accès, `JSON.parse` et écriture dans un `try/catch`), valide `theme` par la MÊME liste blanche que `prefs.js` (`meadow|night|autumn|ocean`, DUPLIQUÉE en dur dans ce script classique car il ne peut pas importer de module ; qa teste la synchronisation des deux listes) et `lang` par `en|fr`, puis `document.documentElement.setAttribute('data-theme', ...)` et `lang`. Valeur invalide ou stockage indisponible => défauts du HTML. Comme il bloque le parsing avant le CSS, il n'y a PAS de flash de thème. Reste inévitable et ACCEPTÉ (documenté) : le texte statique du shell (onglets, titres) est rendu en anglais par le serveur et traduit par `main.js` au chargement du module (quelques dizaines de ms pour un joueur `fr`), car la langue vit dans localStorage et non côté serveur ; le `<title>` suit le même chemin. L'attribut `lang` de `<html>` est correct dès le départ grâce à `boot-prefs.js`.
Le module `prefs.js` revalide STRICTEMENT contre la liste blanche `THEMES = ['meadow','night','autumn','ocean']` (inconnu => `meadow`) ; seul `setAttribute('data-theme', <valeur de la liste>)` est utilisé. Aucun style inline (CSP `style-src 'self'`). Un `data-theme` inconnu (édité à la main) n'a aucun sélecteur : les variables par défaut de `:root` (Meadow) s'appliquent.
**Préférences** : `localStorage['jdm.prefs.v1'] = {"theme":"meadow","lang":"en"}` ; JSON invalide, non-objet, champs hors liste blanche => défauts ; chaque accès (y compris le getter `window.localStorage`) dans `try/catch` ; l'UI marche sans stockage. Première visite : `meadow` et `en` (pas de détection `navigator.language` ni `prefers-color-scheme` : le `@media (prefers-color-scheme: dark)` de `base.css` est SUPPRIMÉ, Night est un choix explicite).
**Variables** (`css/themes.css` : `:root` = Meadow, puis `:root[data-theme="night"]`, `autumn`, `ocean`). Jeu de jetons obligatoire ; tous les modules CSS n'utilisent QUE ces variables (aucune couleur en dur dans `base/layout/garden/shop/options.css`) :
`--bg --bg2 --bg3 --fg --muted --panel --border --accent --accent-fg --warn --warn-fg --shadow --bg-image` et `color-scheme`. `body { background-color: var(--bg); background-image: var(--bg-image); background-attachment: fixed; color: var(--fg) }`. `.banner { background: var(--warn); color: var(--warn-fg) }`, `.toast { background: var(--fg); color: var(--bg) }`. Le texte du jeu est sur `--panel` (opaque) ou directement sur le fond (h2, `.muted`) : le fond doit respecter le contraste sur TOUTES ses couleurs (`--bg`, `--bg2`, `--bg3`).

| jeton | meadow (défaut) | night | autumn | ocean |
|---|---|---|---|---|
| `--bg` | `#f4f1e8` | `#11161f` | `#f6e9d8` | `#e4f3f8` |
| `--bg2` | `#e3efd3` | `#1b2740` | `#f0d6b0` | `#cfe9f2` |
| `--bg3` | `#dcead0` | `#0d1119` | `#ead0a8` | `#b9dfeb` |
| `--fg` | `#23301f` | `#e6ebf5` | `#3a2214` | `#0f2a3a` |
| `--muted` | `#556050` | `#a3aec4` | `#6a4630` | `#33566b` |
| `--panel` | `#ffffff` | `#1b2433` | `#fff8ee` | `#f7fcfe` |
| `--border` | `#768a68` | `#6f82a8` | `#a47c55` | `#5f95aa` |
| `--accent` | `#2f7a2f` | `#6fb7ff` | `#a8480f` | `#0b6b8f` |
| `--accent-fg` | `#ffffff` | `#0b1220` | `#ffffff` | `#ffffff` |
| `--warn` | `#a63a26` | `#ff9a86` | `#9c2a1a` | `#a3342a` |
| `--warn-fg` | `#ffffff` | `#1a0a06` | `#ffffff` | `#ffffff` |
| `--shadow` | `rgba(0,0,0,.25)` | `rgba(0,0,0,.6)` | `rgba(60,30,10,.3)` | `rgba(0,40,60,.3)` |
| `color-scheme` | light | dark | light | light |

**Fonds** (`--bg-image`, CSS pur, aucun `url()`, uniquement des dégradés n'employant que `--bg/--bg2/--bg3`, pour que le contraste calculé reste valable) :
- meadow : `linear-gradient(180deg, var(--bg2) 0%, var(--bg) 55%, var(--bg3) 100%)`
- night : `radial-gradient(ellipse at 20% 0%, var(--bg2), transparent 60%), linear-gradient(180deg, var(--bg), var(--bg3))`
- autumn : `repeating-linear-gradient(135deg, var(--bg) 0 14px, var(--bg2) 14px 28px)` (rayures douces)
- ocean : `repeating-radial-gradient(circle at 50% 130%, var(--bg) 0 24px, var(--bg2) 24px 48px, var(--bg3) 48px 72px)` (vagues)
Les géométries exactes sont indicatives (dev peut ajuster) ; la contrainte est : pas d'`url()`, seulement les 3 jetons de fond.
**Contraste (exigence testable ; qa le calcule depuis `themes.css`, luminance relative WCAG)** : ratio >= 4.5 pour `fg`, `muted`, `warn` sur chacun de `bg`, `bg2`, `bg3` ; `fg`, `muted`, `warn` sur `panel` ; `accent-fg` sur `accent` ; `warn-fg` sur `warn` ; `fg` sur `bg` (toast inversé) ; ratio >= 3 pour `accent` sur `panel` et `border` sur `panel` (éléments d'interface, WCAG 1.4.11). Les valeurs du tableau ont été vérifiées par l'architecte (minimum observé : 4.81 en texte, 3.19 en non-texte) ; toute retouche de dev doit rester conforme. Focus visible : `:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px }`.
**Pastilles de choix** : `.swatch[data-swatch="<id>"]` stylées statiquement dans `themes.css` (couleurs en dur de CHAQUE thème : seule exception à la règle « jetons seulement », l'aperçu doit montrer un thème qui n'est pas actif).

### VIII.3 Onglet Options (UI)
`shell.php` ajoute le 3e bouton `data-tab="options"` (`id="tab-options"`, `aria-controls="panel-options"`), la section `<section id="panel-options" role="tabpanel" aria-labelledby="tab-options" hidden><div id="options"></div></section>`, le `<dialog id="confirm-dialog">` (VIII.4) et le `<script src="js/boot-prefs.js">`. `initTabs` de `main.js` fonctionne tel quel (générique par `role="tab"`). Le texte statique du shell porte `data-i18n="<clé>"` (contenu) ou `data-i18n-aria="<clé>"` (`aria-label`) ; `applyStatic()` les remplit via `textContent`/`setAttribute` au chargement et à chaque changement de langue.
`options.js` crée les nœuds UNE fois (createElement/textContent, jamais innerHTML) et ne met à jour que les textes au changement de langue. Quatre `<section class="opt-section">` avec `<h2>` :
1. **Thème** (`<fieldset>` + `<legend>`) : un `<input type="radio" name="theme">` natif par thème dans un `<label>` contenant `.swatch` + nom traduit ; sélection => `savePrefs` + `applyTheme` immédiats.
2. **Langue** (`<fieldset>`, radios `en`, `fr`, libellés endonymes `English` / `Français`) : sélection => `savePrefs`, `setLang`, `applyStatic`, re-rendu de tous les modules, puis UN `refresh` serveur (textes du catalogue et messages viennent du serveur, VIII.5).
3. **Sauvegarde / Chargement** : bouton `Save` -> `act('export')` -> `<textarea readonly id="save-out" rows=4>` rempli avec `save` + bouton `Copy` (`navigator.clipboard.writeText`, repli : sélection du textarea ; message `Copied!` ou `copyFailed` dans un `role="status"`). `<textarea id="save-in">` + bouton `Load` : vide => message local `loadEmpty` ; sinon `confirmDialog` (VIII.4) puis `act('import', {data})`. Le client ne décode rien (le serveur décide) ; il fait seulement `trim()` et refuse localement > 32768 caractères (message `importTooLarge`).
4. **Hard reset** (`.danger-zone`) : avertissement + bouton `Hard reset` -> `confirmDialog` avec mot de confirmation, puis `act('reset', {confirm:true})`. Succès : toast `resetDone`, vidage de `#save-out`/`#save-in`.
Pendant une requête (`isBusy`), Save/Load/Reset sont désactivés. Toute réponse en erreur : toast avec `message` (localisé par le serveur).

### VIII.4 Modal de confirmation (choix et justification)
Choix : `<dialog>` natif maison, ouvert par `showModal()`, plus **saisie d'un mot** pour le reset. Rejet de `confirm()` : bloquant, non stylable, non cohérent avec la langue/le thème du jeu, supprimable par le navigateur (« empêcher cette page de créer des boîtes de dialogue ») => l'action destructive passerait sans confirmation ou serait impossible. `<dialog>` donne gratuitement piège de focus, `inert` du fond et `Escape`. La saisie du mot (`RESET`, identique en EN et FR, comparaison `trim().toUpperCase()`) protège du clic réflexe car le reset est irréversible. L'import (remplacement irréversible aussi) utilise le même dialogue SANS mot (le joueur vient de coller volontairement un code).
`modal.js` : `confirmDialog({title, body, confirmLabel, word?: string, trigger: HTMLElement}): Promise<boolean>`. Contrat a11y : `<dialog id="confirm-dialog" aria-labelledby="dlg-title" aria-describedby="dlg-body">` ; `<h2 id="dlg-title">`, `<p id="dlg-body">`, si `word` : `<label for="dlg-word">` + `<input id="dlg-word" autocomplete="off" spellcheck="false">` ; boutons dans l'ordre DOM : `Cancel` (premier, focus initial explicite après `showModal`) puis `Confirm` (`.btn danger`, `disabled` tant que le mot ne correspond pas). `Escape` => annulation (résout `false`) ; clic sur le fond IGNORÉ ; `Enter` dans le champ confirme seulement si le mot correspond. À la fermeture, `trigger.focus()` explicite. Un seul dialogue à la fois ; textes réécrits (`textContent`) à chaque ouverture dans la langue courante ; saisie remise à vide. Style : `options.css` (`dialog::backdrop`, jetons de thème).

### VIII.5 i18n : architecture (décision)
**Décision : hybride. Le serveur localise les textes dérivés du catalogue et de la partie ; le client localise le « chrome » statique.**
- **Serveur** : noms/descriptions des plantes et améliorations (`config/*.php`), `???`, `StateView::MESSAGES`. Raisons : (1) le serveur décide déjà de ce qui est visible (v6 : plantes non découvertes `???`, améliorations verrouillées absentes) ; un dictionnaire client par id livrerait tous les noms (spoilers « Four-Leaf Clover ») dans un fichier JS statique, ce qui annule la protection v6 et son test ; (2) le catalogue reste la source unique et déclarative, `validateCatalog` garantit la complétude des langues, ajouter une plante = un seul fichier ; (3) les erreurs API restent des messages prêts à afficher (le JS les affiche tels que reçus, comme en v6).
- **Client** : libellés fixes de l'UI, toasts locaux, erreurs purement client (réseau, 403), textes statiques du shell, `<title>`, `lang`, formats d'unités (`10 %` vs `10%`), gabarits. Raison : texte disponible avant toute réponse serveur, changement instantané au clic, aucun enjeu de visibilité.
- **Transport** : en-tête `X-Lang: en|fr` sur TOUTES les requêtes (GET et POST), posé par `api.js` via `getLang()`. Même origine => pas de préflight. Serveur : `Locale::pick(?string $h): string` = valeur EXACTE dans `Locale::LANGS = ['en','fr']`, sinon `Locale::DEFAULT = 'en'` (casse différente, espaces, liste, vide, absente => `en`). La langue ne sert JAMAIS à construire un chemin, une requête ou du HTML : uniquement une clé de tableau déjà validée. Absente de l'état persistant, de la session et de l'export. Les pages de `index.php` (shell et page d'erreur) restent en anglais côté serveur (le client traduit le shell).
- **Changement de langue** : `T` change instantanément, `applyStatic()`, re-rendu, puis un `refresh` (avec le nouvel `X-Lang`) renouvelle les textes serveur. Pendant ce court intervalle noms/descriptions restent dans l'ancienne langue : accepté.
**Catalogue (format déclaratif)** : tout texte joueur de `config/plants.php` (`name`) et `config/upgrades.php` (`name`, `description`) est un tableau `['en' => '...', 'fr' => '...']`. `Locale::text(array $v, string $lang): string` = `$v[$lang] ?? $v['en']`. `validateCatalog` (`InvalidArgumentException`) : ces champs DOIVENT être des tableaux dont l'ensemble de clés est EXACTEMENT `Locale::LANGS` (langue manquante, langue inconnue en trop, ou simple chaîne => rejet) ; chaque valeur : chaîne non vide, `mb_strlen` <= 120 (200 pour `description`), sans caractère de contrôle. `StateView::build(GameState $s, array $cat, float $now, string $lang = 'en')` ; `StateView::message(string $code, string $lang = 'en')` ; `MESSAGES` devient `[code => ['en'=>..., 'fr'=>...]]`, code inconnu => `server_error`. Ajouter une langue = une entrée dans `Locale::LANGS`, dans chaque champ du catalogue, dans `MESSAGES` et un dictionnaire client (les tests de complétude échouent tant que tout n'est pas fait).
**Dictionnaires client** : `js/i18n/en.js` et `fr.js` (`export default Object.freeze({...})`) : valeurs = chaînes ou fonctions pures de gabarit. Mêmes CLÉS dans les deux, mêmes ARITÉS (`fn.length`) ; `en.js` fait référence. `i18n.js` construit `T` avec un accesseur par clé : `T.key` retourne la valeur de la langue COURANTE, repli sur `en` si absente (jamais `undefined`) ; les modules lisent `T.x` AU MOMENT de l'affichage, jamais en cache de module. `setLang(l)` : hors liste blanche => `en` ; met `document.documentElement.lang` et `document.title = T.pageTitle`, notifie `onLangChange`. Aucune chaîne joueur hors dictionnaires/catalogue/MESSAGES (grep qa).

### VIII.6 Chaînes (liste complète EN / FR)
**Plantes** : `clover` : `Clover` / `Trèfle` ; `lucky_clover` : `Four-Leaf Clover` / `Trèfle à 4 feuilles`. Inconnue : `???` / `???`.
**Améliorations** :
| id | name EN | name FR | description EN | description FR |
|---|---|---|---|---|
| `clover_speed` | Clover Fertilizer | Engrais à trèfle | Reduces Clover growth time | Réduit le temps de pousse du trèfle |
| `clover_price` | Clover Price | Prix du trèfle | Increases the sell price of Clover | Augmente le prix de vente du trèfle |
| `lucky_price` | Four-Leaf Clover Price | Prix du trèfle à 4 feuilles | Increases the sell price of Four-Leaf Clover | Augmente le prix de vente du trèfle à 4 feuilles |
| `lucky_speed` | Four-Leaf Clover Fertilizer | Engrais du trèfle à 4 feuilles | Reduces Four-Leaf Clover growth time | Réduit le temps de pousse du trèfle à 4 feuilles |
| `lucky_mutation` | Mutation Chance | Chance de mutation | Increases the chance of Clover mutating into Four-Leaf Clover | Augmente la chance que le trèfle mute en trèfle à 4 feuilles |
| `lucky_seed` | Seed Chance | Chance de graine | Increases the chance of getting a Four-Leaf Clover seed | Augmente la chance d'obtenir une graine de trèfle à 4 feuilles |

**Erreurs serveur** (`StateView::MESSAGES`, 27 codes, texte exact) :
| code | EN | FR |
|---|---|---|
| `unknown_plant` | Unknown plant. | Plante inconnue. |
| `not_discovered` | Plant not discovered yet. | Plante pas encore découverte. |
| `cell_out_of_range` | Invalid cell. | Case invalide. |
| `cell_occupied` | This cell is already occupied. | Cette case est déjà occupée. |
| `cell_empty` | This cell is empty. | Cette case est vide. |
| `wilted` | The plant has withered. | La plante est fanée. |
| `not_mature` | The plant is not ripe yet. | La plante n'est pas encore mûre. |
| `no_seed` | You don't have this seed. | Vous n'avez pas cette graine. |
| `invalid_quantity` | Invalid quantity. | Quantité invalide. |
| `insufficient_funds` | Not enough money. | Pas assez d'argent. |
| `insufficient_plants` | Not enough plants. | Pas assez de plantes. |
| `inventory_full` | Inventory full. | Inventaire plein. |
| `unknown_upgrade` | Unknown upgrade. | Amélioration inconnue. |
| `locked` | This upgrade is locked. | Cette amélioration est verrouillée. |
| `max_level` | Maximum level reached. | Niveau maximum atteint. |
| `bad_request` | Invalid request. | Requête invalide. |
| `csrf` | Invalid security token. Reload the page. | Jeton de sécurité invalide. Rechargez la page. |
| `method_not_allowed` | Method not allowed. | Méthode non autorisée. |
| `payload_too_large` | Request too large. | Requête trop volumineuse. |
| `unsupported_media_type` | Unsupported content type. | Type de contenu non pris en charge. |
| `server_error` | Internal server error. | Erreur interne du serveur. |
| `import_too_large` | Save code too large. | Code de sauvegarde trop volumineux. |
| `import_bad_format` | Invalid save code format. | Format du code de sauvegarde invalide. |
| `import_bad_checksum` | The save code is corrupted or was copied incorrectly. | Le code de sauvegarde est corrompu ou mal copié. |
| `import_bad_json` | The save code content is unreadable. | Le contenu du code de sauvegarde est illisible. |
| `import_unsupported_version` | This save version is not supported. | Cette version de sauvegarde n'est pas prise en charge. |
| `import_invalid_state` | The save data is invalid. | Les données de sauvegarde sont invalides. |

**Dictionnaire client** (`{x}` = paramètre d'une fonction ; ` ` = espace insécable en FR avant `:`, `%`, `$`, `!`, `?`) :
| clé | EN | FR |
|---|---|---|
| `pageTitle`, `appName` | Mutation Garden | Jardin de mutation |
| `tabsLabel` | Sections | Sections |
| `tabGarden`, `garden` | Garden | Jardin |
| `tabShop` | Shop | Boutique |
| `tabOptions` | Options | Options |
| `noscript` | JavaScript is required to play. | JavaScript est requis pour jouer. |
| `seeds` | Seeds | Graines |
| `sell` | Sell | Vendre |
| `upgrades` | Upgrades | Améliorations |
| `upgrade` | Upgrade | Améliorer |
| `harvest` | Harvest | Récolter |
| `remove` | Remove | Enlever |
| `max` | Max | Max |
| `withered` | Withered | Fanée |
| `emptyCell` | Empty cell | Case vide |
| `noPlantsToSell` | No plants to sell. | Aucune plante à vendre. |
| `moreUpgrades` | More upgrades will unlock as you progress. | D'autres améliorations se débloqueront au fil de votre progression. |
| `seedGained` | +1 seed | +1 graine |
| `noSeed` | No seed | Pas de graine |
| `sessionExpired` | Session expired. Reload the page. | Session expirée. Rechargez la page. |
| `networkError` | Network error. Please try again. | Erreur réseau. Réessayez. |
| `badResponse` | Unexpected server response. | Réponse inattendue du serveur. |
| `money(n)` | `$ {n}` | `{n} $` |
| `count(name,n)` | `{name}: {n}` | `{name} : {n}` |
| `withersIn(hms)` | Withers in {hms} | Fane dans {hms} |
| `seedItem(name,stock,chance)` | `{name}: {stock}` + ` (Seed chance: {chance}%)` si chance != null | `{name} : {stock}` + ` (Chance de graine : {chance} %)` |
| `cellLabel(name,status)` | `{name}` / `{name}, ripe` / `{name}, withered` | `{name}` / `{name}, mûre` / `{name}, fanée` |
| `level(n,max)` | Lv. {n}/{max} | Niv. {n}/{max} |
| `sellLabel(name,price,stock)` | `{name} - ${price} each (stock: {stock})` | `{name} - {price} $ l'unité (stock : {stock})` |
| `gain(n)` | `+${n}` | `+{n} $` |
| `effectNext(a,b)` | `{a} -> {b}` | `{a} -> {b}` |
| `effectMax(a)` | `{a} (Max)` | `{a} (Max)` |
| `costMoney(n)` | `${n}` | `{n} $` |
| `fmtPct(v)` | `{v}%` | `{v} %` |
| `fmtBonus(v)` | `+{v}%` | `+{v} %` |
| `unknownPlant` | ??? | ??? |
| `optTitle` | Options | Options |
| `optTheme` | Theme | Thème |
| `optThemeHint` | Choose the look of the game. | Choisissez l'apparence du jeu. |
| `themeMeadow`, `themeNight`, `themeAutumn`, `themeOcean` | Meadow, Night, Autumn, Ocean | Prairie, Nuit, Automne, Océan |
| `optLanguage` | Language | Langue |
| `langEn`, `langFr` | English, Français | English, Français |
| `optSave` | Save and load | Sauvegarde et chargement |
| `saveButton` | Save | Sauvegarder |
| `saveHint` | Copy this code and keep it somewhere safe. | Copiez ce code et gardez-le en lieu sûr. |
| `saveLabel` | Save code | Code de sauvegarde |
| `copy` | Copy | Copier |
| `copied` | Copied! | Copié ! |
| `copyFailed` | Copy failed. Select the text and copy it manually. | Échec de la copie. Sélectionnez le texte et copiez-le à la main. |
| `loadLabel` | Paste a save code | Collez un code de sauvegarde |
| `loadButton` | Load | Charger |
| `loadHint` | Loading replaces your current game. | Le chargement remplace votre partie actuelle. |
| `loadEmpty` | Paste a save code first. | Collez d'abord un code de sauvegarde. |
| `importTooLarge` | Save code too large. | Code de sauvegarde trop volumineux. |
| `loadDone` | Game loaded. | Partie chargée. |
| `resetTitle` | Hard reset | Réinitialisation complète |
| `resetHint` | Erase everything and start a new game. Theme and language are kept. | Efface tout et recommence une nouvelle partie. Le thème et la langue sont conservés. |
| `resetButton` | Hard reset | Réinitialiser |
| `resetDone` | New game started. | Nouvelle partie commencée. |
| `resetWord` | RESET | RESET |
| `dlgResetTitle` | Reset the game? | Réinitialiser la partie ? |
| `dlgResetBody` | This permanently erases your money, plants, seeds, discoveries, upgrades and garden. This cannot be undone. | Cela efface définitivement votre argent, vos plantes, vos graines, vos découvertes, vos améliorations et votre jardin. Action irréversible. |
| `dlgResetPrompt(word)` | Type {word} to confirm. | Tapez {word} pour confirmer. |
| `dlgResetConfirm` | Reset everything | Tout réinitialiser |
| `dlgLoadTitle` | Load this save? | Charger cette sauvegarde ? |
| `dlgLoadBody` | Your current game will be replaced. This cannot be undone. | Votre partie actuelle sera remplacée. Action irréversible. |
| `dlgLoadConfirm` | Replace my game | Remplacer ma partie |
| `cancel` | Cancel | Annuler |

`format.js` : `formatEffect` utilise `T.fmtPct`/`T.fmtBonus` pour `pct`, `bp`, `bonus_pct` (règle `bp` de VII.7 inchangée : `bp/100`, <= 2 décimales sans zéros inutiles) ; `seconds` => `HH:MM:SS` dans les deux langues. Si dev découvre une chaîne manquante, il l'ajoute aux DEUX dictionnaires et m'en informe.
**Test anti-français / complétude (qa, remplace le test « anglais seulement » de VII.9)** : EN (`src/config` champs `en`, `MESSAGES[*].en`, `i18n/en.js`, `shell.php`, `index.php`, `api.php`) : aucune lettre accentuée ni mot d'une liste noire française ; FR : mêmes jeux de clés qu'EN (serveur et client), valeurs non vides, mêmes arités, aucune valeur FR identique à l'EN hors liste blanche explicite (`Options`, `Max`, `???`, `RESET`, `English`, `Français`, `Sections`, `effectNext`... à l'appréciation de qa) ; aucune chaîne joueur hors dictionnaires/catalogue/MESSAGES.

### VIII.7 Reset
`{"action":"reset","confirm":true}` : `confirm` booléen STRICT `true` (autre type/valeur, clé manquante ou en trop => `400 bad_request`, état intact). `Engine::reset(array $cat, float $now): ActionResult` renvoie `GameState::new($cat, $now)` (argent 0, plantes/graines 0, découvertes de départ, niveaux 0, grille 3x3 vide, `mut_last = now`) ; l'ancien état n'est pas lu. Aucun appel RNG. Réponse : `200 {"ok":true,"state":State}` (sans `seed_gained`). Le serveur ne touche ni à la langue ni au thème (localStorage). Le jeton CSRF et la session sont conservés (seule la clé `game` est réécrite). `confirmDialog` résout `false` si `HTMLDialogElement.showModal` n'est pas une fonction (jamais de passage sans confirmation) ; un double clic ou Enter+clic ne déclenche qu'UN `act` (bouton désactivé dès le premier déclenchement). Les sections repliées (`jdm.collapse.v1`) sont une préférence d'interface, conservées. `confirm:true` est un garde-fou anti-appel accidentel, pas la sécurité : la vraie confirmation est l'UI (VIII.4).

### VIII.8 Format de sauvegarde
```
code      = "JDM7." payload "." checksum
payload   = base64url( JSON_UTF8( GameState::toArray() ) )   // alphabet A-Za-z0-9-_ , SANS padding "="
checksum  = crc32b( payload ) en 8 hexadécimaux minuscules  // CRC-32 IEEE (zlib) sur les OCTETS ASCII de payload ; PHP : hash('crc32b', $payload)
```
Vecteur de test CRC : `crc32b("123456789") = cbf43926`. Le JSON est exactement `toArray()` (`v, money, seeds, plants, discovered, upgrades, grid_size, cells, mut_last`), encodé avec `JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES`. Aucun secret (ni CSRF, ni id de session, ni langue, ni thème). `v` vaut toujours 5 à l'export. `SaveCodec::encode(GameState): string`. Pas d'anti-triche cryptographique : solo, assumé (le CRC détecte les erreurs de copie, pas la falsification).
**Décodage `SaveCodec::decode(string $code, array $cat, float $now): GameState`** (lève `SaveException` portant le code ; ORDRE contractuel, premier échec gagne ; rien n'est écrit avant la fin) :
1. Normalisation : suppression de TOUS les blancs (`/\s+/u`, retours à la ligne de copier-coller) ; longueur > `SaveCodec::MAX_LEN = 32768` octets => `import_too_large` (testé AVANT toute regex/décodage).
2. Forme : `/\AJDM7\.([A-Za-z0-9_-]+)\.([0-9a-f]{8})\z/` ; sinon `import_bad_format` (préfixe inconnu y compris `JDM8.`, padding `=`, caractères hors alphabet, checksum en majuscules ou de mauvaise longueur). Le préfixe versionne le FORMAT.
3. Checksum : `hash_equals(hash('crc32b',$payload), $sum)` ; sinon `import_bad_checksum`.
4. base64url strict : `strtr` vers `+/`, rembourrage `=`, `base64_decode(…, true)` ; échec OU ré-encodage différent (forme canonique) => `import_bad_format`. JSON : `json_decode($raw, true, 6, JSON_THROW_ON_ERROR)` ; exception ou résultat non tableau associatif (liste, scalaire, `null`) => `import_bad_json` (aucun `unserialize`).
5. Version : `v` absent ou non `int` => `import_invalid_state` ; `int` hors `{4,5}` => `import_unsupported_version` (6, 3, 0, -1...).
6. Structure (`GameState::fromImport(array $raw, array $cat, float $now): GameState`, nouvelle méthode ; lève `InvalidArgumentException` => `import_invalid_state`) : REJET si `money` n'est pas `int` (un nombre JSON flottant, y compris 1e30 ou 1.5, est donc `import_invalid_state` ; seul un `int` > `MAX_MONEY` est clampé), si `plants`/`upgrades`/`discovered` ne sont pas des tableaux, si `grid_size` n'est pas `int` dans `[1, Rules::MAX_GRID_SIZE]`, si `cells` n'est pas une LISTE de `grid_size²` éléments, si `mut_last` n'est pas un nombre fini. `seeds` : tableau (absent toléré comme fromArray).
7. Construction : `GameState::fromArray` (tous les clamps existants : `money` > `MAX_MONEY` ramené au max, négatifs à 0, compteurs <= `MAX_COUNT`, niveaux <= `max_level`, ids inconnus ignorés, cellules invalides vidées, `planted_at/ready_at/wilt_at` ramenés dans leurs fenêtres, `mut_last <= now`) PUIS réparation de cohérence : toute plante présente dans la grille OU avec `plants[id] > 0` ou `seeds[id] > 0` est marquée `discovered` ; les plantes `start_discovered` le restent. Les niveaux d'amélioration non débloqués sont conservés (maintien VII.3).
**Politique** : REJET = mauvaise FORME (types, bornes de grille, taille de `cells`, version inconnue, JSON, checksum, format). CLAMP = dépassement de VALEUR dans une forme valide (argent, compteurs, niveaux, timestamps). RÉPARATION = incohérence découverte/inventaire/grille.
**Timestamps** : `planted_at` futur ramené à `now` ; `ready_at` plafonné à `now + grow_seconds` de base (une sauvegarde « du futur » ne vaut jamais plus qu'une plante fraîchement plantée) ; `mut_last` est clampé à `[now - maxMutationSteps*mutationInterval, now]` (6 h par défaut ; corrige le débordement `(int)floor` d'une valeur comme -1e300 qui gelait les mutations ; applicable à `fromArray`, donc aussi aux sessions) ; `planted_at` est clampé à `[now - 1e9, now]` (ready_at/wilt_at suivent leurs clamps existants). Sauvegarde ancienne : le tick qui suit l'import rattrape les pas de mutation avec le plafond existant `max_mutation_steps` (360 pas, 6 h) ; une plante déjà mûre peut être fanée si `now >= wilt_at` (le temps réel écoulé compte, voulu). L'import est suivi de `Engine::tick` avec le même `now`.

### VIII.9 API (ajouts)
Tous les POST : CSRF (403), `Content-Type: application/json` (415), corps JSON objet à clés EXACTES, sinon `400 bad_request` ; `X-Lang` lu pour toutes les requêtes. `ApiRequest::SCHEMAS` ajoute :
```php
'reset'  => ['confirm' => 'true'],   // booléen strictement true
'export' => [],                      // {"action":"export"} seul
'import' => ['data' => 'string'],    // chaîne ; > SaveCodec::MAX_LEN après suppression des blancs => ['error'=>'import_too_large']
```
- `reset` : 200 `{"ok":true,"state":State}`.
- `export` : POST (CSRF ; pas de GET : pas de mise en cache/journaux). Charge, `tick`, SAUVEGARDE l'état tické (comme toute action), exporte cet état. 200 `{"ok":true,"save":"JDM7....","state":State}`. `save` n'existe que pour `export`.
- `import` : `SaveCodec::decode` ; échec => AUCUNE écriture (ni tick ni save), réponse SANS `state` ; succès => `Engine::tick(imported)` puis `save`, 200 `{"ok":true,"state":State}`. Atomique : l'unique écriture est le `save` final.
- Statuts : `import_too_large` => `413` ; les cinq autres `import_*` => `400` ; format `{"ok":false,"error":"import_bad_checksum","message":"<localisé>"}`.
- **Limite de corps** : `api.php` lit au plus `40961` octets ; `Content-Length` > `40960` ou corps lu > `40960` => `413 payload_too_large`. APRÈS le parse, toute action AUTRE que `import` dont le corps dépasse `2048` octets => `413 payload_too_large` (le plafond de 2 Ko reste en vigueur partout sauf `import`). Le contrôle `Content-Length` et la longueur lue restent cohérents (même seuil ; la lecture est bornée indépendamment du header).
- Un JSON invalide de plus de 2 Ko (sans action reconnue) reste `400 bad_request` s'il est <= 40960 octets ; `buy_seed` et toute action inconnue : `400 bad_request`.
- Ordre de décision POST inchangé : méthode -> CSRF -> Content-Type -> taille -> JSON/schéma -> règles.

### VIII.10 Cas limites
- Chaîne collée avec espaces/retours à la ligne : OK (retirés) ; avec guillemets externes : `import_bad_format`.
- Copie tronquée : `import_bad_checksum` ou `import_bad_format`, jamais d'état partiel.
- Import v4 (sans `origin` => `seed`) ou v5 : OK ; `v:6` fabriqué à la main : `import_unsupported_version`.
- `money` entier JSON > `MAX_MONEY` (ex. 5000000000000), niveaux au-dessus du max, ids inventés : clamp/ignorés. Plante non découverte dans une case : `discovered` réparé.
- Aller-retour `export` -> `import` : état identique ; reset puis import de l'ancien code : récupère la partie.
- `X-Lang` hostile (`fr, en`, `FR`, `../`, très long) => `en`. En `fr`, aucun `Trèfle à 4 feuilles` avant découverte (spoiler) ; un état neuf en FR n'expose que `Trèfle` et `???`.
- Presse-papiers indisponible (HTTP hors localhost) : repli par sélection du textarea + `copyFailed`.
- Deux onglets : thème/langue ne se propagent pas avant rechargement (pas d'écoute `storage` requise).
- `localStorage` indisponible : préférences valables pour la page seulement, aucune erreur.
- Requêtes en file séquentielle (`api.js`) : reset/import s'insèrent dans la file ; boutons désactivés pendant `isBusy`.

### VIII.11 Tests attendus (qa)
PHP : `Locale::pick` (`en`, `fr`, `FR`, `fr,en`, vide, `../`, 10 Ko) ; `validateCatalog` (nom chaîne simple, langue manquante/en trop, vide, trop long, contrôle) et catalogues factices mis à jour ; `StateView` EN/FR (27 messages exacts x 2, noms/descriptions, pas de spoiler en FR) ; `SaveCodec` : aller-retour, vecteur crc `cbf43926`, chaque code d'erreur et l'ORDRE des contrôles, padding `=`, base64 non canonique, blancs tolérés, `JDM8.`, profondeur JSON, v4 migré, v5, `v:6`, `v:'5'`, `grid_size` 0/9/'3', `cells` mauvaise taille/non liste, money énorme/négatif, niveaux > max, timestamps futurs/anciens (rattrapage plafonné), plante non découverte en grille, tout-ou-rien (`toArray()` de session inchangé après chaque rejet), export sans `csrf`/`PHPSESSID`/langue ; `Engine::reset` (== `GameState::new`, sans RNG) ; HTTP : reset sans CSRF 403, `confirm` absent/`1`/`"true"`/`false` => 400, clé en trop => 400, GET ne produit jamais de `save`, `import_too_large` 413 et corps > 40960 => 413, corps de 3 Ko pour `plant` => 413, import atomique via POST, `X-Lang: fr` localise 409/400/403/405/413. JS (node) : `node --check` de tout module, parité clés/arités EN/FR, repli de `T`, contraste calculé depuis `themes.css` (VIII.2), liste blanche `THEMES`, pas de `<script>` inline ni `style=` dans `shell.php`/`index.php`, `data-theme="meadow"` et `lang="en"` par défaut, test anti-français (VIII.6), `boot-prefs.js` sans erreur sans localStorage.

SCHÉMA FIGÉ v7

---
# (Historique v6, la section VIII prime)

> **La section VII (v6) PRIME sur la section VI (v5), la section V (v4) et les sections 1 à 11 (v3).** Statut v6 : proposition en revue ; le marqueur de gel, s'il est présent, est la dernière ligne de la section VII.

## VII. Spécification v6

### VII.1 Résumé et cause du bug v5
1. Cause racine (confirmée par dev) : le masquage des améliorations n'existait que côté client (`shop.js` filtrait sur `plants_catalog[target.plant_id].discovered`). `StateView::build` exposait TOUTES les améliorations (noms, descriptions, coûts) et `Engine::buyUpgrade` ne vérifiait rien. Un client périmé (JS en cache), un autre client ou un appel API direct voyait/achetait tout. Règle v6 : le SERVEUR décide, le JS n'implémente aucune logique de déblocage.
2. Déblocage déclaratif : clé `requires` par amélioration, évaluée par une fonction pure de `Rules`.
3. State public : sous-ensemble des améliorations (débloquées ou déjà achetées).
4. Refus d'achat : `409 locked`.
5. Tout le texte joueur en ANGLAIS (VII.7), ids techniques inchangés.
6. Version d'état : INCHANGÉE (`GameState::VERSION = 5`), voir VII.6.

Attribution : dev = `public/` et `src/`, qa = `tests/`, architect = `docs/`.

### VII.2 `requires` : format et validation
Clé OPTIONNELLE de chaque entrée de `config/upgrades.php` (absente ou `[]` = toujours disponible). Valeur : liste (`array_is_list`) de conditions combinées en ET. Une condition est un tableau à clés EXACTES (toute clé en trop ou manquante => rejet) :
```php
['type' => 'discovered',    'plant'   => 'lucky_clover']               // plante découverte
['type' => 'upgrade_level', 'upgrade' => 'lucky_speed', 'min' => 2]    // niveau >= min
```
Catalogue par défaut (ordre du fichier inchangé) :
| id | requires |
|---|---|
| `clover_speed` | `[]` (clé omise) |
| `clover_price` | `[upgrade_level clover_speed min 2]` |
| `lucky_speed` | `[discovered lucky_clover]` |
| `lucky_price` | `[discovered lucky_clover, upgrade_level lucky_speed min 2]` |
| `lucky_seed` | `[discovered lucky_clover]` |
| `lucky_mutation` | `[discovered lucky_clover]` |

`validateCatalog` (nouvelles règles, `InvalidArgumentException`) :
- `requires` présent => liste de 0..8 conditions ; chaque condition tableau ; `type` ∈ `{discovered, upgrade_level}` (constante `Rules::REQUIRE_TYPES`) ; clés exactes selon le type.
- `discovered.plant` : id existant dans `$cat['plants']`. `upgrade_level.upgrade` : id existant dans `$cat['upgrades']`, DIFFERENT de l'amélioration elle-même ; `min` : `int` strict, `1 <= min <= max_level` de l'amélioration référencée (condition impossible => rejet).
- Pas de cycle : graphe orienté (amélioration -> améliorations citées par `upgrade_level`), détection par DFS ; un cycle (y compris A->B->A) => rejet. Une auto-référence est un cycle.
- Garde-fou de cohérence : si la plante cible de l'amélioration (`effect.plant`, ou `mutations[effect.recipe].result` pour une recette) n'est pas `start_discovered`, `requires` DOIT contenir `discovered` sur cette plante (empêche d'exposer une amélioration d'une plante inconnue). Vérifié aussi pour `clover_*` : la plante `start_discovered` n'a pas besoin de la condition.
- Les conditions `discovered` sur une plante `start_discovered` sont tolérées (toujours vraies). Une plante `start_discovered` n'EXIGE PAS de condition `discovered` (clarification qa N3 : `clover_*` n'en ont pas).
- `discovered.plant` doit être découvrable : `start_discovered` OU `result` d'une recette de `mutations` ; sinon rejet (qa N1). Pas de vérification transitive via `upgrade_level` (non requise).
- Garde-fou : une plante cible non `start_discovered` impose une condition `discovered` DIRECTE sur cette plante (pas via `upgrade_level`).
Ajouter un type de condition = une entrée de `REQUIRE_TYPES` + un `case` dans l'évaluateur + la validation ; aucun code par amélioration.

### VII.3 Évaluation (Rules, fonctions pures, sans RNG ni horloge)
```php
Rules::requirementMet(array $cond, GameState $s): bool          // discovered : isset($s->discovered[plant]) ; upgrade_level : ($s->upgrades[upgrade] ?? 0) >= min
Rules::isUnlocked(array $cat, GameState $s, string $upgradeId): bool   // ET de toutes les conditions de requires ; true si requires absent/vide ; false si l'id est inconnu
Rules::isUpgradeVisible(array $cat, GameState $s, string $upgradeId): bool // level > 0 || isUnlocked
```
Règle de maintien : une amélioration de niveau > 0 est TOUJOURS visible, effective (`growSeconds`, `sellValue`, `mutationChanceBp`, `seedChancePct` ne regardent jamais `requires`) et ACHETABLE jusqu'à `max_level`, même si sa condition n'est plus remplie (cas des parties migrées v5). Seul le niveau 0 est conditionné au déblocage. Les conditions étant monotones en jeu normal (découverte et niveaux ne diminuent jamais), le cas ne se produit que par migration/état édité.

### VII.4 Engine : achat
`buyUpgrade` : ordre de contrôle `unknown_upgrade` -> `locked` -> `max_level` -> `insufficient_funds` -> `insufficient_plants`. `locked` = `level === 0 && !Rules::isUnlocked(...)`. Échec => état = tick seul, `409`, aucune modification. Aucun appel RNG nouveau. L'id inconnu reste `unknown_upgrade` (pas de fuite sur l'existence au-delà de `locked`, qui révèle seulement qu'un id valide existe ; accepté).

### VII.5 State public et API
- `State.upgrades` : objet JSON ne contenant QUE les améliorations avec `isUpgradeVisible` vrai, dans l'ordre du catalogue. Format de chaque entrée inchangé (VI.6) : `{name, description, level, max_level, effect_type, target, unit, current, next, next_cost}`. Aucune clé `locked`/`requires`/`unlocked` n'est exposée par amélioration (les conditions ne fuitent pas). Objet vide => `{}` (cast `(object)`), jamais `[]`.
- `target.plant_name` : le nom réel (une amélioration visible implique plante découverte grâce au garde-fou VII.2 ; l'éventuel `???` reste défensif).
- Nouvelle clé racine `locked_upgrades` : `int` = nombre d'améliorations non visibles (indice « next unlock » minimal, sans nom ni condition). 0 quand tout est visible.
- `plants_catalog` : inchangé (VI.6) ; les plantes non découvertes restent `name:'???'`.
- Erreur d'achat : `409 {"ok":false,"error":"locked","message":"This upgrade is locked.","state":State}`. Pas d'autre changement d'API (aucune action nouvelle, `buy_upgrade` inchangé, `seed_gained` inchangé).
- JS : `shop.js` itère uniquement sur `s.upgrades` tel que reçu ; un groupe `shop_up_<plant_id>` est créé si et seulement s'il contient >= 1 amélioration reçue (AUCUN filtre sur `discovered` côté client : amendement qa B1, une amélioration déjà achetée reste visible) ; titre = `target.plant_name` (`???` toléré) ; groupe retiré du DOM quand il n'a plus d'amélioration reçue. Si `locked_upgrades > 0`, une ligne muted « More upgrades will unlock as you progress. » est affichée dans `shop_upgrades` (créée une fois, `hidden` basculé, `textContent`). Les cartes existantes sont mises à jour en place.

### VII.6 Version d'état et migration v5 -> v6
`GameState::VERSION` RESTE 5 : la forme de l'état persistant (money, seeds, plants, discovered, upgrades, grid, cells+origin, mut_last) ne change pas ; `requires`, la visibilité et les textes sont dérivés du catalogue et de l'état, rien de nouveau n'est stocké. Incrémenter la version n'apporterait rien et ajouterait une surface de migration ; `fromArray` accepte toujours `{4,5}` à l'identique. Une partie v5 est donc conservée telle quelle : les niveaux déjà achetés (même `lucky_*` ou `clover_price` sans prérequis rempli) restent visibles et effectifs (VII.3). Une partie v4 est toujours migrée en v5 (VI.4). Conséquence testable : `toArray()['v'] === 5`.

### VII.7 Textes joueur : ANGLAIS exclusivement
Centralisation : côté PHP, les noms/descriptions sont dans `config/*.php` et les erreurs dans `StateView::MESSAGES` ; côté JS, NOUVEAU module `public/js/ui/i18n.js` (dev) exportant un objet gelé `T` (chaînes simples et petites fonctions pures de gabarit, ex. `T.withersIn(hms)`) ; plus aucune chaîne joueur en dur dans les autres modules (`api.js`, `main.js`, `garden.js`, `shop.js`, `menu.js`, `header.js`, `format.js`). `<html lang="en">` (aussi dans la page d'erreur de `shell.php`), `<title>` anglais. Les ids, classes CSS, clés d'API, codes d'erreur et clés localStorage ne changent pas. Documentation et commentaires de code : français autorisé.

**Plantes** (`config/plants.php`) : `clover` -> `Clover` ; `lucky_clover` -> `Four-Leaf Clover`. Inconnue : `???`.
**Améliorations** (`config/upgrades.php`) :
| id | name | description |
|---|---|---|
| `clover_speed` | Clover Fertilizer | Reduces Clover growth time |
| `clover_price` | Clover Price | Increases the sell price of Clover |
| `lucky_price` | Four-Leaf Clover Price | Increases the sell price of Four-Leaf Clover |
| `lucky_speed` | Four-Leaf Clover Fertilizer | Reduces Four-Leaf Clover growth time |
| `lucky_mutation` | Mutation Chance | Increases the chance of Clover mutating into Four-Leaf Clover |
| `lucky_seed` | Seed Chance | Increases the chance of getting a Four-Leaf Clover seed |

**Erreurs** (`StateView::MESSAGES`, texte exact) :
`unknown_plant` Unknown plant. | `not_discovered` Plant not discovered yet. | `cell_out_of_range` Invalid cell. | `cell_occupied` This cell is already occupied. | `cell_empty` This cell is empty. | `wilted` The plant has withered. | `not_mature` The plant is not ripe yet. | `no_seed` You don't have this seed. | `invalid_quantity` Invalid quantity. | `insufficient_funds` Not enough money. | `insufficient_plants` Not enough plants. | `inventory_full` Inventory full. | `unknown_upgrade` Unknown upgrade. | `locked` This upgrade is locked. | `max_level` Maximum level reached. | `bad_request` Invalid request. | `csrf` Invalid security token. Reload the page. | `method_not_allowed` Method not allowed. | `payload_too_large` Request too large. | `unsupported_media_type` Unsupported content type. | `server_error` Internal server error.

**UI (module `T`)** :
- Onglets : `Garden`, `Shop` ; `aria-label` de la barre d'onglets `Sections` ; titre de page (`<title>`) `Mutation Garden` ; h2 de la grille `Garden` ; sections repliables `Seeds`, `Sell`, `Upgrades`.
- Boutons : `Sell`, `Upgrade` ; menu de case : `Harvest`, `Remove`.
- Cartes : `Lv. {n}/{max}` ; effet `{current} -> {next}` ou `{current} (Max)` ; coût `$ {money} + {q} {Plant name}` ; coût au max `Max`.
- Vente : `{name} - ${price} each (stock: {n})`, vide `No plants to sell.`, gain `+${n}`.
- Graines : `{name}: {∞|n}` + ` (Seed chance: {p}%)` ; en-tête : `$ {money}`, `{name}: {n}`.
- Cases : `Withers in HH:MM:SS`, `Withered`, aria-label `Empty cell`, `{name}`, `{name}, ripe`, `{name}, withered`.
- Toasts : `+1 seed` (seed_gained true), `No seed` (false), aucun si null.
- Indice : `More upgrades will unlock as you progress.`
- Erreurs client : 403 `Session expired. Reload the page.` ; réseau `Network error. Please try again.` ; réponse invalide `Unexpected server response.` ; tout message d'erreur serveur est affiché tel que reçu (déjà anglais).
- Unités : `formatEffect` : `seconds` => `HH:MM:SS` ; `bonus_pct` => `+10%` ; `bp` => `5%` ; `pct` => `80%` (le format `10 %` est remplacé par `10%`, convention anglaise). `bp` = `bp/100` avec au plus 2 décimales sans zéros inutiles : `5%`, `5.25%`, `0.01%` (qa N4, tests exacts).

SCHÉMA FIGÉ v6
- dev inventorie TOUTES les chaînes restantes (noscript, bandeau, title, shell.php page d'erreur, api.php, index.php) et les passe en anglais ; si une chaîne manque ici, il l'ajoute à `T` et m'en informe.

### VII.8 Cas limites
- Appel direct `buy_upgrade` d'une amélioration verrouillée : 409 `locked`, état = tick seul, aucun débit.
- Achat qui débloque : `clover_speed` niveau 2 obtenu => la réponse du MÊME achat contient déjà `clover_price` (le state est construit sur l'état final).
- Découverte par mutation pendant un tick : `lucky_*` (niveau 0) apparaissent dans le state de cette même requête.
- Ordre : `locked` testé AVANT `max_level`/`insufficient_*` (un joueur sans fonds ne peut pas deviner l'état de déblocage via un autre code).
- Migration v5 avec `clover_price` niveau 3 mais `clover_speed` niveau 0 : visible, effective, achetable jusqu'à 5.
- `locked_upgrades` = nombre d'entrées du catalogue non visibles ; `upgrades` + `locked_upgrades` = taille du catalogue.
- Catalogue sans `requires` (tests factices) : toutes les améliorations sont débloquées (rétrocompatibilité des catalogues v5), sauf le garde-fou de VII.2 (plante cible non `start_discovered` => `requires` obligatoire : qa met à jour ses catalogues factices concernés).
- `requires` référençant une amélioration absente du state hypothétique : `upgrades[...] ?? 0`.
- Les conditions ne dépendent que de l'état persistant : pas de `now`, pas de RNG.

### VII.9 Tests attendus (qa)
`validateCatalog` : type inconnu, clé en trop/manquante, plante/amélioration inconnue, `min` 0/float/> max_level, auto-référence, cycle A->B->A et longueur 3, > 8 conditions, `requires` non-liste, garde-fou plante cible non découverte. `Rules::isUnlocked`/`isUpgradeVisible` : tableau complet des 6 défauts selon états (lucky découvert ou non, niveaux 0/1/2), ET logique, niveau > 0 visible malgré prérequis non rempli. Engine : `locked` (aucun débit, état = tick), ordre des contrôles, achat qui en débloque un autre, v5 migrée achetable. StateView : sous-ensemble, absence des noms verrouillés dans le JSON complet (`json_encode` ne contient pas « Four-Leaf » avant découverte), `locked_upgrades`, objet `{}`. HTTP : 409 `locked` via POST direct avec message anglais. GameState : `toArray()['v'] === 5`, v5 avec niveaux conservés. Anglais : aucune lettre accentuée ni mot français dans `src/config`, `StateView::MESSAGES`, `public/*.php`, `public/js` (chaînes), `shell.php` ; `lang="en"` ; table exacte des 21 messages ; `node --check` et test pur de `formatEffect`/`formatHMS` ; JS : aucune chaîne joueur hors `i18n.js` (grep).

## VI. Spécification v5

### VI.1 Résumé
1. `buy_seed` supprimé (action, `Engine::buySeed`, `seed_price`, `not_buyable`, section Graines du shop). Le trèfle reste `seed_free` : graine illimitée, jamais stockée, aucun tirage. Pas de graines de départ : la partie ne peut pas être bloquée (trèfle illimité).
2. Récolte : `+1 plante` toujours, PLUS éventuellement `+1 graine` (plantes non `seed_free` seulement), selon l'ORIGINE de la case.
3. Améliorations génériques : 4 types d'effet (`sell_price_pct`, `grow_time_pct`, `mutation_chance_bp`, `seed_chance_pct`), cible `plant` ou `recipe`, calcul unique dans `Rules`.
4. État `v = 5` ; migration v4 -> v5 sans perte.
5. UI : améliorations groupées par plante, carte « effet actuel -> suivant », toast de graine, chance de graine dans la liste des graines.

Attribution inchangée : dev = `public/` et `src/`, qa = `tests/`, architect = `docs/`.

### VI.2 Catalogue
**`config/plants.php`** : retirer `seed_price`. Ajouter `seed_chance` : `int` 1..100 (pourcentage de base de récupérer la graine d'une plante née d'une graine) OU `null`. Règle de `validateCatalog` : `seed_free === true` <=> `seed_chance === null` (cohérence stricte ; clé OBLIGATOIRE). `seed_price` présent => rejeté (clé inconnue de v5).
```php
'clover'       => [... 'seed_free'=>true,  'seed_chance'=>null, ...]   // graine infinie : jamais de tirage, jamais de stock
'lucky_clover' => [... 'seed_free'=>false, 'seed_chance'=>80,   ...]
```
**`config/upgrades.php`** : schéma générique. Clés communes : `name`, `description`, `max_level` (int >= 1), `effect`, `cost` (`['plants'=>[id=>int>0], 'money'=>int>=0]`, coût du niveau n = n * base, inchangé). `effect` = `['type'=>T, <cible>, 'per_level'=>int>=1]` avec la cible dépendant du type :

| type | cible | par niveau | limite (clé au niveau de l'amélioration) | valeur effective |
|---|---|---|---|---|
| `grow_time_pct` | `plant` | -per_level % du temps de base | `min_grow_seconds` (int>=1, OBLIGATOIRE) = plancher | secondes (int) |
| `sell_price_pct` | `plant` | +per_level % du prix de base | aucune (borne = `max_level*per_level <= 1000`, validé) | bonus % (int) |
| `mutation_chance_bp` | `recipe` (id de `mutations`) | +per_level points de base | `max_bp` (int 1..10000, optionnel, défaut 10000) = plafond de chance | bp effectifs (int) |
| `seed_chance_pct` | `plant` (non `seed_free`) | +per_level points de % | `max_pct` (int 1..100, optionnel, défaut 100) = plafond | % effectif (int) |

`validateCatalog` : type connu, cible existante du bon genre (`plant` ou `recipe`), `seed_chance_pct` interdit sur plante `seed_free`, clés de limite du bon type uniquement. Ajouter un effet = un type dans `Rules::EFFECT_TYPES` + une fonction d'évaluation ; aucune amélioration n'a de code propre.

**Les 6 améliorations (valeurs fixées)**
| id | nom | effet | max_level | limite | coût du niveau n |
|---|---|---|---|---|---|
| `clover_speed` (existante, inchangée) | Engrais à trèfle | grow_time_pct clover, 10 | 5 | min_grow_seconds 30 | 2n trèfles + 10n $ |
| `clover_price` | Prix du trèfle | sell_price_pct clover, 10 | 5 | - | 10n trèfles + 20n $ |
| `lucky_price` | Prix du trèfle à 4 feuilles | sell_price_pct lucky_clover, 10 | 5 | - | 2n trèfles à 4 feuilles + 50n $ |
| `lucky_speed` | Engrais du trèfle à 4 feuilles | grow_time_pct lucky_clover, 10 | 5 | min_grow_seconds 90 | 1n trèfle à 4 feuilles + 40n $ |
| `lucky_mutation` | Chance de mutation (trèfle à 4 feuilles) | mutation_chance_bp recipe `clover_sandwich`, 100 | 5 | max_bp 1000 | 3n trèfles à 4 feuilles + 100n $ |
| `lucky_seed` | Chance de graine (trèfle à 4 feuilles) | seed_chance_pct lucky_clover, 5 | 4 | max_pct 100 | 3n trèfles à 4 feuilles + 75n $ |
Trajectoires : lucky_speed 180 -> 162,144,126,108,90 s ; lucky_mutation 500 -> 600..1000 bp ; lucky_seed 80 -> 85,90,95,100 % ; prix : clover 5 $ * (100+10n)/100.
Ordre des entrées dans le fichier = ordre d'affichage dans leur groupe.

### VI.3 Formules (Rules, fonctions pures, calcul générique)
Primitive : `Rules::effectLevels(array $cat, GameState $s, string $type, string $targetKey, string $targetId): array` renvoie la liste des (définition, niveau>0) des améliorations dont `effect.type === $type` et `effect[$targetKey] === $targetId` ; `sum = Σ per_level*level`. Plusieurs améliorations sur la même cible : sommes additives ; limites : on prend la plus stricte parmi celles de niveau > 0 (plancher max, plafond min).
- `Rules::growSeconds` : inchangé (`base*(1 - min(100,sumPct)/100)`, `round()` PHP demi supérieur, puis `max(plancher,1)` ; si `sumPct == 0` => base exacte).
- `Rules::sellBonusPct(cat,s,plant): int` = sum des `sell_price_pct`. `Rules::sellValue(cat,s,plant,qty): int` = `intdiv(base*qty*(100+bonus) + 50, 100)` : arrondi demi supérieur sur le LOT (pas par unité), entiers uniquement. Ex. trèfle +10 %, qty 1 => 6 ; qty 3 => 17 (16,5 -> 17). Résultat clampé à `MAX_MONEY` comme avant. L'appel `sell` utilise cette fonction (le prix de base seul n'est plus utilisé).
- `Rules::mutationChanceBp(cat,s,recipeId): int` = `min(max_bp_effectif, chance_bp_base + sum)` ; `max_bp_effectif` = 10000 si aucune limite active ; jamais < base. Le tirage de mutation utilise cette valeur (succès si `rng(1,10000) <= chance`).
- `Rules::seedChancePct(cat,s,plantId): ?int` : `null` si `seed_free` ; sinon `min(max_pct_effectif, seed_chance_base + sum)` (<= 100).
- `Rules::effectValue(cat, GameState $s, string $upgradeId): int` = valeur effective du TYPE de l'amélioration (colonne « valeur effective » ci-dessus) ; l'état hypothétique `level+1` s'obtient via `$s->with(['upgrades'=>...])`. StateView s'en sert pour `current`/`next`.

### VI.4 État et migration (`GameState::VERSION = 5`)
Cellule : `array{plant:string, planted_at:float, ready_at:float, wilt_at:float, origin:string}` avec `origin` ∈ `seed|mutation` (constantes `Rules::ORIGIN_SEED`, `Rules::ORIGIN_MUTATION`). `Engine::plant` => `seed` ; mutation du tick => `mutation` ; `Rules::newCell(cat,s,plantId,t,origin)` prend l'origine. L'origine est FIGÉE jusqu'à la récolte/retrait ; elle n'est pas modifiée par les améliorations. Une graine récoltée puis replantée donne `origin='seed'`.
`fromArray($raw)` : non-array ou `v` hors `{4,5}` => `new` (états plus anciens ou invalides repartent à neuf). Pour `v` 4 ou 5 : tout le code de validation v4 est réutilisé tel quel (money, plants, discovered, upgrades clampés à `max_level` — les nouvelles améliorations absentes valent 0 —, grille, `wilt_at`, `mut_last`). `seeds` : conservé tel quel (clampé `[0, MAX_COUNT]`, uniquement les plantes `!seed_free`). `origin` : `v === 4` => toujours `seed` (la v4 ne mémorise rien d'exploitable : `planted_at` d'une mutation vaut un `t_k` quelconque, indiscernable d'une plantation) ; `v === 5` => valeur lue si `seed|mutation`, sinon `seed`. `toArray` écrit toujours `v=5`. Une session v4 chargée est donc convertie au premier `load`, puis sauvegardée en v5 (le tick + save de la requête persiste la migration ; `HEAD` ne sauvegarde pas, sans conséquence).
Plantes déjà en place migrées => `seed` : leur récolte tire la graine à `seed_chance`. Assumé.

### VI.5 Engine : ordre des tirages RNG
Rappel : toute action tick d'abord avec le même `now`. Ordre global des appels `rng` dans UNE requête `harvest` :
1. Tirages de mutation du tick, dans l'ordre v4 (pas, case, recette), chacun `rng(1,10000)` ; chance = `Rules::mutationChanceBp` (améliorée).
2. PUIS, seulement si la récolte réussit (toutes validations passées), UN tirage de graine au plus.
Tirage de graine (`Rules::seedRoll` interne à `Engine::harvest`), sur la case avant vidage :
- plante `seed_free` : aucun tirage ; `seed_gained = null`.
- `origin === 'mutation'` : aucun tirage ; graine accordée (100 %).
- `origin === 'seed'` : `p = seedChancePct` ; `p >= 100` => graine sans tirage ; `p <= 0` => pas de graine sans tirage ; sinon UN appel `rng(1, 100)`, succès si `<= p`.
Le tirage a lieu même si l'inventaire de graines est plein ; alors, succès ou non, si `seeds[id] >= MAX_COUNT` la graine est perdue (`seed_gained=false`). `plants[id]+1` est inchangé par la graine. `inventory_full` (plantes) reste testé AVANT tout tirage de graine. Échec de validation => aucun tirage de graine (les tirages de mutation du tick ont eu lieu quand même). Aucune autre action (`plant`, `sell`, `remove`, `buy_upgrade`) n'appelle le RNG hors tick.
`ActionResult` : ajout `public ?bool $seedGained = null` (renseigné uniquement par un harvest réussi : `true|false|null`).
Suppression : `Engine::buySeed`, code d'erreur `not_buyable` (retiré de `StateView::MESSAGES`), `seed_price`.

### VI.6 API
- `buy_seed` retiré de `ApiRequest` : action inconnue => `400 {"ok":false,"error":"bad_request",...}` (le code public reste `bad_request`, comme pour toute action inconnue ; `bad_action` n'est qu'un motif interne éventuel de `Request.php`, jamais exposé). Test : POST `buy_seed` valide en forme => 400 et état inchangé.
- Succès `harvest` : `200 {"ok":true,"state":State,"seed_gained":true|false|null}`. La clé `seed_gained` n'existe QUE pour un harvest réussi ; les autres actions et les GET ne l'ont pas ; un 409 non plus. `null` = plante sans graine (trèfle).
- State : `plants_catalog[id]` : retire `seed_price`, ajoute `seed_chance` (valeur de base, `null` si seed_free ou non découverte), `seed_chance_effective` (`seedChancePct`, `null` si seed_free ou non découverte), `sell_bonus_pct` (int, 0 si non découverte), `sell_price_effective` (float = `base*(100+bonus)/100`, indicatif ; `null` si non découverte). Le gain de vente RÉEL est celui de `sellValue` ; le client l'estime avec la même formule entière `Math.floor((base*qty*(100+bonus)+50)/100)` (indicatif). Cellule : ajout de `origin`.
- `upgrades[id]` : `{name, description, level, max_level, effect_type, target:{kind:'plant'|'recipe', id, plant_id, plant_name}, unit, current, next, next_cost}` ; `plant_id` = plante cible, ou `recipe.result` pour une cible recette (sert au groupement) ; `unit` ∈ `seconds|bonus_pct|bp|pct` ; `current` = valeur effective (VI.3 `effectValue`) au niveau actuel, `next` = au niveau+1 (`null` au max, comme `next_cost`). `grow_seconds_after` supprimé. Nom de plante : `???` si non découverte (le JS cache alors le groupe).

### VI.7 UI
- Shop : plus de section « Graines ». Sections repliables (`<details>`, mêmes règles V.8, ids stables) : `shop_sell`, `shop_upgrades` ; dans `shop_upgrades`, un sous-groupe par plante (`plant_id`, ordre du catalogue) dont la plante est découverte, avec un titre = nom de la plante ; ids repliables `shop_up_<plant_id>` (mémorisés dans la même clé localStorage). Groupes et `<details>` créés une fois, contenu mis à jour en place.
- Carte d'amélioration : nom, description, `Niv. n/max`, ligne d'effet `current -> next` formatée selon `unit` (`seconds` : `HH:MM:SS` via `formatHMS`, ex. `00:01:00 -> 00:00:54` ; `bonus_pct` : `+10 % -> +20 %` ; `bp` : `bp/100` en % avec au plus 2 décimales, sans zéros inutiles, ex. `5 % -> 6 %` ; `pct` : `80 % -> 85 %`) ; au niveau max : `current` + « Max » (pas de flèche) ; coût `next_cost` (plantes + argent) ; bouton désactivé si insuffisant (indicatif, le serveur revalide). Texte via `textContent`.
- Slider de vente : gain prévu = formule entière ci-dessus ; affichage éventuel du prix unitaire effectif.
- Toast après un `harvest` réussi : si `seed_gained === true` « +1 graine » ; `false` « pas de graine » ; `null` aucun toast de graine. Conteneur unique `aria-live="polite"` (`role="status"`), texte via `textContent`, disparaît seul après ~2 s (un nouveau toast remplace le précédent et réarme le délai). Géré dans `main.js`/module `ui/toast.js` (dev), CSS dans `base.css` ou `garden.css`.
- Liste « Graines » du jardin : le trèfle reste « ∞ » ; pour une plante non `seed_free`, afficher en plus `seed_chance_effective` (ex. `Chance de graine : 85 %`) ; `api.js` doit exposer `seed_gained` de la réponse à l'appelant de `act`.
- Menu de case : inchangé (option : indiquer l'origine `mutation` par une classe CSS ; non requis).

### VI.8 Cas limites
- Graine perdue si `seeds[id] == MAX_COUNT` (voir VI.5). `plants` plein => `inventory_full` avant tout tirage.
- Récolte d'une plante mutée dont l'origine `mutation` : 100 % même si `lucky_seed` est à 0 ; les améliorations de graine ne servent qu'aux cases `seed`.
- `seed_chance_pct` à son plafond : pas de tirage. `lucky_seed` niveau 4 = 100 % : `rng` jamais appelé pour la graine.
- Prix : arrondi sur le lot ; `qty` 1..1000 inchangé ; `sell` d'une plante non découverte => `unknown_plant`/`insufficient_plants` comme avant.
- Mutation : `mutationChanceBp` appliqué au MOMENT du pas ; en rattrapage, tous les pas utilisent le niveau actuel d'amélioration (la grille et les niveaux ne changent qu'entre ticks, le tick précède l'action d'achat) ; donc acheter `lucky_mutation` n'influence jamais rétroactivement des pas déjà échus.
- Améliorations ne modifient jamais les cases déjà plantées (`ready_at`, `wilt_at`, `origin` figés).
- Graines v4 héritées (lucky_clover > 0) : conservées et plantables ; elles ne peuvent plus être achetées.
- Session v3 ou antérieure, ou état invalide : repart à neuf.
- Un catalogue factice de test peut omettre `seed_chance` ? NON : clé obligatoire (qa met à jour ses catalogues factices : `seed_free:true` => `seed_chance:null`).
- Anti-triche : le client n'envoie rien de plus ; `seed_gained`, prix et chances viennent du serveur.

### VI.8b Précisions (revue qa/dev)
- Pas d'impasse : le trèfle est gratuit et illimité ; la mutation reste possible depuis un état neuf (`chance_bp` de base 500 > 0, aucun effet ne la réduit) ; le trèfle à 4 feuilles ne s'obtient que par mutation, puis ses graines par récolte (100 % si muté).
- Sommes puis un seul plafonnement ; `sellValue` = un seul arrondi final sur le lot, aucun arrondi intermédiaire (calcul entier) ; résultat <= `MAX_MONEY` ; `current`/`next` de StateView respectent les mêmes plafonds.
- Nom du champ d'origine : `origin` (pas de booléen `mutated`). Unité du tirage de graine : pourcentage entier `rng(1,100)` (pas de bp) ; unité du tirage de mutation : `rng(1,10000)`.
- `Rules::newCell` pose `origin` (aussi au rattrapage) ; valeur absente/hostile à la lecture => `seed`.
- Seuls les anciens codes sont retirés (`not_buyable`) ; aucun nouveau code d'erreur n'est ajouté, donc aucun nouveau message FR. Les toasts sont des textes fixes côté client (`textContent`).

- Amendements qa (B1, B2, N2, N5) : `validateCatalog` borne `sell_price <= 1_000_000_000` (donc `base*1000*1100` tient dans un int64, `sellValue` ne passe jamais en float ; clampé ensuite à `MAX_MONEY`). `fromArray` teste `($raw['v'] ?? null) === 4 || === 5` en ENTIER strict : `4.0`, `'4'`, `'5'`, `true` => état neuf. `origin` non-string ou hors `{seed,mutation}` => `seed`, y compris à v=5. Graines v4 d'une plante `seed_free` ou inconnue : ignorées à la migration. Graine tirée avec succès mais perdue (`seeds[id] == MAX_COUNT`) : un appel `rng(1,100)` consommé, `seed_gained=false` (comportement figé). Deux améliorations sur la même recette/plante : sommes additives, limite la plus stricte, jamais sous la base.

### VI.9 Tests attendus (qa) [fin de la section VI : marqueur de gel ci-dessous]
Rules : `sellValue` (qty 1/3, +0/+10/+50 %, demi supérieur, lot vs unité), `mutationChanceBp` (base, niveaux, plafond `max_bp` avec catalogue factice per_level fort), `seedChancePct` (80->100, plafond, seed_free null), `growSeconds` lucky 162..90, plancher ; `effectLevels` additif + limite la plus stricte ; `validateCatalog` (seed_chance/seed_free incohérents, `seed_price` présent, type/cible/limite invalides). Engine : ordre RNG (mutations puis graine ; RNG scripté vérifiant le nombre d'appels et les bornes `(1,10000)` puis `(1,100)`), origine mutation => 0 tirage + graine, `seed` à 80 : `rng` renvoie 80 => oui, 81 => non, 100 % => 0 tirage, seed_free => 0 tirage et `null`, graines à MAX_COUNT, échec de harvest => pas de tirage de graine, achats des 5 nouvelles améliorations (coûts n=1..max, `max_level`, fonds/plantes). GameState : migration v4 (argent, plantes, graines, découvertes, niveaux, grille, `wilt_at`, `mut_last` conservés ; `origin='seed'` ; nouvelles améliorations à 0), v5 aller-retour avec `origin`, `origin` invalide => `seed`, v3/invalide => neuf. HTTP : `buy_seed` => 400 ; `harvest` réussi contient `seed_gained` bool/null ; absent sur autres actions ; StateView : champs VI.6. JS (node) : `node --check` de chaque module, formatage `current -> next` par `unit` si fonction pure exportée.

Précisions de gel : `GameState::with()` existe déjà (à réutiliser) ; `origin` est exposé dans les cellules du State ; `seed_gained` n'est ajouté par api.php que pour un harvest réussi.

SCHÉMA FIGÉ v5

---
> Note v4 (historique, la section VI prime) : la section V prime sur les sections 1 à 11 (v3). Là où elles se contredisent (version d'état, intervalle de mutation, format des cellules, State public, nom de la plante 2, UI du shop), seule la section V fait foi. Le reste de la v3 (HTTP, CSRF, CSP, API, validations, ordre tick-puis-action, RNG/now injectés) est inchangé.

## V. Spécification v4

### V.1 Résumé des changements
1. Cellule : ajout de `wilt_at` ; statut dérivé `growing` / `mature` / `wilted`. Une plante mûre fane `wilt_seconds` après `ready_at` (par plante, catalogue, défaut 600 s). Une plante fanée reste en case ; `harvest` => erreur `wilted` ; `remove` marche toujours.
2. Mutation : plante 2 = « Trèfle à 4 feuilles » (id `lucky_clover` inchangé). Test toutes les 60 s, 5 %, un seul test par case vide et par pas. Parents = mûrs ET non fanés à l'instant du pas. Détection par offsets relatifs, indépendante de la taille de grille.
3. État `v = 4` (repart à neuf si `v !== 4`).
4. State public : `status`, `wilt_at`, `server_time` ; le client calcule les comptes à rebours HH:MM:SS.
5. UI : compte à rebours sur chaque plante ; shop : vente par slider, sections repliables mémorisées en localStorage.
6. Chasse au bug « jamais de mutation » (V.8).

### V.2 Attribution
dev = `public/` et `src/` ; qa = `tests/` ; architect = `docs/`. Nouveaux fichiers dev : `src/config/settings.php`, `public/js/ui/format.js` (formatHMS), `public/js/ui/collapse.js` (sections repliables), `public/css/` (ajouts dans les fichiers existants). Toute modification de contrat passe par l'architecte.

### V.3 Catalogue
- `config/plants.php` : chaque plante ajoute **`wilt_seconds`** (int > 0, OBLIGATOIRE ; `validateCatalog` le contrôle). Défaut pour les deux plantes : `600`. `lucky_clover.name = 'Trèfle à 4 feuilles'`.
- Nouveau `config/settings.php` => `$cat['settings'] = ['mutation_interval' => 60, 'max_mutation_steps' => 360]` (ints >= 1). Clé `settings` OPTIONNELLE dans `$cat` (les catalogues factices des tests peuvent l'omettre) : accès via `Rules::mutationInterval(array $cat): int` = `$cat['settings']['mutation_interval'] ?? Rules::MUTATION_INTERVAL` (constante = 60) et `Rules::maxMutationSteps(array $cat): int` (défaut `Rules::MAX_MUTATION_STEPS` = 360, soit 6 h de rattrapage). `validateCatalog` valide `settings` s'il est présent. Justification : intervalle déclaratif et testable avec d'autres valeurs, sans toucher aux recettes.
- `config/mutations.php` : recette inchangée sauf sémantique : `'pattern' => ['kind'=>'sandwich','plant'=>'clover','mature'=>true]` ; `mature:true` signifie désormais « mûr ET non fané à l'instant du test » ; `mature:false` signifie « la plante est présente » (tout statut).

### V.4 État (`GameState::VERSION = 4`)
Cellule : `array{plant:string, planted_at:float, ready_at:float, wilt_at:float}`. FIGÉS à la plantation / mutation : `ready_at = t + growSeconds`, `wilt_at = ready_at + wilt_seconds(plante)`. Les améliorations n'affectent que les plantations suivantes ; `wilt_seconds` n'est pas améliorable.
Statuts, intervalles semi-ouverts, `Rules::status(?array $cell, float $now): ?string` (null si case vide) :
- `growing` : `now < ready_at`
- `mature` : `ready_at <= now < wilt_at`
- `wilted` : `now >= wilt_at`
`Rules::isMature($cell,$now)` = statut `mature` (donc FALSE si fanée) ; ajouter `Rules::isWilted`. `wilt_seconds >= 1` garantit `wilt_at > ready_at` (fenêtre non vide).

**Horloge de mutation : GLOBALE** (`mutLast`, float, comme en v3), pas par case. Justification : la grille est constante entre deux ticks (toute action tick d'abord), donc une horloge globale à pas fixes `t_k = mutLast + k*interval` donne un rattrapage déterministe sans état par case ; une horloge par case obligerait à la remettre à zéro à chaque plant/remove/mutation et ajouterait une surface de migration. Conséquence assumée : la phase des tests est celle de l'horloge globale, pas celle de la maturité des parents (le premier test suit la maturité d'au plus 60 s).

`fromArray` : `v !== 4` ou non-array => `new` (MIGRATION : on repart à neuf, assumé ; pas de conversion v3). Pour chaque cellule : mêmes contrôles qu'en v3 (`planted_at <= now`, `ready_at` dans `[planted_at, now + grow_seconds de base]`) PLUS `wilt_at` is_int/is_float fini, clampé dans `[ready_at, ready_at + wilt_seconds(plante)]` ; `wilt_at` absent/invalide => case vidée. `mutLast > now` => `now`.

### V.5 Règles de géométrie (relatives, sans liste de cases)
Coordonnées `row = intdiv(idx, size)`, `col = idx % size`. Constante `Rules::SANDWICH_AXES = [[[-1,0],[1,0]], [[0,-1],[0,1]]]` (paires d'offsets `(dRow,dCol)` : axe vertical puis horizontal ; jamais de diagonale). Fonction pure :
```php
Rules::neighborAt(int $size, int $idx, int $dRow, int $dCol): ?int   // null si (row+dRow, col+dCol) hors [0,size) ; PAS de repliement de ligne
```
(`neighbors()` v3 supprimée.) `patternMatches` : case `idx` vide ET il existe un axe dont les DEUX voisins existent, contiennent `pattern.plant`, et (si `mature`) sont `mature` à `$t` au sens V.4. Aucun numéro de case ni taille 3 en dur dans `Rules`/`Engine` ; `gridSize` vient de l'état. Vérifié par qa sur 1×1, 2×2, 3×3, 4×4, 5×5. Exemple 3×3 `[[1,2,3],[4,5,6],[7,8,9]]` : trèfles en 1,3,7,9 (cases 0,2,6,8) => testées 2,4,6,8 (idx 1,3,5,7) ; 5 (idx 4) NON testée.

### V.6 Tick / mutations v4 (rattrapage par fenêtres)
`I = mutationInterval`, `M = maxMutationSteps`.
1. `now` non fini => `$s` inchangé ; `now < mutLast` => `mutLast = now`, aucune mutation. `steps = floor((now - mutLast)/I)` ; `< 1` => inchangé.
2. `newLast = mutLast + steps*I` (le reste fractionnaire est conservé). On traite `k = max(1, steps-M+1) .. steps` en ordre croissant ; `t_k = mutLast + k*I`.
3. Pour chaque `t_k`, sur un instantané de la grille au début du pas : pour chaque case vide (row-major), pour chaque recette (ordre de définition) : si `patternMatches(..., $t_k)` alors UN SEUL appel `rng(1,10000)` ; succès si `<= chance_bp` => la case reçoit `{plant:result, planted_at:t_k, ready_at:t_k+grow, wilt_at:ready_at+wilt_seconds}`, `discovered[result]=true`, plus d'autres recettes pour cette case ce pas. Une case dont deux axes sont valides reçoit donc UN seul tirage par pas.
4. **Fenêtres exactes** : la validité d'un parent à `t_k` est jugée sur SES PROPRES `ready_at` et `wilt_at` (`ready_at <= t_k < wilt_at`). Un parent devenu mûr au milieu de l'absence ne compte qu'à partir du premier `t_k >= ready_at` ; un parent fané ne compte plus à partir du premier `t_k >= wilt_at`. Aucun plafond global ne remplace ce test. Exemple : trèfles A (fenêtre [100,700)), B ([130,730)), pas à 60,120,180,... => tests valides uniquement pour t dans [130,700) soit 180,240,...,660 (t=120 exclu : B pas mûr ; t=720 exclu : A fané).
5. Les cases remplies pendant un pas n'agissent qu'aux pas suivants (instantané). Ordre des appels rng contractuel : (pas, case, recette) croissants ; zéro appel si aucun motif.
6. Correct car : la grille ne change qu'entre ticks par action, et `ready_at`/`wilt_at` sont dans les données de cellule.

Engine : `harvest` : `cell_out_of_range` -> `cell_empty` -> `not_mature` (statut growing) -> `wilted` (statut wilted) -> `inventory_full`. `remove` : inchangé, valable sur fanée. `plant` sur case occupée par une fanée => `cell_occupied`. Nouveau code d'erreur `wilted`, message FR « La plante est fanée. » (ajouté à `StateView::MESSAGES`). La vente n'est pas affectée (les plantes récoltées ne fanent pas).

### V.7 State public (`StateView::build`) et API
Cellule non vide : `{"plant","planted_at","ready_at","wilt_at","progress","status","mature"}` avec `status` ∈ `growing|mature|wilted` ; `mature` = `status==='mature'` (conservé pour compat) ; `progress` = avancement de POUSSE dans [0,1] (1 si mûre ou fanée). Racine : `server_time` = le `now` injecté (float, source unique de la requête). `plants_catalog[id]` ajoute `wilt_seconds` (`null` si non découverte). Aucune autre route/action nouvelle ; `sell` inchangé (`qty` 1..1000).
Le client calcule `offset = server_time - Date.now()/1000` à CHAQUE réponse, puis `serverNow() = Date.now()/1000 + offset` ; pas de dérive cumulée car recalibré à chaque réponse (poll 5 s) ; la latence réseau (< ~1 s) est tolérée, l'affichage est clampé à `00:00:00` en attendant la confirmation serveur.

### V.8 UI
- `format.js` : `formatHMS(seconds:number): string` pur : `s = max(0, ceil(seconds))` (NaN/non fini => 0), `HH:MM:SS` zéro-paddé, heures non plafonnées (`100:00:00` possible). Ex. 0 => `00:00:00`, 59.2 => `00:01:00`... (ceil), 3661 => `01:01:01`.
- Case `growing` : barre + texte `HH:MM:SS` = `ready_at - serverNow()`. Case `mature` : classe `mature`, texte « Fane dans HH:MM:SS » = `wilt_at - serverNow()`. Case `wilted` : classe `wilted` (visuel distinct), texte « Fanée », barre vide/grisée. Texte via `textContent`, mise à jour toutes les 250 ms sans reconstruire les nœuds. Quand un compte à rebours atteint 0, UN `refresh` serveur (garde anti-boucle par clé `i:événement:horodatage`) ; le statut n'est changé que par la réponse serveur.
- Menu de case : `growing` => Harvest désactivé ; `mature` => Harvest actif ; `wilted` => seulement « Enlever » (pas d'entrée Harvest). Le serveur revalide.
- Shop, section « Vendre » : UNE ligne par plante dont `plants[id] >= 1` : nom, `<input type="range" min=1 max=min(stock,1000) step=1>`, nombre choisi (`<output>`/span, `textContent`), gain prévu = `sell_price * qty` (affichage indicatif, le serveur calcule), bouton « Vendre » => `act('sell', {plant, qty})`. Défaut : `qty` = 1. Les lignes sont créées une fois par plante et MISES À JOUR EN PLACE aux rafraîchissements (max, textes) pour ne pas interrompre un glissement ; la valeur est conservée et re-clampée à `[1, max]` ; une ligne disparaît quand le stock tombe à 0. Si `max` = 1 le slider reste affiché (min=max).
- Sections repliables : « Graines » (shop), « Vendre », « Améliorations », et par cohérence la liste « Graines » du jardin. Implémentation : `<details>`/`<summary>` natifs (accessibles au clavier, sans JS requis) ; ids de section stables : `garden_seeds`, `shop_seeds`, `shop_sell`, `shop_upgrades`. État mémorisé dans `localStorage['jdm.collapse.v1']` = JSON `{id:boolean(open)}` ; chaque lecture/écriture dans try/catch (stockage indisponible => défaut tout ouvert, l'UI marche) ; JSON invalide ou valeurs non booléennes ignorés. Les `<details>` sont créés UNE fois ; les rendus ne remplacent que leur contenu interne (sinon l'état ouvert/fermé et le slider seraient perdus). Écoute de l'événement `toggle`. Pas de `innerHTML`, pas de style inline.
- Nom affiché de la plante 2 : « Trèfle à 4 feuilles » (vient du catalogue).

### V.9 Bug « aucune mutation » : pistes à vérifier (qa + dev, correction dans la v4)
Contrôle exigé : test d'intégration avec le VRAI catalogue (`Boot::catalog()`), RNG scripté à 1, temps simulé, scénario « deux trèfles H/V mûrs, case vide au milieu, now avancé de 61 s » => la case mute ; puis scénario complet via `SessionStateStore`/`ArrayStateStore` (load -> tick -> save -> load) pour détecter une perte d'état. Pistes : (a) JS : `dragging` reste vrai si l'élément dragué est retiré du DOM avant `dragend` (renderSeeds rebuild) => `renderGarden` retourne tôt et les mutations n'apparaissent jamais à l'écran ; aussi `tickBars` suspendu ; (b) GET ne persiste pas ou `mutLast` réinitialisé par `fromArray`/`new` à chaque requête (store/session) ; (c) condition de maturité mal évaluée aux instants de pas (ex. `t >= ready_at` sur un `t` toujours antérieur à cause d'un `mutLast` mal avancé) ; (d) clamp de `fromArray` qui avance/recule `ready_at` ; (e) rendu d'une plante apparue par mutation (cellEls, nom, classe) ; (f) cause de gameplay : en v3 les parents n'avaient aucune fenêtre et le joueur les récolte dès la maturité ; la fanaison v4 rend la fenêtre de 10 min, ce qui n'est pas un bug mais à documenter. Chaque cause trouvée est consignée par dev/qa dans leur rapport et couverte par un test de non-régression (qa).

### V.10 Tests attendus (qa)
Unitaires : `status` aux bornes exactes (`ready_at-ε`, `ready_at`, `wilt_at-ε`, `wilt_at`) ; harvest fanée => `wilted` (état inchangé), remove fanée OK ; `neighborAt`/`patternMatches` sur 1×1..5×5 (bords sans repliement : col 0 gauche et dernière col droite ne voisinent pas la ligne précédente/suivante), diagonales rejetées, exemple utilisateur 3×3 ; un seul `rng` par case même avec H et V valides ; intervalle 60 s (aucun tirage à 59,9 s) ; rattrapage par fenêtres (exemple V.6.4, parent fané au milieu, parent mûri au milieu, parent retiré avant tick, plafond M, horloge reculée) ; `settings` factice (interval 5) ; `fromArray` v3 => neuf, `wilt_at` hostile ; `validateCatalog` : `wilt_seconds` manquant/0/float/négatif ; StateView : `status`, `wilt_at`, `server_time`, `wilt_seconds`, nom « Trèfle à 4 feuilles » ; HTTP : 409 `wilted`. JS (si node dispo) : `node --check` de chaque module, test pur de `formatHMS`. Les tests lisent le catalogue réel ET des catalogues factices.

### V.11 Précisions finales
Une plante fanée occupe sa case jusqu'à `remove` ; l'UI affiche « Fanée » + classe `wilted`. dev réarme `dragging` sur dragend/drop/pointerup/visibilitychange. Indice UI sur la condition de mutation : optionnel.

Amendements issus de la revue qa (exigences, le gel reste valide) :
- localStorage : l'ACCÈS à `window.localStorage` (getter) est lui-même dans le try/catch ; `JSON.parse` renvoyant null/tableau/nombre => ignoré.
- `dragging` : `renderGarden` met TOUJOURS `lastState` à jour ; `dragging` ne doit jamais geler `tickBars` ni le rendu durablement : remis à false sur dragend, drop (document), pointerdown, visibilitychange, et à chaque réponse serveur si aucun drag réel n'est en cours.
- `fromArray` : `wilt_at` clampé dans `[ready_at + 1, ready_at + wilt_seconds]` (fenêtre jamais vide).
- Migration v3 -> v4 : repart à neuf, ASSUMÉ (argent v3 perdu).
- `mature:false` : une plante fanée compte comme « présente » (documenté).
- Slider : `max=min(stock,1000)`, valeur re-clampée à chaque rendu, ligne retirée à stock 0. Garde anti-boucle du refresh JS conservée (pas de nouvel essai avant le poll de 5 s).
- Tests : utiliser des multiples exacts de l'intervalle (flottants).

SCHÉMA FIGÉ v4

---
## Sections v3 (historiques ; V prime en cas de conflit)

PHP 8.3 natif, JS statique (modules ES), CSS, sans BDD, sans Composer. `declare(strict_types=1);` partout en PHP.
v3 remplace la logique clicker de la v2. La couche sécurité/HTTP de la v2 est conservée (CSRF par session, session durcie, en-têtes, validation stricte, `StateStore`, `now` injecté, logique pure). Les points v2 conservés sont rappelés en section 9.

Principe : le **serveur est maître de tout l'état**. Le JS affiche et envoie des actions ; il ne calcule rien de métier (il n'extrapole que la barre de progression à partir de `ready_at`/`server_time`, purement visuel). Après chaque action, le JS remplace son état par celui renvoyé par le serveur.

## 1. Arborescence et propriétaires
```
public/                      [dev]  racine web (php -S localhost:8000 -t public)
  index.php                  [dev]  GET/HEAD : coquille HTML (onglets, conteneurs, meta csrf, <script type=module>). Aucune logique de jeu
  api.php                    [dev]  API JSON (GET état, POST action)
  css/base.css layout.css garden.css shop.css   [dev]
  js/main.js                 [dev]  point d'entrée : init, onglets, boucle de rafraîchissement
  js/api.js                  [dev]  fetch JSON + CSRF + file d'attente séquentielle
  js/store.js                [dev]  état client (copie du dernier état serveur), abonnements
  js/ui/dom.js               [dev]  helpers createElement/textContent (jamais innerHTML avec des données)
  js/ui/header.js            [dev]  argent + compteurs de plantes
  js/ui/garden.js            [dev]  grille, liste de graines, drag-and-drop, barres de progression
  js/ui/menu.js              [dev]  menu contextuel de case
  js/ui/shop.js              [dev]  graines, ventes, améliorations
src/                         [dev]
  bootstrap.php              [dev]  strict_types + require_once uniquement (pas de session/header)
  config/plants.php          [dev]  définitions de plantes (données pures)
  config/mutations.php       [dev]  recettes de mutation (données pures)
  config/upgrades.php        [dev]  améliorations (données pures)
  Game/Rules.php             [dev]  constantes + fonctions pures (temps de pousse, coûts, motifs, validateCatalog)
  Game/GameState.php         [dev]  état versionné (v3), toArray/fromArray validés
  Game/Engine.php            [dev]  actions pures
  Game/ActionResult.php      [dev]  résultat d'action (remplace BuyResult)
  Http/Csrf.php Flash(supprimé) StateStore.php ArrayStateStore.php SessionStateStore.php  [dev]
  Http/Boot.php              [dev]  Boot::session(), Boot::headers(string $contentType) partagés par index.php et api.php
  Http/ApiRequest.php        [dev]  lecture/validation stricte du corps JSON -> action typée
  View/StateView.php         [dev]  GameState + catalogue + now -> tableau JSON public (section 6)
  View/shell.php             [dev]  HTML de la coquille (échappement `e()`)
tests/                       [qa]   run.php, tests unitaires (Rules/Engine/GameState/ApiRequest/StateView), tests HTTP
docs/ARCHITECTURE.md         [architect]
```
Règles : `src/Game/*` n'utilise ni `$_SESSION`, ni `$_POST`, ni `time()`/`microtime()`, ni `random_int` direct (RNG injecté), ni echo. Accès `$_SESSION` uniquement dans `public/*.php` et `SessionStateStore`. `Flash` et `View/render.php` de la v2 sont supprimés. Namespaces `Game\`, `Http\`, `View\`. Le catalogue (plants/mutations/upgrades) est passé en paramètre `array $cat` aux fonctions : testable avec des données factices.

## 2. Catalogue (données séparées de la logique)
`$cat = ['plants'=>array, 'mutations'=>array, 'upgrades'=>array]` chargé depuis les trois fichiers `config/`. Ids : `/\A[a-z][a-z0-9_]{0,31}\z/` (`Rules::ID_REGEX`). `Rules::validateCatalog(array $cat): void` lève `InvalidArgumentException` (ids, types, valeurs finies et > 0, références croisées existantes, kind de motif connu, exactement une plante `start_discovered`).

### config/plants.php
```php
return [
  'clover' => [                       // id technique
    'name'             => 'Trèfle',
    'grow_seconds'     => 60,         // int > 0, base (avant améliorations)
    'sell_price'       => 5,          // int >= 0
    'seed_free'        => true,       // true => graine illimitée et gratuite (aucun stock, aucun achat)
    'seed_price'       => null,       // int|null : prix d'achat en shop ; null = non vendue
    'start_discovered' => true,
  ],
  'lucky_clover' => [
    'name' => 'Trèfle chanceux', 'grow_seconds' => 180, 'sell_price' => 40,
    'seed_free' => false, 'seed_price' => 25, 'start_discovered' => false,
  ],
];
```
### config/mutations.php (recettes déclaratives)
```php
return [
  'clover_sandwich' => [
    'result'    => 'lucky_clover',     // plante produite
    'chance_bp' => 500,                // points de base sur 10000 => 5 %
    'pattern'   => ['kind' => 'sandwich', 'plant' => 'clover', 'mature' => true],
  ],
];
```
Seul le `kind` `sandwich` existe : case cible VIDE dont les deux voisines opposées (gauche+droite OU haut+bas, jamais diagonale) contiennent chacune la plante `plant` (mûre si `mature`). Les voisines doivent être DANS la grille (pas de repliement aux bords). Ajouter un kind = ajouter une fonction dans `Rules::patternMatches` + l'autoriser dans `validateCatalog`.
### config/upgrades.php
```php
return [
  'clover_speed' => [
    'name' => 'Engrais à trèfle', 'description' => 'Réduit le temps de pousse du Trèfle',
    'effect'    => ['type' => 'grow_time_pct', 'plant' => 'clover', 'per_level' => 10], // -10 % du temps de base par niveau
    'max_level' => 5,
    'min_grow_seconds' => 30,                                   // plancher
    'cost'      => ['plants' => ['clover' => 2], 'money' => 10], // coût du niveau n = n * (valeurs) : (2n) trèfles + (10n) $
  ],
];
```
Types d'effet : seul `grow_time_pct` pour l'instant (extensible via `Rules`).

## 3. État (GameState, `v = 3`)
`final class GameState` à propriétés `public readonly`, immuable (les actions renvoient une nouvelle instance).
```php
public int   $money;                 // 0..MAX_MONEY
public array $seeds;                 // array<string,int> graines possédées (plantes avec seed_free : jamais stockées)
public array $plants;                // array<string,int> plantes récoltées
public array $discovered;            // array<string,true> ids découverts
public array $upgrades;              // array<string,int> niveau par amélioration, 0..max_level
public int   $gridSize;              // 3 (Rules::DEFAULT_GRID_SIZE) ; clamp 1..Rules::MAX_GRID_SIZE (8)
public array $cells;                 // list<null|array{plant:string, planted_at:float, ready_at:float}>, longueur gridSize², index = row*gridSize + col
public float $mutLast;               // dernier instant de pas de mutation traité (timestamp unix float)
static GameState::new(array $cat, float $now): self;   // money 0, grille vide, découvertes = start_discovered, mutLast = now
public function toArray(): array;                      // clés : v,money,seeds,plants,discovered,upgrades,grid_size,cells,mut_last
static GameState::fromArray(mixed $raw, array $cat, float $now): self;
```
`fromArray` : non-array ou `v !== 3` => `new` (pas de migration, repart à neuf). Uniquement `is_int`/`is_float` (pas de strings numériques) ; NaN/INF/négatif => défaut ; compteurs clampés `[0, MAX_COUNT]`, `money` `[0, MAX_MONEY]` ; ids inconnus ignorés, manquants = 0 ; `upgrades[id]` clampé à `max_level` ; plantes `start_discovered` toujours découvertes ; plante en grille inconnue => case vidée ; `cells` de longueur ≠ gridSize² => toutes vides ; `planted_at > now` => `now` ; `ready_at` clampé à `<= now + grow_seconds de base` (protège d'une horloge reculée) et `>= planted_at` ; `mutLast > now` => `now`.
Clé de session : `game`, `csrf` (plus de `flash`). Un jeton CSRF par session, sans rotation.

## 4. Règles (Rules.php, fonctions pures)
Constantes : `DEFAULT_GRID_SIZE=3`, `MAX_GRID_SIZE=8`, `MUTATION_INTERVAL=10` (s), `MAX_MUTATION_STEPS=360` (rattrapage max 1 h), `MAX_QTY=1000` (par requête), `MAX_COUNT=1000000`, `MAX_MONEY=1000000000000`.
```php
Rules::growSeconds(array $cat, GameState $s, string $plantId): int
   // base ; pour chaque amélioration grow_time_pct ciblant la plante : base*(1 - per_level*level/100), arrondi round(), puis max(plancher min_grow_seconds, 1). Plusieurs améliorations : on additionne les pct (somme bornée à 100).
   // Défauts : 60 -> 54, 48, 42, 36, 30 (niveaux 1..5)
Rules::upgradeCost(array $upDef, int $nextLevel): array{money:int, plants:array<string,int>}   // nextLevel (1-based) * coût de base
Rules::isMature(?array $cell, float $now): bool         // cell !== null && now >= ready_at
Rules::cellIndex(int $size, int $row, int $col): int ; Rules::neighbors(int $size, int $idx): array
Rules::patternMatches(array $pattern, GameState|array $cells, int $size, int $idx, float $t): bool  // ex. sandwich ; $idx doit être vide
Rules::mutationCandidates(array $cat, array $cells, int $size, float $t): list<array{cell:int,recipe:string}>   // pur : cases vides + recettes dont le motif est satisfait à l instant $t, ordre (case, recette) croissant ; c est la liste sur laquelle tick tire un rng par entrée
Rules::validateCatalog(array $cat): void
```
Maturité : `now >= ready_at` (>=). `ready_at` est FIGÉ à la plantation (`now + growSeconds` au moment du plant) ; une amélioration achetée plus tard n'affecte que les plantations suivantes.

## 5. Engine (pur, retourne un nouvel état ; RNG et `now` injectés)
```php
final class ActionResult { public function __construct(public GameState $state, public bool $ok, public ?string $error = null) {} }
// $rng : ?callable(int $min, int $max): int  — null => 'random_int'. Contrat : appelé uniquement par tick.
Engine::tick(GameState $s, array $cat, float $now, ?callable $rng = null): GameState
Engine::plant(GameState $s, array $cat, float $now, string $plantId, int $cell, ?callable $rng = null): ActionResult
Engine::harvest(GameState $s, array $cat, float $now, int $cell, ?callable $rng = null): ActionResult
Engine::remove(GameState $s, array $cat, float $now, int $cell, ?callable $rng = null): ActionResult
Engine::sell(GameState $s, array $cat, float $now, string $plantId, int $qty, ?callable $rng = null): ActionResult
Engine::buySeed(GameState $s, array $cat, float $now, string $plantId, int $qty, ?callable $rng = null): ActionResult
Engine::buyUpgrade(GameState $s, array $cat, float $now, string $upgradeId, ?callable $rng = null): ActionResult
```
**Ordre** : toute action commence par `tick($s,$cat,$now,$rng)` avec le MÊME `now`, puis applique l'action sur l'état tické. En cas d'échec, `state` = résultat du tick seul (jamais d'effet partiel) et `ok=false`.

### Validation (ordre de contrôle, premier échec gagne)
- `plant` : plante inconnue `unknown_plant` ; non découverte `not_discovered` ; `cell` hors `[0, gridSize²)` `cell_out_of_range` ; case occupée `cell_occupied` ; si `!seed_free` et `seeds[id] < 1` `no_seed`. Succès : -1 graine (sauf `seed_free`), case = `{plant, planted_at:now, ready_at: now + growSeconds}`.
- `harvest` : `cell_out_of_range` ; case vide `cell_empty` ; non mûre `not_mature` ; `plants[id] >= MAX_COUNT` `inventory_full`. Succès : `plants[id]+1`, case vidée. Double harvest => le 2e échoue en `cell_empty`.
- `remove` : `cell_out_of_range` ; `cell_empty` ; succès : case vidée, rien récupéré (plante mûre ou non).
- `sell` : `unknown_plant` ; `qty` hors `[1, MAX_QTY]` `invalid_quantity` ; `plants[id] < qty` `insufficient_plants`. Succès : `money += sell_price*qty` (clamp `MAX_MONEY`).
- `buySeed` : `unknown_plant` ; non découverte `not_discovered` ; `seed_free` ou `seed_price === null` `not_buyable` ; `invalid_quantity` ; `money < prix*qty` `insufficient_funds` ; `seeds[id]+qty > MAX_COUNT` `inventory_full`.
- `buyUpgrade` : `unknown_upgrade` ; niveau >= max `max_level` ; `money` insuffisant `insufficient_funds` ; plantes insuffisantes `insufficient_plants`. Succès : débit argent + plantes du coût du niveau `level+1`, `upgrades[id]++`.
Codes d'erreur complets : `unknown_plant not_discovered cell_out_of_range cell_occupied cell_empty not_mature no_seed not_buyable invalid_quantity insufficient_funds insufficient_plants inventory_full unknown_upgrade max_level`.

### Tick et mutations (rattrapage rétroactif déterministe)
1. `now < mutLast` (horloge reculée) ou `now` non fini : `mutLast = now`, aucune mutation. Sinon `steps = floor((now - mutLast) / MUTATION_INTERVAL)`.
2. Si `steps > MAX_MUTATION_STEPS` : on ne traite que les `MAX_MUTATION_STEPS` DERNIERS pas (instants `t_k = mutLast + k*10`, k jusqu'à `steps`) ; puis `mutLast = mutLast + steps*10` dans tous les cas (le reste fractionnaire est conservé : pas de dérive, pas de pas perdu). Les pas anciens au-delà du plafond sont abandonnés.
3. Pour chaque pas `t` en ordre croissant, sur un **instantané de la grille au début du pas** : pour chaque case `idx` en ordre croissant (row-major) VIDE, pour chaque recette en ordre de définition : si `patternMatches(...)` alors **un seul** appel `rng(1, 10000)` ; succès si `<= chance_bp`. Au premier succès sur cette case : case = `{plant: result, planted_at: t, ready_at: t + growSeconds(result)}`, `discovered[result] = true`, on passe à la case suivante (les recettes suivantes ne sont plus tentées pour cette case). Maturité du motif évaluée à `t` (`t >= ready_at`) : une plante mûre à 100 s est comptée dès le pas suivant 100 s.
4. Cas : plusieurs cases candidates => un tirage par case et par pas (indépendants). Deux motifs (H et V) sur la même case => UN tirage (pas de double chance). Une plante peut servir plusieurs cases. La plante 2 créée ne déclenche rien (aucune recette ne l'utilise ici) mais le ferait si une recette future la nomme (les cases remplies pendant un pas n'agissent qu'aux pas suivants grâce à l'instantané).
5. Ordre des appels `rng` = (pas croissant, case croissante, recette croissante) : contractuel, pour des tests déterministes avec un RNG scripté.
6. Pourquoi c'est correct : la grille ne change qu'entre deux ticks par action, et toute action tick d'abord ; la grille actuelle est donc celle qui valait sur tout l'intervalle rattrapé. Retirer une plante du motif ne fait rien perdre rétroactivement (le tick précède le retrait) ni gagner (plus de motif après).

## 6. API JSON (public/api.php)
Même session et mêmes en-têtes durcis que `index.php` (`Boot`). CSP des deux endpoints : `default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'` (index.php) ; `api.php` : `Content-Type: application/json; charset=utf-8`, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store`, `default-src 'none'; frame-ancestors 'none'`.

### Endpoints
- `GET /api.php` (ou `HEAD`) : tick + sauvegarde (HEAD sans sauvegarde ni corps) -> `200 {"ok":true,"state":State}`.
- `POST /api.php` : `Content-Type: application/json` obligatoire (sinon `415 unsupported_media_type`), en-tête `X-CSRF-Token: <jeton>` obligatoire (absent/invalide/non-string => `403 csrf`, vérifié AVANT de parser le corps), corps <= 2048 octets (sinon `413 payload_too_large`), JSON objet strict, clés connues seulement.
- Autres méthodes : `405 method_not_allowed` + `Allow: GET, HEAD, POST`. `index.php` en POST => 405.
- Le jeton CSRF est fourni par `index.php` dans `<meta name="csrf-token" content="...">` (échappé) ; le JS le lit au démarrage.

### Corps des actions (POST)
| action | champs | types |
|---|---|---|
| `plant` | `seed` (id de plante), `cell` | string regex id ; `cell` : JSON int (pas float/string/bool) |
| `harvest` | `cell` | int |
| `remove` | `cell` | int |
| `sell` | `plant`, `qty` | string ; int 1..MAX_QTY |
| `buy_seed` | `plant`, `qty` | idem |
| `buy_upgrade` | `upgrade` | id |
Exemple : `{"action":"plant","seed":"clover","cell":4}`. Tout champ manquant, de mauvais type, en trop (clé inconnue), id hors regex, `action` inconnue => `400`.

### Réponses
- Succès : `200 {"ok":true,"state":State}`.
- Échec de règle (codes section 5) : `409 {"ok":false,"error":"<code>","message":"<libellé FR fixe>","state":State}` (état déjà tické, pour resynchroniser l'UI).
- Erreurs de protocole : `{"ok":false,"error":"<code>","message":"..."}` sans `state` : `400 bad_request` (JSON invalide, type/clé/id/action invalide), `403 csrf`, `405 method_not_allowed`, `413 payload_too_large`, `415 unsupported_media_type`, `500 server_error` (message générique, jamais de trace).
- Les `message` sont des libellés fixes (table dans `View/StateView.php` ou `Boot`), jamais l'entrée utilisateur. Le JS les affiche via `textContent`.

### State (JSON public, produit par `View\StateView::build(GameState, array $cat, float $now): array`)
```json
{
  "server_time": 1760000000.123,
  "money": 0,
  "grid": { "size": 3, "cells": [ null, {"plant":"clover","planted_at":1.0,"ready_at":61.0,"progress":0.42,"mature":false}, null, "..." ] },
  "seeds":  { "lucky_clover": 0 },
  "plants": { "clover": 0, "lucky_clover": 0 },
  "plants_catalog": {
    "clover": {"name":"Trèfle","grow_seconds":60,"base_grow_seconds":60,"sell_price":5,"seed_free":true,"seed_price":null,"discovered":true},
    "lucky_clover": {"name":"Trèfle chanceux","grow_seconds":180,"base_grow_seconds":180,"sell_price":40,"seed_free":false,"seed_price":25,"discovered":false}
  },
  "upgrades": { "clover_speed": {"name":"...","description":"...","level":0,"max_level":5,"next_cost":{"money":10,"plants":{"clover":2}},"grow_seconds_after":54} }
}
```
`next_cost` et `grow_seconds_after` valent `null` au niveau max. `progress` dans `[0,1]`, `mature` = `now >= ready_at`. `plants_catalog` et `plants` listent toutes les plantes du catalogue ; les non découvertes sont signalées par `discovered:false` (le JS les cache de la liste de graines et du shop ; le serveur refuse de toute façon). `seeds` ne contient que les plantes `!seed_free`. Aucune donnée de session/CSRF dans le state.

## 7. Découpage JS/CSS
- ES modules via `<script type="module" src="js/main.js">` (CSP `script-src 'self'`, aucun inline, aucun CDN, aucun `eval`, aucun `style=""` inline : classes CSS ou `element.style.setProperty` autorisé via CSSOM ; la largeur d'une barre se règle par `style.width` en JS (permis par CSP), pas par attribut HTML).
- `api.js` : `getState()`, `act(action, payload)` ; file séquentielle (une requête à la fois) ; ajoute `X-CSRF-Token` ; renvoie `{ok,state,error,message}` ; sur 403/réseau affiche un bandeau « Rechargez la page ».
- `store.js` : `getState/setState/subscribe`, `offset = server_time - Date.now()/1000` recalculé à chaque réponse. Rafraîchissement : `getState()` toutes les 5 s et quand une barre atteint 100 % (pour avoir `mature` côté serveur) ; une action en cours suspend le sondage.
- Rendu : uniquement `createElement`/`textContent`/`classList`/`dataset` ; jamais `innerHTML` avec des données serveur.
- UI : onglets « Garden »/« Shop » au centre en haut (`role=tablist`, `aria-selected`), argent + compteurs de plantes en haut à droite (header). Garden : grille `gridSize` colonnes (variable CSS `--grid-size` posée en JS), liste « Graines » (plantes découvertes ; clover = « ∞ », autres = stock ; entrées à 0 grisées et non draggables), barre de progression par case plantée (barre pleine + classe `mature` quand mûre).
- Plantation : drag-and-drop HTML5 (`draggable=true`, `dataTransfer.setData('text/plain', plantId)`, `dragover` sur case vide avec `preventDefault`, `drop` => `act('plant',{plant,cell})`). Repli clavier/tactile : clic sur une graine la sélectionne, clic sur une case vide la plante.
- Menu contextuel : `click` ET `contextmenu` (avec `preventDefault`) sur une case plantée ouvrent le menu : « Harvest » (désactivé si non mûre selon `state`, le serveur revalide) et « Enlever ». Fermeture : clic ailleurs, Échap, après action.
- Shop : graines des plantes découvertes avec `seed_price` (bouton acheter x1 / x10), vente de plantes (x1 / tout, `qty` = stock), améliorations (niveau, coût, bouton désactivé si insuffisant ; indicatif).
- CSS : `base.css` (variables, reset), `layout.css` (header, onglets), `garden.css` (grille, cases, barres, menu), `shop.css`. Dans `index.php`, quatre `<link rel=stylesheet>`.

## 8. Cas limites et décisions
- Horloge : `now = microtime(true)` pris UNE fois par requête côté `public/api.php` et injecté ; jamais `time()` dans `Game/`. Horloge reculée : voir section 5.1 et clamp à `fromArray`. Le temps côté client n'a aucune autorité.
- Ordre tick -> action : imposé (section 5). Conséquence : un `plant` sur une case qui vient de muter => `cell_occupied` ; un `harvest` d'une plante qui vient de mûrir au même instant (`now >= ready_at`) réussit.
- Concurrence/double envoi : le verrou de session PHP sérialise les requêtes ; deux `harvest` consécutifs => le 2e `cell_empty`. Pas de `session_write_close` avant `save`. Le JS sérialise aussi ses requêtes.
- Case hors grille / non entière : `cell_out_of_range` (si int hors bornes) ou `400 bad_request` (non int).
- Graine non possédée : `no_seed`. Plante non découverte : `not_discovered` (ne fuite pas le détail de la recette). Plante inconnue : `unknown_plant`.
- Les graines de plante 2 ne s'obtiennent PAS par mutation (la case reçoit directement la plante, sans stock) ; elles ne s'achètent qu'une fois découverte.
- Rattrapage plafonné à 1 h de pas ; un joueur absent 7 j ne reçoit au plus que 360 pas de tirage.
- Agrandissement futur : `gridSize` est dans l'état ; ne jamais coder 3 en dur (CSS via `--grid-size`, PHP via `$s->gridSize`). Une action `expand_grid` future devra ré-indexer `cells` (row,col) -> nouvel index.
- Anti-triche : toute valeur (prix, durées, coûts) vient du catalogue serveur ; le client n'envoie que des ids et entiers.
- Entiers : argent, quantités, coûts en `int` ; calculs `price*qty` bornés (`qty <= MAX_QTY`, prix finis) donc sans débordement ; flottants uniquement pour les timestamps.

## 9. Hérité de la v2 (inchangé)
`StateStore` (`load(array $cat, float $now): GameState`, `save(GameState): void`), `SessionStateStore(array &$session)`, `ArrayStateStore` ; `Csrf::token(array &$session)` / `Csrf::verify(array $session, mixed $given)` (`hash_equals`, jamais d'exception) ; session `use_strict_mode`, `use_only_cookies`, `use_trans_sid=0`, `cookie_httponly`, `cookie_samesite=Lax`, `cookie_secure` si HTTPS, `session_cache_limiter('')` ; `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Cache-Control: no-store` ; `bootstrap.php` sans effet de bord ; `declare(strict_types=1)` ; page 4xx lisible. Changements : la CSP de `index.php` autorise `script-src 'self'` et `connect-src 'self'` ; plus de formulaires POST, plus de PRG/flash ; l'action CSRF passe par l'en-tête `X-CSRF-Token`.

## 10. Tests (qa, tests/)
`php tests/run.php` (exit 0/1). Unitaires avec `$cat` factice, `now` et RNG scriptés (`fn(int $a,int $b)=>array_shift($seq)`), en particulier : motif H/V/diagonale/bords, plante non mûre, double motif = 1 tirage, plusieurs cases candidates, retrait du motif avant tick, plafond de rattrapage, horloge reculée, valeurs 54/48/42/36/30, coûts n=1..5, plancher, chaque code d'erreur, fromArray hostile, ApiRequest (types, clés en trop, cell float/bool/string), tests HTTP (403 sans/avec mauvais jeton, 415, 413, 405, 400, 409 avec `state`).
Toute modification de contrat passe par l'architecte.

## 11. Précisions finales (issues de la revue qa)
- Pas de mutation : `t_k = mutLast + 10*k`, `k = 1..steps` ; avec plafond, `k = steps-359 .. steps` (les 360 derniers). `mutLast += 10*steps`.
- `rng(1,10000)` appelé UNIQUEMENT quand `patternMatches` est vrai pour (case vide, recette) : zéro appel sinon. Une case qui a déjà muté ce pas n'est plus tentée.
- `validateCatalog` : `chance_bp` entier dans `[1, 10000]` (10000 = 100 %).
- Ordre des contrôles POST api.php : méthode (405) -> CSRF (403) -> Content-Type (415) -> taille (413) -> JSON/schéma (400) -> règles (409).
- `plants_catalog` : pour une plante non découverte, `name` = `"???"`, `sell_price`/`seed_price` = `null`, `grow_seconds` conservé nul aussi (`null`). `cell` booléen JSON => 400.
