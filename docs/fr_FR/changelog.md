# Changelog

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
