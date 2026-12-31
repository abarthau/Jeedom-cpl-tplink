# Plugin CPL TP-Link

Ce plugin surveille et pilote les adaptateurs CPL TP-Link (TL-PA8015P, TL-WPA8631P, TL-PA8010P…) directement depuis Jeedom, sans l'utilitaire tpPLC.

<p align="center"><img src="../images/capture-carte.png" alt="Carte du réseau CPL sur un vrai réseau de 5 adaptateurs"></p>

## Principe

<p align="center"><img src="../images/architecture.svg" alt="Fonctionnement du plugin"></p>

Les adaptateurs CPL se gèrent avec des messages « HomePlug AV » envoyés au niveau Ethernet (ethertype `0x88E1`), pas en IP. Le démon du plugin :

1. interroge tous les adaptateurs en diffusion : chacun répond, y compris ceux qui sont de l'autre côté du courant porteur ;
2. repère l'adaptateur **local**, celui qui est branché au réseau de Jeedom ;
3. demande à chaque adaptateur son rôle et ses débits vers les autres ;
4. envoie le tout à Jeedom.

Il recommence à chaque intervalle de scan (60 s par défaut).

## Configuration du plugin

<p align="center"><img src="../images/capture-install-3-config.png" alt="Configuration du plugin"></p>

| Paramètre | Rôle |
|---|---|
| Interface réseau | carte Ethernet reliée aux CPL (`auto` = celle de la route par défaut) |
| Intervalle de scan | en secondes, 15 minimum |
| Créer automatiquement | crée un équipement pour chaque nouvel adaptateur détecté |
| Port interne | communication Jeedom ↔ démon (55131) |

Jeedom doit être en **Ethernet** : en Wi-Fi, les trames HomePlug ne passent en général pas.

## Équipements

Le bouton **Scanner le réseau CPL** de la page du plugin crée un équipement par CPL trouvé. Vous pouvez aussi en ajouter un à la main avec son adresse MAC.

<p align="center"><img src="../images/capture-install-4-scan.png" alt="Scanner le réseau CPL"></p>

<p align="center"><img src="../images/capture-fiche.png" alt="Fiche d'un adaptateur (MAC, IP et firmware masqués)"></p>

| Champ | Utilité |
|---|---|
| Adresse MAC | identifiant de l'adaptateur (rempli par le scan) |
| Modèle | sert à comparer les firmwares et au lien de téléchargement |
| Version matérielle | « Ver » de l'étiquette, par exemple 4.0 ou 4.40 ; voir [Firmwares](#firmwares) |
| Adresse IP | facultatif, pour le TL-WPA8631P : surveille la joignabilité IP et ouvre son interface web |
| Powerline Key / DPW | code « PWD » ou « Powerline Key » de l'étiquette ; il ne sert qu'à changer à distance le mot de passe réseau de cet adaptateur ; il est stocké chiffré |

## Commandes

| Commande | Type | Description |
|---|---|---|
| Connecté | info binaire | l'adaptateur répond (passe à 0 après deux scans sans réponse) |
| Rôle | info | `CCo` (coordinateur du réseau), `STA` ; « local » pour celui branché à Jeedom |
| Débit émission / réception moyen | info, Mb/s, historisée | moyenne des débits PHY vers les autres adaptateurs |
| Liens CPL | info texte | détail par adaptateur : `Salon ↑612 ↓580 | Bureau ↑300 ↓280 Mb/s` |
| Nombre de liens, IP joignable, Adaptateur local, Vu pour la dernière fois, Dernière action | info (masquées) | |
| Rafraîchir | action | relance un scan immédiat |
| Redémarrer | action | redémarre l'adaptateur (coupure d'environ 1 minute) |
| Appairer (bouton Pair) | action (masquée) | équivaut à un appui sur le bouton Pair |
| Quitter le réseau CPL | action (masquée, confirmation) | l'adaptateur prend un mot de passe aléatoire |
| Réinitialisation usine | action (masquée, confirmation) | retour aux réglages d'usine, il faut ensuite ré-appairer |

Les débits sont des débits **PHY** (débits de la couche physique, entre adaptateurs). Le débit utile réel en est à peu près la moitié.

## Carte du réseau

En haut de la page du plugin, la carte montre tous les adaptateurs et les liaisons entre eux :

