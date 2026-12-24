# ÉTAPE 8 / 10 — Page « Statistiques »

> **Statut : livré et testé — en attente de votre validation.**
> Vos trois choix sont appliqués : graphique en **barres CSS**, **heures de pointe sur cette page**,
> réinitialisation **confirmée par le mot de passe**.

---

## 1. La page

Onglet **▦ Statistiques** dans la barre de navigation (`stats.php`).

| Bloc | Contenu |
|---|---|
| Bandeau de source | **vert** = données lues sur le coordinateur ; **orange** = coordinateur muet, on affiche le local en le disant, avec le nombre de parties en attente d'envoi |
| 4 indicateurs | Aujourd'hui · 7 derniers jours · Ce mois · Tout — cliquables (ils changent la période) |
| Période | Aujourd'hui / 7 jours / Ce mois / Tout + **du / au** libre, bouton **⟳ ACTUALISER** |
| Graphique | parties par jour — **barres en CSS pur**, aucune bibliothèque |
| Heures de pointe | 24 barres, 0 h → 23 h, pic annoté |
| Détail par machine | vignette, nom, nombre, part du total en % et barre colorée |
| Dernières parties | 15 dernières de ce poste : quand, machine, joueurs, durée |
| Remises à zéro | origine actuelle des compteurs + journal (qui, quand, total avant, note) |
| RÉINITIALISER | mot de passe + case de confirmation + note facultative |

Exports **CSV (Excel)** et **JSON** de la période affichée, en haut de page.

## 2. Ce qui a été respecté

- **Aucun JavaScript** n'est nécessaire : les filtres sont des liens et des `<form method="get">`,
  ACTUALISER est un `submit`, les graphiques sont des `div` avec une hauteur calculée côté serveur.
  (La seule ligne de script de la page est l'horloge du pied de page, héritée du gabarit : si elle
  ne s'exécute pas, rien ne manque.)
- **Aucune ressource externe** : pas de CDN, pas de police distante — les 24 postes n'ont pas Internet.
- **Compteurs côté serveur** : la page ne calcule aucun total à partir du navigateur.
- **Copie honnête** : quand le coordinateur est injoignable, la page affiche les chiffres locaux
  mais l'écrit noir sur blanc en orange — jamais un total incomplet présenté comme complet.
- **Réinitialisation non destructive** : les compteurs repartent de zéro, les parties restent dans
  l'historique, et le journal garde la trace de l'opération.
- **Grandes plages maîtrisées** : au-delà de 62 jours, le graphique regroupe par semaine (sinon on
  dessinerait 365 barres illisibles).

## 3. Réinitialisation : trois verrous

1. session administrateur ouverte ;
2. case de confirmation cochée ;
3. **mot de passe retapé** (nouvelle décision D20).

Un mot de passe faux ne réinitialise rien et alimente le compteur anti-bruteforce déjà utilisé par
la page de connexion. L'API elle-même exige désormais ce mot de passe : un appel direct sans mot de
passe est refusé (401), même avec une session valide.

## 4. Tests exécutés

Jeu de données de test : 248 parties réparties sur 21 jours, 3 machines, heures de pointe réalistes,
plus **3 vrais lancements** passés par `api/launch.php` vers l'application de jeu sur le port 3000
(comptés, et mis en file puisque le coordinateur de test était arrêté).

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | Ouverture de la page | 200, sans erreur | ✅ 16,5 Ko, HTML équilibré (aucune balise non fermée) |
| 2 | Bandeau de source | orange + file d'attente | ✅ « Données locales » + 3 parties en attente |
| 3 | Indicateurs | 4 totaux cohérents | ✅ 6 / 75 / 50 / 248 |
| 4 | Période « 7 derniers jours » | 7 barres | ✅ 29/11 → 05/12 |
| 5 | Période « Aujourd'hui » | 1 barre | ✅ |
| 6 | Période « Tout » | regroupement hebdomadaire | ✅ 53 barres (pas 365) |
| 7 | Plage libre 20 → 30/11 | 11 jours, 140 parties | ✅ dates pré-remplies, exports qui suivent la plage |
| 8 | Dates invalides (`bidon`, `2026-13-45`) | repli propre | ✅ HTTP 200, période par défaut |
| 9 | Dates inversées | remises dans l'ordre | ✅ |
| 10 | Détail par machine | totaux = total période | ✅ lignes triées + % + barres |
| 11 | Heures de pointe | 24 barres + pic | ✅ |
| 12 | Dernières parties | 15 lignes max | ✅ 3 lignes réelles (le reste est hors plage) |
| 13 | Export CSV de la page | compatible Excel | ✅ `date;total;basket;connect4;loyinle;t-game` + ligne TOTAL, BOM |
| 14 | Reset sans session | refusé, message clair | ✅ « Session administrateur requise » |
| 15 | Reset, mauvais mot de passe | rien n'est effacé | ✅ refus, compteurs intacts |
| 16 | Reset, case non cochée | refusé | ✅ |
| 17 | Reset correct | 302 puis bandeau vert | ✅ 248 → 0, **48 événements conservés**, journal à jour |
| 18 | API reset sans mot de passe | refusé | ✅ 401 |
| 19 | Navigation | onglet actif | ✅ « ▦ Statistiques » |
| 20 | Non-régression | admin + diagnostic | ✅ `admin.php` 200, diagnostic 13/14 (1 avertissement attendu : coordinateur `192.168.1.202` absent du bac à sable) |

L'aperçu visuel est fourni à part : **`apercu-etape8-statistiques.html`** (CSS intégré, ouvert dans
votre navigateur sans serveur).

## 5. Limite à connaître

Après une remise à zéro, les **exports CSV/JSON** suivent les compteurs : ils repartent de la
nouvelle origine. Les parties antérieures restent dans le fichier (`data/games.json`) et dans le
journal des remises à zéro, mais ne réapparaissent pas dans un export. Si vous préférez que l'export
puisse inclure l'avant-réinitialisation, dites-le : c'est faisable sans rien casser.

## 6. Fichiers

| Fichier | Rôle |
|---|---|
| `stats.php` | la page (aucun script) |
| `css/theme.css` | bloc « ÉTAPE 8 » : indicateurs, barres, tableaux, formulaire de reset |
| `api/lib/auth.php` | `amz_auth_check_password()` — vérification sans ouvrir de session |
| `api/stats.php` | `action=reset` exige désormais le mot de passe |

## 7. Suite

| Étape | Contenu |
|---|---|
| 9 | Tableau de bord du parc : état des 24 machines, compteurs du jour, alertes, accès rapides |
| 10 | Intégration des deux autres jeux, `/health`, documentation d'installation, archive finale |

**Pour valider l'étape 8**, ouvrez `apercu-etape8-statistiques.html` (ou la page réelle), puis dites-moi
simplement « ETAPE 8 OK » — ou ce qui doit changer.
