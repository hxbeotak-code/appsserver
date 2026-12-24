# ÉTAPE 9 / 10 — Tableau de bord du parc

> **Statut : livré et testé — en attente de votre validation.**

---

## 1. L'écran

Onglet **▤ Tableau de bord** (`dashboard.php`). Il répond à trois questions, dans cet ordre :

1. **Est-ce que tout fonctionne ?** — bandeau vert / orange / rouge, une phrase en français, l'heure de la sonde.
2. **Qu'est-ce qui ne va pas ?** — bloc « ⚠ À regarder maintenant » listant uniquement les machines en alerte, avec un bouton vers leur fiche.
3. **Combien de parties ?** — aujourd'hui, 7 jours, mois, total, et le nombre de machines joignables.

Puis le détail : **une carte par machine** (état, latence portail, latence jeu, parties du jour, « vue il y a … ») et trois actions : *Portail ↗*, *Lancer*, *Fiche*.

## 2. Ce qui n'a pas été réécrit

C'est le point de conception dont je suis le plus satisfait : **le tableau de bord ne réimplémente aucune règle**.

| Besoin | Réutilisé de |
|---|---|
| États 🟢🟠🔴⚪, seuil d'alerte à 3 cycles, latences | supervision de l'**étape 4** (`api/lib/health.php`), même cache |
| Totaux du jour / semaine / mois, vue consolidée coordinateur | moteur de l'**étape 7** (`amz_stats_consolidated`) |
| Noms, images, IP, URL de portail | registre de l'**étape 2** |

Conséquence : si le cycle de supervision passe un jour de 10 s à 20 s, ou si le seuil d'alerte change, le tableau de bord suit automatiquement. Aucun risque qu'un écran affiche 3 cycles et l'autre 5.

## 3. Décisions de cette étape (D21)

- **Rafraîchissement** : bouton **⟳ ACTUALISER** (recharge et resonde), plus un mode **auto 15 s** facultatif, désactivé par défaut, réalisé par l'en-tête HTTP `Refresh` — donc **sans JavaScript** et sans clignotement de page.
- **Une machine désactivée ne compte jamais comme un échec** : elle affiche ⚪ et n'entre jamais en alerte, même après des heures. (Correction apportée pendant cette étape : avant, une machine volontairement éteinte accumulait les échecs.)
- **Délai coordinateur raccourci à 1,2 s** sur cette page : un tableau de bord doit s'afficher vite même quand le coordinateur est éteint. La page statistiques, elle, garde son délai plus long car elle a besoin d'un total fiable.

## 4. Tests exécutés

Pour tester les cinq états en même temps, j'ai monté un registre de test de **5 machines** pointant vers mon bac à sable : une complète, une « jeu seul » (portail absent), une « portail seul », une morte, une désactivée.

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | Machine portail + jeu | 🟢 Opérationnelle | ✅ + latences affichées |
| 2 | Machine jeu seul (portail absent) | 🟢 Jeu actif | ✅ pas comptée comme en panne (D9) |
| 3 | Machine portail seul | 🟠 Portail seul | ✅ |
| 4 | Machine morte | 🔴 Hors service | ✅ |
| 5 | Machine désactivée | ⚪ Désactivée, **jamais en alerte** | ✅ 0 échec enregistré |
| 6 | Alerte après 3 cycles | aucune alerte avant, puis alerte | ✅ 2 cycles = pas d'alerte ; 3ᵉ = bandeau **rouge** + bloc « À regarder maintenant » |
| 7 | Libellé de l'alerte | nombre de cycles | ✅ « muette depuis 5 cycles · dernière réponse … » |
| 8 | Bandeau global | vert/orange/rouge cohérents | ✅ « Parc partiellement disponible » puis « Parc en alerte » |
| 9 | Compteurs | 5 parties lancées | ✅ aujourd'hui 5 · 7 jours 5 · mois 5 · total 5 |
| 10 | Parties par carte | répartition exacte | ✅ 3 sur « Parc OK », 2 sur « Jeu seul », 0 ailleurs |
| 11 | Machine morte sollicitée | **non comptée** | ✅ refusée : « Application de jeu injoignable » |
| 12 | Coordinateur muet | bandeau orange + file | ✅ « 5 en attente de transmission » |
| 13 | Dernières parties | tableau lisible | ✅ 5 lignes, « à l'instant », joueurs |
| 14 | Mode auto | en-tête `Refresh: 15` | ✅ |
| 15 | Sans JavaScript | page complète | ✅ aucun script propre à la page |
| 16 | Cache de supervision | 2ᵉ affichage rapide | ✅ pas de nouvelle sonde dans les 8 s |
| 17 | Navigation | onglet actif | ✅ « ▤ Tableau de bord » |
| 18 | Non-régression | stats / admin / diagnostic | ✅ `stats.php` 200, `admin.php` 200, diagnostic 13/14 (avertissement attendu : coordinateur absent du bac à sable) |
| 19 | Parc réel livré (3 machines) | noms du registre | ✅ ARCADE BASKET · ARCADE CONNECT 4 · ARCADE LOYINLE |
| 20 | HTML | valide | ✅ aucune balise orpheline |

Aperçu visuel fourni à part : **`apercu-etape9-tableau-de-bord.html`** (CSS intégré, aucun serveur nécessaire).

## 5. Fichiers

| Fichier | Rôle |
|---|---|
| `dashboard.php` | la page (aucun script propre) |
| `css/theme.css` | bloc « ÉTAPE 9 » : bandeau, compteurs, cartes, alertes |
| `api/lib/health.php` | correction : une machine désactivée n'accumule plus d'échec |
| `api/lib/central.php` | délai de lecture coordinateur paramétrable |

## 6. Suite — dernière étape

| Contenu |
|---|
| Intégration des jeux **Connect 4** et **Loyinle** avec leur `/health` (comme Crazyshoot/basket) |
| Documentation d'installation complète (les 24 postes, XAMPP, copie du dossier) |
| Mode générique si le dépôt Crazyshoot n'est pas disponible |
| Archive finale complète |

**Pour valider l'étape 9** : ouvrez `apercu-etape9-tableau-de-bord.html`, puis « ETAPE 9 OK » — ou dites-moi ce qui doit changer.