- chaque liaison est dessinée par **deux flèches**, une par sens de transmission, avec le débit PHY de ce sens (émission de l'un = réception de l'autre) ;
- couleur : vert ≥ 300 Mb/s, orange entre 100 et 300, rouge < 100 ; l'épaisseur suit le débit ;
- cadre bleu : l'adaptateur relié à Jeedom ; pointillés : adaptateur hors ligne ;
- survol d'une flèche : détail du sens ; clic sur un adaptateur : ouverture de sa fiche.

La carte reprend le dernier scan du démon et se redessine toutes les 15 secondes. Elle montre la capacité de chaque liaison, pas le volume de données qui y passe : les adaptateurs ne remontent pas ce trafic.

Exemple réel ci-dessus : le CPL Fontaine ne répond pas, il est en pointillés ; les débits rouges (< 100 Mb/s) trahissent des prises sur des circuits différents ou éloignées.

### Carte sur le dashboard

Le bouton **Carte sur le dashboard** (section *Gestion*) crée un équipement « Maillage CPL » dont le widget est cette carte, en version compacte. Choisissez son **objet parent** et sauvegardez : la carte apparaît dans cet objet, sur le dashboard et en version mobile.

- Elle se redessine après chaque scan ; l'heure du dernier scan est affichée en dessous.
- **Taille** : la carte occupe toute la place du widget et se redispose selon sa forme (bandeau large, carré, colonne). Étirez le widget en mode édition du dashboard, ou donnez sa largeur et sa hauteur sur la fiche « Maillage CPL ». Dans un bandeau, comptez au moins 200 pixels de haut pour 5 adaptateurs.
- **Dans un Design** : ajoutez l'équipement « Maillage CPL », puis étirez-le en mode édition. Sa taille y est indépendante de celle du dashboard. Les options du Design permettent aussi de masquer le nom et de rendre le fond transparent.
- Son **apparence** se choisit sur la fiche de l'équipement « Maillage CPL », avec un aperçu : automatique, clair ou pastel (pour un thème clair), foncé ou bleu nuit (pour un thème sombre), ou contraste élevé (couleurs distinguables en cas de daltonisme, sur les deux thèmes). Seules les couleurs des liaisons et des cadres changent : le widget n'a pas de fond, celui de Jeedom reste visible. Sauvegardez, puis rechargez le dashboard.
- Le bouton de rafraîchissement lance un scan immédiat ; pour un administrateur, un clic sur un adaptateur ouvre sa fiche.
- Pour la retirer, supprimez l'équipement « Maillage CPL ».

