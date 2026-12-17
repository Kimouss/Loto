# Import des historiques FDJ, tous jeux

Validé le 2026-12-17.

## But

Disposer du plus de données de tirage possible : charger en base les 30 fichiers
publiés par la FDJ (`archive/fdj_2026-12-17/`), Amigo compris.

## Approches envisagées

- **Une table `draw` pour tous les jeux (retenue)** : réutilise l'entité, les
  écrans et les commandes existants.
- Une table par jeu : plus stricte, mais multiplie le code et les écrans.

## Décisions

- `draw` gagne : `game`, `slot`, `balls` (JSON), `extras` (JSON : étoiles, Dream,
  multiplicateur, lettre…), gagnants et rapport du rang 10 (Crescendo).
- Identité d'un tirage : jeu + date + créneau (`slot`), garantie par un index
  unique. Le créneau est midi/soir, l'heure, ou 1er/2e tirage. Pour Amigo, c'est
  le numéro de tirage, car les heures du fichier ne sont pas fiables.
- L'import est relançable sans doublon.
- `archive/loto_201911.csv` est importé après les fichiers FDJ, pour le seul
  tirage du 04/11/2019, absent du fichier FDJ actuel.
- La combinaison gagnante est recalculée à partir des boules.
- Les dates à deux chiffres d'année, les virgules décimales et les espaces de
  milliers sont correctement lus.
- Les gains des options (Étoile+, second tirage) restent dans les CSV.
- Statistiques et liste filtrées par jeu ; statistiques calculées par la base.
- `make import` charge tout sauf Amigo ; `make import-amigo` charge Amigo.

## Contrôle

Tests PHPUnit, puis comparaison du nombre de tirages en base et dans les
fichiers, jeu par jeu.
