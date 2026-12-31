<p align="center"><img src="plugin_info/tplinkcpl_icon.png" width="120" alt="Icône du plugin"></p>

<h1 align="center">Jeedom – CPL TP-Link</h1>

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/licence-GPL%20v3-blue.svg" alt="Licence GPL v3"></a>
  <img src="https://img.shields.io/badge/Jeedom-4.2%2B-green.svg" alt="Jeedom 4.2+">
  <img src="https://img.shields.io/badge/Debian-11%2B-red.svg" alt="Debian 11+">
  <img src="https://img.shields.io/badge/d%C3%A9pendances-aucune-brightgreen.svg" alt="Aucune dépendance">
  <a href="https://github.com/abarthau/Jeedom-cpl-tplink/releases"><img src="https://img.shields.io/github/v/tag/abarthau/Jeedom-cpl-tplink?label=version" alt="Version"></a>
</p>

<p align="center">
  Plugin Jeedom <b>gratuit</b> pour <b>voir et piloter</b> vos adaptateurs CPL TP-Link<br>
  (TL-PA8015P, TL-WPA8631P…) <b>sans l'utilitaire tpPLC</b>, et sans cloud.<br>
  📖 <a href="https://abarthau.github.io/Jeedom-cpl-tplink/fr_FR/">Documentation complète</a>
</p>

<p align="center"><img src="docs/images/capture-carte.png" alt="Carte du réseau CPL sur un vrai Jeedom : 5 adaptateurs, débits dans chaque sens, appareils"><br>
  <sub>La carte sur un vrai réseau de 5 CPL (TL-PA8015P et TL-WPA8631P).</sub></p>

---

## Sommaire

