# Changelog

## 2026-12-31 — 1.8

- **Taille du widget** : la carte se redispose pour occuper toute la place, du bandeau large à la colonne étroite, et suit l'étirement en direct sur le dashboard et dans un Design.
- Largeur et hauteur réglables sur la fiche « Maillage CPL », avec un aperçu aux mêmes proportions.
- Dans un Design, la carte récupère la place du titre quand il est masqué.

## 2026-12-31 — 1.7.1

- Vérification du DPW : autres moyens de lecture pour les adaptateurs qui refusent le premier (dont les modèles Wi-Fi), et message qui précise la réponse de l'adaptateur.
- Le champ DPW s'appelle « Powerline Key / DPW » : c'est le même code, nommé différemment selon les étiquettes.

## 2026-12-31 — 1.7

- **Version matérielle** (4.0, 4.40…) sur la fiche de chaque adaptateur : lue sur son interface web si elle y figure, sinon à recopier de l'étiquette.
- **Firmwares** : la comparaison ne se fait plus qu'entre adaptateurs du même modèle **et** de la même version matérielle, et le lien TP-Link ouvre la page de cette version. Auparavant, un V4.0 pouvait être renvoyé vers un firmware V4.40, incompatible.
- **Widget** : plus aucune couleur de fond, celui de Jeedom reste visible. Les apparences ne changent que les couleurs des liaisons et des cadres.

## 2026-12-31 — 1.6

- **Apparences du widget** : automatique (thème de Jeedom), clair, foncé, bleu nuit, pastel, contraste élevé (adapté au daltonisme), avec aperçu sur la fiche « Maillage CPL ».
- **Vérification du DPW** : bouton **Vérifier** à côté du champ, avant même de sauvegarder, et **Vérifier les DPW** pour toutes les fiches. Repère une faute de frappe ou deux adaptateurs inversés, sans rien modifier. Uniquement à la demande.
- Le changement de mot de passe réseau est refusé si le DPW d'un adaptateur distant est reconnu faux.
- Un DPW saisi en minuscules ou sans tirets est accepté.

## 2026-12-31 — 1.5

- **Carte sur le dashboard** : un widget affiche le maillage des CPL (liens, débits, rôles, adaptateurs hors ligne) sur le dashboard et en version mobile, redessiné à chaque scan. Bouton **Carte sur le dashboard** de la page du plugin.
- **Surveillance automatique** : redémarre le **coordinateur du moment** (CCo), qui n'est pas forcément l'adaptateur relié à Jeedom. S'il est introuvable, ou s'il y en a plusieurs, tout le réseau est redémarré. L'ancien réglage « adaptateur local » est converti.
- **Coordinateur instable** : message si deux coordinateurs coexistent plus de 5 minutes, ou si le rôle change au moins 3 fois en 24 heures (désactivable).

## 2026-12-24 — 1.4.1

- Le changement du mot de passe de tout le réseau est refusé, sans rien modifier, tant qu'un adaptateur surveillé est hors ligne.
- Documentation : différence entre mot de passe du réseau, DPW, interface web et clé Wi-Fi ; récupérer un adaptateur resté sur l'ancien mot de passe.

## 2026-12-21 — 1.4

- **Opérations sur tout le réseau** : redémarrage de tous les adaptateurs et nouveau mot de passe réseau sur tous les adaptateurs, toujours le local en dernier. Le changement de mot de passe est refusé sans rien modifier s'il manque le DPW d'un adaptateur distant.
- **Surveillance automatique** (désactivée par défaut) : nombre d'adaptateurs hors ligne, durée avant d'agir, action (adaptateur local ou tout le réseau), délai entre deux actions, maximum par jour ; adaptateurs exclus ; coupure de la prise connectée d'un adaptateur si le redémarrage n'a pas suffi.
- **Firmwares** : étiquette « plus ancien » quand un adaptateur du même modèle a une version plus récente, lien vers la page de téléchargement TP-Link.
- Documentation : limiter les désynchronisations, pourquoi le plugin ne flashe pas les firmwares.

## 2026-12-20 — 1.3

Corrections après les premiers essais sur un vrai réseau de 5 CPL :

- Un CPL qui ne répond pas à la question collective (liaison faible, trame perdue) est réinterrogé directement avant d'être déclaré hors ligne.
- Carte : les débits ne se chevauchent plus (chaque étiquette cherche une place libre le long de sa flèche, sur un fond qui masque les traits) ; les liens d'un CPL qui ne répond pas sont grisés en pointillés ; cases plus larges pour les noms longs.
- Tuiles : l'état est une petite pastille dans le coin, les noms sur deux lignes restent lisibles.
- Tableau d'état : noms sans l'objet parent, type détecté affiché quand le modèle n'est pas choisi, liens vers un CPL muet signalés « ne répond pas ».

## 2026-12-20 — 1.2

- Appareils connectés derrière chaque CPL : MAC, adresse IP (table ARP, balayage léger du sous-réseau) et nom, dans la fiche, sur la carte et en commandes.
- Détection du type de CPL : TL-WPA8631P reconnu par son interface web (IP remplie automatiquement), CPL simple sans IP, nom fabricant des puces Broadcom.
- Documentation illustrée (carte, architecture, fiche, installation pas à pas), FAQ, exemples de scénarios, formulaires d'issue GitHub.

## 2026-12-20 — 1.1

- Carte graphique du réseau CPL : adaptateurs, liaisons et débits dans chaque sens, rafraîchie automatiquement.

## 2026-12-20 — 1.0

- Première version : découverte des adaptateurs CPL, présence, rôle, débits PHY par lien, firmware et puce.
- Actions : redémarrage, appairage et sortie du réseau, changement du mot de passe réseau (local, ou à distance avec le DPW), réinitialisation usine.
- TL-WPA8631P : joignabilité IP et lien vers l'interface web.
