# Plugin Jeedom — CPL TP-Link

Supervision et pilotage local des adaptateurs CPL (courant porteur) TP-Link, **sans l'utilitaire tpPLC** :
TL-PA8015P, TL-WPA8631P, TL-PA8010P et, plus largement, les adaptateurs HomePlug AV / AV2 à puce Qualcomm (QCA7500, QCA7420…).

Les TL-PA8015P n'ont ni adresse IP ni interface web : on ne peut les gérer qu'avec des trames « HomePlug AV »
(niveau Ethernet, ethertype `0x88E1`). Le démon du plugin parle directement ce protocole, comme le fait tpPLC.

## Ce que fait le plugin

| | |
|---|---|
| **Présence** | commande « Connecté » par adaptateur (hors ligne après deux scans sans réponse) |
| **Réseau** | rôle (CCo / STA), adaptateur local, liens vers chaque autre adaptateur avec débits PHY ↑/↓, débit moyen historisé |
| **Infos** | puce, firmware, identifiant de réseau (NID) |
| **Redémarrage** | à distance, par l'adaptateur (commande utilisable en scénario) |
| **Appairage** | équivalent du bouton Pair (rejoindre) ou sortie du réseau |
| **Mot de passe réseau** | changement de la clé du réseau CPL (NMK), en local ou à distance avec le mot de passe de l'appareil (DPW de l'étiquette) |
| **Réinitialisation usine** | à distance |
| **TL-WPA8631P** | en plus : joignabilité IP et lien vers son interface web (Wi-Fi) |
| **Appareils connectés** | liste des appareils branchés derrière chaque CPL (MAC, adresse IP, nom) et leur nombre, historisé |
| **Type de CPL** | détection automatique : un TL-WPA8631P est reconnu par son interface web, qui remplit aussi son IP ; un CPL sans IP est signalé comme CPL simple (TL-PA8015P…) |
| **Carte du réseau** | vue graphique des adaptateurs avec, pour chaque liaison, une flèche par sens et son débit (couleur selon la qualité), rafraîchie toutes les 15 s |
| **Découverte** | bouton « Scanner le réseau CPL » : les adaptateurs trouvés sont créés automatiquement |

Non couvert : allumage/extinction des LED et mode économie d'énergie (commandes propriétaires TP-Link non documentées), réglages Wi-Fi du TL-WPA8631P (passer par son interface web).

## Prérequis

- Jeedom 4.2+ sur Debian 11/12, **branché en Ethernet** sur le même réseau local qu'un des adaptateurs CPL.
- `python3` (présent de base) ; aucune dépendance à installer.
- Le démon tourne en root via `sudo` (nécessaire pour émettre des trames Ethernet brutes).
- Docker : le conteneur doit être en `network_mode: host`.
- Puces Broadcom (certains CPL TP-Link récents) : détectées comme présentes, mais sans débits ni actions.

## Installation (hors Market, depuis GitHub)

1. *Plugins → Gestion des plugins → Sources* : activer **GitHub**.
2. *Ajouter un plugin* → type **GitHub**, ID logique `tplinkcpl`, utilisateur `abarthau`, dépôt `Jeedom-cpl-tplink`, branche `main`.
3. Activer le plugin, choisir l'interface réseau dans sa configuration (`auto` convient en général), démarrer le démon.
4. Page du plugin → **Scanner le réseau CPL**.
5. Pour chaque adaptateur : le renommer, choisir son modèle, et éventuellement saisir son IP (TL-WPA8631P) et son mot de passe d'appareil (DPW).

Documentation complète : [docs/fr_FR/index.md](docs/fr_FR/index.md).

## Développement

```
python3 -m unittest discover -s tests
```

Les formats de trames suivent [open-plc-utils](https://github.com/qca/open-plc-utils) (Qualcomm, licence BSD).

## Licence

GPL v3.
