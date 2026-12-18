# SPEC utilisateur — Golden Market, clients, Golden Tokens, Celestial Lotus (v11)

Version condensée et fidèle de la demande de l'utilisateur. Toutes les valeurs chiffrées sont indicatives et doivent être équilibrées.

## Principes
- Analyser l'existant et réutiliser les structures : onglets, stocks, vente, upgrades et level_costs, mutations offsets/rotations, jardins, tick/now injecté, SaveCodec JDM7 et migrations.
- Ne rien réécrire inutilement et ne supprimer aucune fonctionnalité.
- Ne pas toucher aux recettes, coûts et probabilités existants sans nécessité. Tout ajustement doit être justifié.
- Le serveur est la seule autorité : ressources, commandes, récompenses, mutations, temps.
- Actions atomiques : un tick d'abord, et un échec ne modifie rien d'autre.
- EN par défaut, FR obligatoire, parité testée.
- CSP stricte, aucun innerHTML.

## 1. Onglet GOLDEN MARKET
- Nouvel onglet du carnet, à droite de UPGRADES, BLUEPRINTS et OPTIONS.
- Style : stand de marché ancien, bois, kraft, dorures, décor d'orchidées dorées. Il reste cohérent avec « L'Établi de Botaniste ».
- Déverrouillage : orchidée dorée découverte, puis paiement de quelques golden orchids pour ouvrir le commerce. Coût à proposer.
- Avant déverrouillage, l'onglet est verrouillé et rien n'est exposé.
- L'onglet a trois parties :
  1. stand et client actuel ;
  2. statistiques ;
  3. améliorations payées en tokens.

## 2. Clients et commandes
- Un seul client à la fois devant le stand. Il est représenté par un personnage illustré en SVG via createElementNS, comme le jardinier.
- Une bulle affiche :
  - son nom généré et son type ;
  - une phrase de dialogue aléatoire selon sa personnalité, avec plusieurs variantes en EN et FR ;
  - la ou les plantes demandées, avec icône, quantité demandée et quantité possédée ;
  - la récompense en tokens ;
  - le bouton DELIVER, désactivé si le stock est insuffisant.
- Commande : plante(s) tirée(s) parmi les plantes DÉCOUVERTES, quantité précise, récompense calculée par le serveur.
- Livraison :
  - les quantités sont retirées du stock de plantes récoltées (ni graines ni plantes en pousse) ;
  - les tokens sont crédités ;
  - le client part et le délai avant le prochain commence ;
  - pas de livraison partielle ;
  - une commande ne se livre qu'une fois ; double clic ou double requête donnent une erreur propre sans double récompense.
- Types de clients :
  - Normal.
  - Riche (plus rare) : quantités et tokens plus élevés, apparence plus prestigieuse.
  - VIP (très rare) : plantes plus rares, éventuellement plusieurs espèces, apparence particulière.
  - Golden Customer (extrêmement rare) : plusieurs espèces, récompense significative sans casser l'économie, visuel distinct.
- Les probabilités des clients spéciaux augmentent avec les améliorations, mais le VIP n'est jamais garanti.

## 3. Temps entre clients (serveur, hors ligne)
- Délai de base d'environ 10 min, réductible par amélioration jusqu'à un plancher.
- Hors ligne :
  - au retour, le client présent est conservé ;
  - si le délai est écoulé, UN seul client arrive ;
  - jamais d'accumulation ni de rattrapage en série.
- Stand vide : compte à rebours affiché, l'horloge venant du serveur.
- Le RNG et `now` sont injectés. La génération du client est déterministe vis-à-vis du RNG injecté et se fait dans le tick.

## 4. Golden Tokens
- Monnaie indépendante du $. Elle s'obtient uniquement par livraison et ne s'achète pas.
- Toujours ≥ 0, bornée par un maximum technique, sauvegardée.
- Récompense selon : rareté de la plante, quantité, type de client, améliorations, réputation. Plus la plante est rare, plus elle rapporte.

## 5. Améliorations payées en tokens (onglet Golden Market)
- A. Customer Frequency : délai −10 % par niveau (exemple 5 niveaux), avec un plancher.
- B. Better Deals : +10 % de tokens par niveau.
- C. VIP Attraction : chance accrue de clients spéciaux, jamais garantie.
- D. Generous Customers : bonus sur les récompenses des clients riche, VIP et golden.
- E. Reputation :
  - progression permanente, chaque commande réussie en ajoute ;
  - les niveaux de réputation débloquent des catégories de clients et des commandes plus rares, donnent un léger bonus de récompense et permettent les VIP.
- F. Advanced Contracts : débloque progressivement des commandes à deux plantes, des grandes quantités, des plantes rares et des commandes VIP.
- Affichage identique aux autres améliorations : nom, niveau, effet actuel → suivant, coût en tokens, bouton, état MAX.