<p align="center"><img src="../images/widget-apparences.png" alt="Les apparences du widget : automatique, clair, foncé, bleu nuit, pastel, contraste élevé" width="700"><br><sub>Les six apparences (données d'exemple) : automatique, clair, foncé, bleu nuit, pastel, contraste élevé.</sub></p>

### Tableau d'état

Sous les tuiles, un tableau résume tout le réseau : modèle, MAC, état, rôle (CCo = coordinateur du réseau, STA = station), débit moyen dans chaque sens, liens vers les autres CPL, firmware et date du dernier contact.

<p align="center"><img src="../images/capture-etat.png" alt="Tableau d'état du réseau CPL (MAC et firmwares masqués)"></p>

<p align="center"><sub>Schéma de principe de la carte, avec des débits élevés :</sub><br><img src="../images/carte-reseau.svg" alt="Carte du réseau CPL, exemple" width="600"></p>

## Appareils connectés derrière chaque CPL

La fiche de chaque adaptateur liste les appareils branchés derrière lui (en Ethernet, ou en Wi-Fi pour un TL-WPA8631P), avec leur adresse MAC, leur adresse IP et leur nom. La carte affiche leur nombre, et le détail au survol d'un adaptateur.

- Les CPL ne connaissent que les **adresses MAC**. Le démon demande à chaque adaptateur la liste des MAC qu'il relaie (message HomePlug AV standard `CM_BRG_INFO`).
- L'**adresse IP** vient de la table ARP de Jeedom. Pour qu'elle soit plus complète, le démon envoie toutes les 10 minutes un paquet vide à chaque adresse du sous-réseau local (/22 maximum). Cette option se désactive dans la configuration du plugin.
- Le **nom** vient de la résolution DNS inverse, que la plupart des box fournissent à partir des noms DHCP.
- La liste peut être incomplète : un adaptateur ne garde que les appareils qui ont communiqué récemment, et un appareil sur un autre sous-réseau n'aura pas d'IP.

## Type de CPL

Le champ « Type détecté » de la fiche indique ce que le scan a appris :

- un **TL-WPA8631P** a sa propre interface réseau, avec une adresse MAC voisine de celle de sa partie CPL. Le démon la repère, lit le nom du modèle sur sa page web et remplit son adresse IP ;
- un CPL **sans interface IP** est signalé comme « CPL simple » (TL-PA8015P, TL-PA8010P…) ;
- un CPL à puce **Broadcom** donne directement son nom de fabricant.

Le champ « Modèle » est rempli automatiquement tant qu'il est sur « Autre » ; un modèle choisi à la main n'est jamais remplacé.

## Ajouter un adaptateur au réseau

1. Branchez le nouvel adaptateur.
2. Sur la fiche d'un adaptateur déjà dans le réseau, cliquez sur **Appairer**.
3. Dans les 2 minutes, appuyez sur le bouton Pair du nouvel adaptateur.

## Comprendre les mots de passe

| | Mot de passe du réseau CPL | Mot de passe de l'appareil (DPW) |
|---|---|---|
| Rôle | former le réseau : les adaptateurs ne communiquent qu'avec ceux qui ont le même | autoriser le changement du mot de passe réseau d'un adaptateur **à distance** |
| Combien | un seul, commun à tous les adaptateurs | un par adaptateur, tous différents |
| Valeur | celle que vous choisissez, ou une valeur aléatoire après un appairage par le bouton Pair | code « PWD » ou « Powerline Key » de l'étiquette (c'est la même chose), de la forme `ABCD-EFGH-IJKL-MNOP` |
| Modifiable | oui | non, le plugin ne le change jamais |

Pour modifier un adaptateur distant, l'adaptateur local chiffre le nouveau mot de passe réseau avec une clé calculée à partir du DPW du destinataire : il faut donc avoir lu l'étiquette de l'appareil. Le DPW ne passe pas en clair sur le courant porteur, et Jeedom le stocke chiffré. L'adaptateur local n'en a pas besoin : Jeedom lui parle directement par Ethernet.

**Ne pas confondre**, sur un TL-WPA8631P, le DPW avec :

- le mot de passe de l'**interface web**, qui ouvre la page d'administration de l'adaptateur ;
- la **clé Wi-Fi**, utilisée par les téléphones et les ordinateurs.

Ni l'un ni l'autre ne sert au plugin.

### Vérifier un DPW

Après avoir saisi le code sur la fiche d'un adaptateur, cliquez sur **Vérifier**, à côté du champ (inutile de sauvegarder avant). Le bouton **Vérifier les DPW** de la page du plugin contrôle d'un coup toutes les fiches enregistrées et donne le résultat dans le centre de messages. Rien n'est modifié sur les adaptateurs, et la vérification ne se fait qu'à la demande.

| Résultat | Signification |
|---|---|
| Correct | le code est bien celui de cet adaptateur |
| Incorrect | faute de frappe, ou étiquette d'un autre adaptateur ; si le vrai code est enregistré sur une autre fiche, le plugin dit laquelle |
| Invérifiable | l'adaptateur n'a pas répondu, ou ne laisse pas lire sa clé : on ne peut rien en conclure. Le message donne entre parenthèses la réponse à chaque essai, utile pour signaler un problème |
| Probablement incorrect | l'adaptateur répond que la clé ne correspond pas, sans que le plugin ait pu la lire |

Le démon lit dans l'adaptateur la clé dérivée de son DPW et la compare à celle du code saisi. Cette clé n'est ni affichée, ni écrite dans les logs, ni transmise à Jeedom.

Avant un changement du mot de passe réseau, le DPW des adaptateurs distants est contrôlé de la même façon : s'il est reconnu faux, le changement est refusé. Un code invérifiable ne bloque pas.

### Si un adaptateur est hors ligne pendant le changement

Il garde l'ancien mot de passe et **ne se resynchronise pas tout seul** quand il revient. Pour le récupérer :

