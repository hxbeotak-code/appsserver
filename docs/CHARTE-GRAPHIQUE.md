# CHARTE GRAPHIQUE — AMZ GAME MANAGER

Trois couleurs, trois rôles. Elles ne se mélangent pas : une couleur = un sens.
Aucune ressource externe (polices système, icônes SVG inline, 100 % local).

## 1. Les trois couleurs

| Couleur | Code | Rôle | Où |
|---|---|---|---|
| **Vert menthe** | `#2EE6A8` | **État sain / validé** | machine opérationnelle, « Partie lancée », compteurs confirmés, bandeaux de succès |
| **Bleu pervenche** | `#7C9DFF` | **Information / navigation** | liens, onglet actif, heures de pointe, textes d'aide, valeurs neutres |
| **Orange néon** | `#FF5C00` | **Action + attention + accent** | boutons d'action (Lancer, Jouer, ACTUALISER, RÉINITIALISER), avertissements (coordinateur muet, portail seul), chiffres clés, icônes, barres du graphique principal |

Couleurs de service (jamais décoratives) :
`#FF4D5E` **rouge** = hors service / erreur · `#5A6B82` **gris** = désactivé / inconnu.

## 2. Pourquoi ces trois-là

- **Le vert reste réservé au « c'est bon ».** Il ne sert jamais de décoration : quand
  l'opérateur voit du vert sur un écran d'arcade, c'est que quelque chose fonctionne.
- **L'orange remplace l'ancien orange pâle `#ff8a3d`** qui était défini mais utilisé nulle
  part. En néon `#FF5C00`, il devient la couleur de l'action : c'est lui qu'on voit en
  premier, et c'est lui qui signale « quelque chose demande votre attention ».
- **Le bleu reste neutre** : il informe sans alerter.

## 3. Contraste et lisibilité

Le néon orange ne sert **jamais de couleur de texte sur fond sombre pour du texte long** :
il est utilisé en aplat (boutons), en trait (bordures, barres) ou pour des chiffres gras.
Sur un bouton orange, le texte est brun très foncé `#140803` — contraste ≈ 8:1, lisible
à 3 mètres sur un écran d'arcade.

## 4. Application concrète

| Élément | Avant | Maintenant |
|---|---|---|
| Bouton *Jouer* / *Lancer la partie* | vert | **orange néon** plein |
| Bouton *ACTUALISER* | vert | **orange néon** contour |
| Bandeau « coordinateur muet » | ambre `#ffb020` | **orange néon** |
| Machines « portail seul » (à surveiller) | ambre | **orange néon** (rouge = hors service) |
| Chiffres clés (statistiques, tableau de bord) | blanc | **orange néon** |
| Graphique « parties par jour » | vert | **orange néon** |
| Graphique « heures de pointe » | bleu | **orange néon** (dégradé sombre) |
| Badge « Partie lancée » | vert | vert (inchangé — c'est un état, pas une action) |

## 5. Fichiers

- Palette : `css/theme.css`, variables `--acc` (vert), `--acc-2` (bleu), `--acc-3` / `--neon`
  (orange), `--warn` = orange, `--err` = rouge.
- Aucun code couleur n'est écrit en dur ailleurs : changer la palette se fait à un seul
  endroit.