## 6. Mastery (dépasser les plafonds classiques)
- Catégorie « Mastery » dans le Golden Market. Des achats en tokens relèvent le max_level de certaines améliorations classiques. Les familles concernées sont speed, price, seed et mutation, choisies avec soin.
- Exemple : « Clover Mastery I » permet de passer de 5/5 à un nouveau plafond. Les niveaux bonus s'achètent ensuite au coût normal ou adapté.
- Limites absolues conservées :
  - seed ≤ 100 % ;
  - durée de croissance > 0 ;
  - chances de mutation raisonnables ;
  - limites techniques.
- UI : « Lv. 7 / 10 » avec une indication visuelle des niveaux venant de la Mastery.
- Note : les niveaux max classiques sont aujourd'hui diversifiés (v10), voir ARCHITECTURE section XI.

## 7. Bonus de livraison
- Perfect Delivery : bonus occasionnel, par exemple +10 % de tokens et un peu de réputation.
- Delivery Streak : paliers à 3, 5 et 10 livraisons consécutives, peu punitif.
- Daily Special (secondaire, optionnel si l'intégration est propre) : grosse commande quotidienne basée sur le temps serveur.

## 8. Celestial Lotus (6e plante, fin de jeu)
- FR « Lotus céleste », icône ✿.
- Valeurs de départ : vente 35 000 $, pousse 12 min, maturité (wilt) 7 min, graine ≥ 35 001 $.
- Blueprint dans l'onglet BLUEPRINTS existant, avec le même rendu : fiche verrouillée, coût, mini-grille, légende, chance, description.
  - Payable UNIQUEMENT en tokens, environ 500 à ajuster.
  - Conditions : orchid découverte et marché ouvert.
- Sa découverte débloque ses 4 améliorations classiques (speed, price, mutation, seed), avec des coûts très élevés.
- Il doit être intégré partout : stocks, graines, plantation, récolte, vente, améliorations, plans, mutations, affichage, notifications, sauvegardes, traductions, jardinier et commandes clients (qui rapportent beaucoup plus).

## 9. Recette 5×5 « Celestial Alignment »
- Centre vide (cible). Les 12 supports mûrs sont :
  - 4 Golden Orchids à (±2,0) et (0,±2) ;
  - 8 Moon Lilies sur l'anneau 3×3 autour du centre.
- La spec utilisateur dit « 8 orchids + 4 lilies », mais son dessin montre 4 orchids et 8 lilies. L'architecte doit trancher et le signaler.
- Les cases libres sont indifférentes. Pas de bord torique.
- Le motif nécessite donc une grille 5×5 (taille max actuelle) avec la cible au centre exact.
- Chance de base proposée : 5 %/min, améliorable.
- Elle passe par le moteur EXISTANT (même tick de 60 s, même rattrapage hors ligne), sans système parallèle.
- Le blueprint révèle la recette mais n'est pas une condition technique de la mutation.

## 10. Données à sauvegarder (migration obligatoire, anciennes parties → valeurs initiales)
- Tokens, marché ouvert, client courant (type, nom, dialogue, commande, récompense), prochaine arrivée.
- Niveaux des améliorations du marché, réputation, statistiques :
  - commandes livrées ;
  - tokens gagnés au total ;
  - meilleure série et série en cours ;
  - VIP rencontrés.
- Mastery, lotus (découverte, graines, blueprint).

## 11. Sécurité
- Le serveur vérifie le client, la commande, les quantités, la plante, la récompense, les coûts, les tokens et les déblocages.
- Il empêche les doubles livraisons, les doubles récompenses, les tokens négatifs, les commandes falsifiées, la création de plantes et les mutations hors conditions.
- L'API ne prend PAS de commande en paramètre, uniquement l'action « deliver ».

## 12. Tests attendus
- Clients : normal, riche, VIP, golden, plante découverte, impossible, succès, double livraison, absence longue.
- Tokens : gain, dépense, sauvegarde, pas de duplication, pas de négatif.
- Améliorations : achat, MAX, délai, récompense, Mastery, plafonds, limites absolues.
- Lotus : blueprint (achat, verrouillage), recette, motif incomplet, grille trop petite, 5×5 conforme, maturité, récolte, graines, vente, améliorations.
- Compatibilité : anciennes sauvegardes, jardinier, deux jardins, hors ligne, UI desktop et mobile (pas de débordement du carnet).

## 13. Rapport final demandé par l'utilisateur
1. Fichiers créés et modifiés.
2. Mécaniques.
3. Coûts définitifs.
4. Équilibrage commandes et récompenses.
5. Fonctionnement de la recette 5×5.
6. Résultats des tests.
7. Problèmes restants.
