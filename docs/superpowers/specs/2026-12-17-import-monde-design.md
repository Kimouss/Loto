# Import des tirages étrangers

Complète `2026-12-17-import-fdj-design.md`. Demandé le 2026-12-17.

## But

Charger les CSV de `archive/monde_2026-12-17/` (un dossier par pays, format FDJ)
dans la même table que les jeux français, et les consulter par pays.

## Approches envisagées

- **Même table `draw`, avec un pays (retenue)** : réutilise écrans et commandes.
- Une table par pays : duplique le code pour des données de même forme.

## Décisions

- Le dossier donne le pays (`App\Enum\Country`), le nom du fichier donne le jeu.
  Les jeux étrangers ne sont pas listés dans le code : ils viennent de la base.
- Identité d'un tirage : pays + jeu + période + créneau. La période est la date,
  ou la semaine (`1957 S11`) pour les anciens tirages hongrois sans date.
- Le créneau est l'heure, la roue (Italie) ou le tirage A/B (Allemagne). Des
  tirages partageant tout cela sont distingués par leur rang dans le fichier (`#2`).
- La combinaison est celle du fichier : l'ordre compte pour les jeux à chiffres.
- Toute colonne sans équivalent en base (devise, numéros bonus, rangs au-delà du
  dixième…) est conservée dans `extras`.
- Quick Draw (New York) a sa propre commande, comme Amigo, à cause de sa taille.

## Limites

- La grille de recherche va de 1 à 90 pour les pays étrangers : le 0 des jeux à
  chiffres n'y figure pas.