1. cliquez sur **Appairer** sur la fiche d'un adaptateur du réseau, puis appuyez dans les 2 minutes sur le bouton Pair de l'adaptateur isolé ;
2. si ça ne suffit pas, réinitialisez-le aux paramètres d'usine (bouton de l'appareil), puis appairez-le.

C'est pourquoi le changement sur tout le réseau est refusé tant qu'un adaptateur surveillé est hors ligne.

## Changer le mot de passe du réseau CPL

Le mot de passe réseau (clé NMK) isole votre réseau CPL de celui des voisins. **L'ordre compte** :

1. Pour chaque adaptateur **distant**, saisissez son DPW (étiquette), sauvegardez, puis cliquez sur **Changer le mot de passe réseau**.
2. Terminez par l'adaptateur **local**. Aucun DPW n'est nécessaire pour lui.

Si vous changez d'abord l'adaptateur local, les autres ne sont plus joignables : il faut alors leur appliquer la même clé à la main, avec le bouton Pair ou un reset. Un mot de passe vide remet la valeur d'usine `HomePlugAV`.

Le plus simple est de changer **tout le réseau d'un coup** (section suivante).

## Opérations sur tout le réseau

Deux boutons de la page du plugin (section *Gestion*) agissent sur tous les adaptateurs en ligne. Les adaptateurs distants passent toujours en premier et l'adaptateur **local en dernier** : c'est lui qui relaie les ordres vers les autres, il doit rester joignable jusqu'au bout.

- **Redémarrer le réseau** : redémarre tous les adaptateurs. Le réseau est coupé 1 à 2 minutes.
- **Mot de passe du réseau** : applique un nouveau mot de passe à tous les adaptateurs (saisi deux fois). Le DPW de chaque adaptateur distant doit être renseigné sur sa fiche : s'il en manque un, **rien n'est modifié** et le plugin dit lesquels compléter. Le changement est aussi refusé si un adaptateur est **hors ligne**, car il resterait sur l'ancien mot de passe. Pour en laisser un de côté volontairement, cochez **Ne pas surveiller** sur sa fiche (ou désactivez l'équipement) ; il faudra l'appairer à son retour.

Le résultat s'affiche dans le centre de messages de Jeedom, dans le log et au-dessus du tableau d'état. Dans un scénario, un bloc *Code* peut lancer `tplinkcpl::networkAction('reboot_all');`.

## Surveillance automatique

Quand des adaptateurs décrochent, le plugin peut redémarrer le réseau à votre place. À activer dans la configuration du plugin :

| Réglage | Rôle | Défaut |
|---|---|---|
| Activer la surveillance automatique | Marche / arrêt | non |
| Nombre d'adaptateurs hors ligne | Nombre minimal d'adaptateurs hors ligne en même temps pour agir | 1 |
| Durée hors ligne avant d'agir | Temps de coupure toléré avant d'agir (minutes, 2 minimum) | 5 |
| Action | Redémarrer le coordinateur du moment (CCo), ou tout le réseau, le local en dernier. Si le coordinateur est introuvable, ou s'il y en a plusieurs, tout le réseau est redémarré | coordinateur |
| Délai entre deux actions | Temps laissé au réseau pour se reformer (minutes, 5 minimum) | 30 |
| Nombre maximal d'actions par jour | Au-delà, plus d'action automatique jusqu'au lendemain, et vous êtes prévenu | 4 |
| Durée de coupure de la prise | Pour la coupure d'alimentation, voir ci-dessous (secondes) | 15 |

Sur la fiche de chaque adaptateur :