- [Pourquoi ce plugin](#pourquoi-ce-plugin)
- [Fonctionnalités](#fonctionnalités)
- [Comment ça marche](#comment-ça-marche)
- [Compatibilité](#compatibilité)
- [Prérequis](#prérequis)
- [Installation depuis GitHub (hors Market)](#installation-depuis-github-hors-market)
- [Exemples d'utilisation](#exemples-dutilisation)
- [Questions fréquentes](#questions-fréquentes)
- [Dépannage rapide](#dépannage-rapide)
- [Signaler un problème](#signaler-un-problème)
- [Pour les développeurs](#pour-les-développeurs)
- [Licence et mentions](#licence-et-mentions)

## Pourquoi ce plugin

Un TL-PA8015P n'a ni adresse IP ni interface web. Sans l'utilitaire Windows tpPLC, impossible de savoir s'il est branché, à quel débit il communique, ou de le redémarrer. Quand Internet rame à l'étage, on débranche et rebranche au hasard…

Ce plugin met tout cela dans Jeedom : **une carte du réseau CPL**, l'état de chaque adaptateur, les appareils branchés derrière, et les actions de maintenance, utilisables aussi dans vos **scénarios**.

## Fonctionnalités

- 🗺️ **Carte du réseau** : chaque liaison avec son débit **dans chaque sens**, en couleur selon la qualité
- 📌 **Widget de la carte** pour le dashboard et la version mobile, étirable à volonté (dashboard ou Design), en six apparences (clair, foncé, contraste élevé…)
- 🟢 **Présence** de chaque CPL (connecté / hors ligne), utilisable en alerte
- 📶 **Débits PHY** par liaison et **débit moyen historisé** (graphes Jeedom)
- 💻 **Appareils connectés** derrière chaque CPL : nom, adresse IP, adresse MAC
- 🔎 **Découverte automatique** : un clic crée un équipement par CPL trouvé
- 🏷️ **Type de CPL détecté** : un TL-WPA8631P est reconnu et son IP remplie
- 🔄 **Redémarrage** à distance, même pour un CPL sans IP
- 🔗 **Appairage** (bouton Pair virtuel) et sortie du réseau
- 🔑 **Mot de passe du réseau CPL** modifiable depuis Jeedom
- ✔️ **Vérification du DPW** saisi : faute de frappe ou étiquettes inversées, sans rien modifier
- ♻️ **Réinitialisation usine** (avec confirmation)
- 🌐 **Tout le réseau d'un clic** : redémarrage ou nouveau mot de passe sur tous les CPL, le local en dernier
- 🩺 **Surveillance automatique** : redémarre le coordinateur (ou tout le réseau) quand des CPL décrochent, puis coupe leur prise connectée si besoin
- 👑 **Coordinateur suivi** : alerte si le réseau se coupe en deux ou si le rôle change trop souvent
- 🧩 **Firmwares** : repère un CPL en retard sur les autres du même modèle et de la même version matérielle, lien vers la bonne page TP-Link
- ⚙️ Démon Python **sans aucune dépendance** à installer

<p align="center"><img src="docs/images/capture-fiche.png" alt="Fiche d'un adaptateur CPL : type détecté, actions, appareils connectés (données personnelles masquées)"><br>
  <sub>La fiche d'un TL-WPA8631P : type détecté, actions et appareils connectés derrière lui (MAC, IP et firmware masqués).</sub></p>

<br clear="right">

## Comment ça marche

<p align="center"><img src="docs/images/architecture.svg" alt="Schéma : le démon parle aux CPL en trames HomePlug AV, à travers le CPL local"></p>

Les CPL ne se gèrent pas en IP. Ils comprennent des trames Ethernet spéciales, les messages de gestion **HomePlug AV** (type `0x88E1`). C'est ce qu'utilise tpPLC, et c'est ce que fait le démon du plugin :

1. le Jeedom, branché en **Ethernet**, envoie ces trames au CPL le plus proche (le *CPL local*) ;
2. les trames traversent le courant porteur : **tous** les CPL de la maison répondent ;
3. le démon en déduit la présence, les débits et les appareils derrière chaque CPL, et transmet les actions.

Tout reste **local** : aucun compte, aucun cloud. Les formats de trames suivent le code de référence publié par Qualcomm ([open-plc-utils](https://github.com/qca/open-plc-utils)).

## Compatibilité

| Adaptateur | Supervision | Actions | Remarque |
|---|---|---|---|
| **TL-PA8015P** | ✅ | ✅ | CPL simple, sans IP |
| **TL-WPA8631P** | ✅ | ✅ | + IP surveillée, lien vers son interface web (Wi-Fi) |
| TL-PA8010P et autres CPL TP-Link à puce **Qualcomm** (QCA7500, QCA7420…) | ✅ | ✅ | même protocole |
| CPL à puce **Broadcom** | présence et modèle | ❌ | débits et actions non disponibles |
| CPL d'autres marques à puce Qualcomm | ✅ probable | ✅ probable | non testé |

> ℹ️ Le plugin est récent : vos retours (modèle, version matérielle, ce qui marche ou non) sont précieux. [Ouvrez une issue](https://github.com/abarthau/Jeedom-cpl-tplink/issues/new/choose).

Non couvert pour l'instant : extinction des LED et mode économie d'énergie (commandes TP-Link non documentées), réglages Wi-Fi du TL-WPA8631P (passer par son interface web).

## Prérequis

| | |
|---|---|
| **Jeedom** | 4.2 ou plus récent |
| **Système** | Debian 11 ou plus récent, `python3` (présent de base) |
| **Réseau** | Jeedom branché **en Ethernet** sur le même réseau local qu'un CPL (via la box ou un switch). En Wi-Fi, les trames CPL ne passent en général pas. |
| **Droits** | Le démon tourne en root via `sudo`, comme le permet toute installation Jeedom standard |
| **Docker** | Possible, avec `network_mode: host` |

## Installation depuis GitHub (hors Market)

Comptez 5 minutes. Il n'y a **aucune dépendance** à installer.

### Étape 1 – Autoriser les sources GitHub (une seule fois)

Menu **Réglages → Système → Configuration**, onglet **Mises à jour/Market**, section **GitHub** : cochez **Activer GitHub** (le token est inutile, le dépôt est public), puis **Sauvegarder**.

<p align="center"><img src="docs/images/capture-install-1-github.png" alt="Activer GitHub dans la configuration de Jeedom"></p>

### Étape 2 – Ajouter le plugin

Menu **Plugins → Gestion des plugins**, bouton **Plugins**, source **GitHub** :

| Champ | Valeur |
|---|---|
| ID logique du plugin | `tplinkcpl` |
| Utilisateur ou organisation du dépôt | `abarthau` |
| Nom du dépôt | `Jeedom-cpl-tplink` |
| Branche | `main` |

<p align="center"><img src="docs/images/capture-install-2-source.png" alt="Ajouter le plugin depuis GitHub"></p>

> ⚠️ L'ID logique doit être exactement `tplinkcpl`, en minuscules. Une autre valeur installe le plugin dans un mauvais dossier.

### Étape 3 – Activer et démarrer le démon

Dans *Gestion des plugins*, cliquez sur la tuile **CPL TP-Link**, puis :

1. **Activer** le plugin ;
2. vérifier l'**interface réseau** (`auto` convient presque toujours) et **Sauvegarder** ;
3. **(Re)Démarrer** le démon.

<p align="center"><img src="docs/images/capture-install-3-config.png" alt="Page de configuration du plugin"></p>

### Étape 4 – Scanner le réseau CPL

Menu **Plugins → Monitoring → CPL TP-Link**, bouton **Scanner le réseau CPL**. Après une dizaine de secondes, un équipement est créé par CPL trouvé. Renommez-les (Salon, Bureau…) et rangez-les dans vos pièces.

<p align="center"><img src="docs/images/capture-install-4-scan.png" alt="Scanner le réseau CPL"></p>

> 🔎 Pour savoir quel CPL est lequel : l'adresse MAC est imprimée sur l'étiquette de chaque adaptateur, et un TL-WPA8631P est reconnu automatiquement.

## Exemples d'utilisation

- **Réseau qui décroche** : activez la *surveillance automatique* (configuration du plugin) ; ajoutez une prise connectée devant un CPL isolé pour qu'elle soit coupée et rallumée si le redémarrage ne suffit pas.
- **Alerte quand un CPL tombe** : scénario déclenché quand la commande *Connecté* du CPL du bureau passe à 0 pendant 5 minutes, puis notification.
- **Auto-réparation** : si le *Débit réception moyen* du CPL du bureau passe sous 50 Mb/s, lancer la commande **Redémarrer**.
- **Redémarrage hebdomadaire** du CPL Wi-Fi, la nuit, par un scénario programmé.
- **Suivi dans le temps** : les débits moyens et le nombre d'appareils connectés sont historisés, pour repérer une multiprise qui dégrade la liaison.
- **Présence** : repérer un téléphone qui apparaît derrière le CPL Wi-Fi du salon.

## Questions fréquentes

<details>
<summary><b>Faut-il garder tpPLC ?</b></summary>

Non, le plugin fait l'essentiel depuis Jeedom. Les deux peuvent cohabiter.
</details>

<details>
<summary><b>Les débits affichés sont plus élevés que mes tests de vitesse : pourquoi ?</b></summary>

Ce sont les débits **PHY**, c'est-à-dire la capacité brute de la liaison électrique. Le débit utile réel en est en général à peu près la moitié. Ils restent le meilleur indicateur de la qualité d'une liaison et de son évolution.
</details>

<details>
<summary><b>Pourquoi certains appareils n'ont pas d'adresse IP ?</b></summary>

Les CPL ne connaissent que les adresses MAC. Le plugin retrouve l'IP dans la table ARP du Jeedom, qu'il complète par un balayage léger du sous-réseau toutes les 10 minutes. Un appareil en veille, ou sur un autre sous-réseau, peut rester sans IP.
</details>

<details>
<summary><b>Est-ce risqué de changer le mot de passe du réseau CPL ?</b></summary>

Le bouton **Mot de passe du réseau** s'occupe de l'ordre (CPL distants d'abord, local en dernier) et refuse de commencer si un CPL surveillé est hors ligne ou si un code « PWD » (étiquette) manque. Un CPL resté sur l'ancien mot de passe ne revient pas tout seul : il faut le réassocier avec le bouton Pair. Ce code « PWD » n'est ni le mot de passe de l'interface web ni la clé Wi-Fi d'un TL-WPA8631P. Détails dans la [documentation](https://abarthau.github.io/Jeedom-cpl-tplink/fr_FR/).
</details>

<details>
<summary><b>Mon Jeedom est en Wi-Fi, ça peut marcher ?</b></summary>

En général non : les trames CPL sont des trames Ethernet que les points d'accès Wi-Fi ne relaient pas toujours. Branchez Jeedom en Ethernet sur la box ou sur un switch du même réseau qu'un CPL.
</details>

## Dépannage rapide

| Symptôme | Que faire |
|---|---|
| Démon NOK, « Socket brut refusé » | L'utilisateur `www-data` doit pouvoir utiliser `sudo` (installation Jeedom standard). |
| Aucun CPL trouvé | Vérifiez l'interface dans la configuration et que Jeedom est en Ethernet. Passez le log `tplinkcpld` en *Debug* : chaque trame émise et reçue y apparaît. |
| CPL « non Qualcomm » | Puce Broadcom : présence et modèle suivis, débits et actions non disponibles. |
| Un CPL reste hors ligne | Il est déclaré hors ligne après deux scans sans réponse. Vérifiez qu'il est dans le même réseau CPL (même mot de passe réseau). |

Plus de détails dans la [documentation](https://abarthau.github.io/Jeedom-cpl-tplink/fr_FR/).

## Signaler un problème

Ouvrez une [issue](https://github.com/abarthau/Jeedom-cpl-tplink/issues/new/choose) en indiquant :

- le modèle et la version matérielle de vos CPL (étiquette : « Ver: x.x ») ;
- les versions de Jeedom et de Debian ;
- l'extrait du log `tplinkcpld` en mode *Debug* au moment du problème.

## Pour les développeurs

```
plugin_info/          info.json, installation, page de configuration, icône
core/class/           classe PHP du plugin (équipements, commandes, démon, carte)
core/php/             point d'entrée des messages du démon
core/template/        widget de la carte (dashboard et mobile)
desktop/              page du plugin, carte du réseau (SVG, sans bibliothèque)
resources/tplinkcpld/ démon Python : trames HomePlug AV (homeplug.py), MAC → IP (hosts.py)
tests/                tests unitaires (réseau CPL simulé), lancés sous n'importe quel OS
docs/                 documentation et illustrations (publiées par GitHub Pages)
```

```
python3 -m unittest discover -s tests
php tests/php/watchdog_test.php
```

Les contributions sont les bienvenues, en particulier des captures réseau de tpPLC (Wireshark, filtre `eth.type == 0x88e1`) pour ajouter les LED et le mode économie d'énergie.

## Licence et mentions

Ce plugin est distribué sous licence [GNU GPL v3 ou ultérieure](LICENSE). Les formats de trames s'appuient sur [open-plc-utils](https://github.com/qca/open-plc-utils) (Qualcomm Atheros, licence BSD), sur faifa et sur [pla-util](https://github.com/serock/pla-util).

Plugin communautaire et indépendant : il n'est ni développé, ni soutenu, ni approuvé par TP-Link. « TP-Link » et les noms de modèles cités sont des marques de leurs propriétaires respectifs.