- **Ne pas surveiller** : pour un adaptateur éteint volontairement (prise commandée, fontaine l'hiver…). Hors ligne, il ne bloque pas non plus le changement de mot de passe de tout le réseau ;
- **Prise : couper / rallumer** : commandes d'une prise connectée (Zigbee, Z-Wave…) qui alimente l'adaptateur. Un adaptateur complètement décroché ne reçoit plus aucun ordre par le courant porteur : si le premier redémarrage n'a pas suffi, la surveillance coupe puis rallume sa prise à la tentative suivante. Préférez une prise simple, sans filtre, qui atténue peu le signal.

Chaque action est écrite dans le log et dans le centre de messages, ainsi que le retour à la normale.

### Le coordinateur du réseau

Les adaptateurs élisent entre eux un **coordinateur** (CCo) ; les autres sont des stations (STA). C'est normal, et ce n'est pas forcément l'adaptateur relié à Jeedom. Le rôle peut changer, par exemple après un redémarrage. Le rôle affiché pour un adaptateur hors ligne est le dernier connu.

Avec l'option **Prévenir si le coordinateur est instable** (active par défaut, même sans la surveillance automatique), un message apparaît dans le centre de messages dans deux cas :

- **deux coordinateurs** en ligne pendant plus de 5 minutes : le réseau est coupé en deux. Si leurs « Réseau (NID) » diffèrent, ils n'ont sans doute plus le même mot de passe et il faut réappairer celui qui est à part ; s'ils sont identiques, c'est sans doute la liaison qui est trop faible ;
- **au moins 3 changements** de coordinateur en 24 heures : le réseau se coupe et se reforme. Les changements qui suivent un redémarrage demandé depuis Jeedom ne sont pas comptés.

Le plus souvent, la partie coupée du réseau n'est plus joignable du tout depuis Jeedom : ses adaptateurs apparaissent alors simplement **hors ligne**, sans alerte de double coordinateur.

## Firmwares

Le tableau d'état affiche le firmware de chaque adaptateur, et une étiquette **plus ancien** quand un autre adaptateur du même modèle **et de la même version matérielle** a une version plus récente : des firmwares différents sur un même réseau causent souvent des décrochages. L'icône <i>télécharger</i> ouvre la page TP-Link de cette version matérielle.

**Renseignez la version matérielle** sur chaque fiche. Un firmware n'est prévu que pour une seule : celui d'un TL-WPA8631P V4.40 ne convient pas à un V4.0. Elle est inscrite sur l'étiquette (« Ver: 4.0 »). Le plugin la remplit lui-même si l'interface web de l'adaptateur l'indique, mais un CPL simple comme le TL-PA8015P n'en a pas. Tant qu'elle manque, le tableau affiche **V ? à renseigner**, le firmware n'est pas comparé, et la page TP-Link s'ouvre sur la version matérielle que TP-Link a choisie par défaut : vérifiez-la avant tout téléchargement.

La mise à jour elle-même se fait avec tpPLC (TL-PA8015P) ou depuis l'interface web (TL-WPA8631P). Le plugin ne flashe pas les firmwares : chaque adaptateur a son propre fichier de paramètres (MAC, clés), une erreur ou une coupure pendant l'écriture peut rendre l'adaptateur inutilisable, et TP-Link ne publie ni format ni outil pour l'automatiser. Les numéros de version TP-Link (« V3_190917 ») ne correspondent pas non plus à ceux que la puce annonce : la disponibilité d'une mise à jour ne peut pas être vérifiée de façon fiable.

## Limiter les désynchronisations

1. Branchez les appareils qui parasitent (pompe, moteur, chargeur, alimentation de LED) **dans la prise filtrée** du CPL, pas à côté.
2. Branchez chaque CPL directement au mur, sans multiprise ni parasurtenseur.
3. Évitez de traverser plusieurs disjoncteurs différentiels ou un tableau secondaire.
4. Utilisez un mot de passe réseau personnel (pas `HomePlugAV`).
5. Gardez le même firmware, le plus récent, sur les adaptateurs d'un même modèle et d'une même version matérielle.
6. Désactivez le mode économie d'énergie dans tpPLC si un adaptateur sans appareil actif semble se mettre en veille.

Le mode économie d'énergie ne peut pas encore être réglé depuis le plugin : son message n'est pas documenté. Une capture Wireshark de tpPLC (filtre `eth.type == 0x88e1`) pendant que vous l'activez puis le désactivez permettrait de l'ajouter.

## Dépannage

- **Aucun adaptateur trouvé** : vérifiez l'interface choisie et que Jeedom est en Ethernet. Passez le log `tplinkcpld` en *debug* pour voir les trames émises et reçues.
- **« Socket brut refusé »** : l'utilisateur www-data doit pouvoir utiliser `sudo`, ce qui est le cas sur une installation Jeedom standard.
- **Adaptateur « non Qualcomm »** : la puce est probablement Broadcom. Sa présence est suivie, mais les débits et les actions ne sont pas disponibles.
