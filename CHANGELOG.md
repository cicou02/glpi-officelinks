# Changelog

Format inspiré de [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/).

## [Non publié]

## [2.0.1] - 2026-12-09

### Corrigé

- **Chemins avec accents ou caractères spéciaux** (`é`, `’`, `ç`, espace
  insécable…), dans un dossier ou dans le nom du fichier : « Ouvrir dans
  Word » (et Excel, PowerPoint, Visio) aboutissait à « fichier introuvable ».
  Le navigateur encode ces caractères avant de passer le lien à Office, qui
  ne sait pas les décoder ; aucun autre encodage ne fonctionne (testé sur le
  parc : UTF-8, Windows-1252, `%uXXXX`, double encodage, `file:////`, chemin
  UNC brut). Pour ces chemins, le bouton est remplacé par un message
  invitant à copier le chemin et à l'ouvrir depuis l'application ; l'aperçu
  le signale dès la saisie. « Copier le chemin » fonctionne pour tous les
  chemins.

## [2.0.0] - 2026-12-02

Version axée sur la confidentialité des chemins réseau. **Mise à jour depuis
1.x : sauvegarder d'abord la base et `config/glpicrypt.key`** (migration non
réversible sans sauvegarde ; voir le README, « Mise à jour de 1.x vers 2.0 »).

### Sécurité

- Chemins réseau **chiffrés en base** avec la clé de GLPI (`GLPIKey`,
  `config/glpicrypt.key`) ; colonne déclarée au hook `secured_fields`
  (rotation de clé `glpi:security:change_key`). Sans clé lisible, aucun
  chemin n'est enregistré.
- Migration : colonne `unc_path` en `TEXT`, chemins existants chiffrés à la
  mise à jour. **Irréversible sans sauvegarde** de la base : une version 1.x
  réinstallée afficherait le texte chiffré. Sauvegarder aussi
  `config/glpicrypt.key`.
- **Historique neutre** : un changement de chemin est historisé sans valeur
  (« ******** »), seuls l'auteur et la date restent visibles. Les entrées
  écrites en clair par les versions 1.x sont réécrites à la mise à jour
  (chemins des documents et réglages du plugin).
- **Configuration chiffrée** : racines, lecteurs et alias chiffrés dans
  `glpi_configs` (hook `secured_configs`) ; l'historique de la configuration
  n'affiche plus que « ******** ». Sans clé lisible, la configuration n'est
  pas enregistrée.
- **Aperçu sans configuration** : les racines, lettres de lecteur et alias ne
  sont plus envoyés au navigateur. L'aperçu vérifie la forme du chemin ; les
  racines sont vérifiées à l'enregistrement.
- **Chemin masqué dans l'interface et le code source** : la fiche n'affiche
  que le nom du fichier. « Ouvrir dans … » passe par `front/open.php`
  (contrôle du droit de lecture, revalidation, redirection vers l'URI
  Office) ; « Copier le chemin » le demande à `front/path.php` au clic.
  Requêtes venant d'un autre site refusées (`Sec-Fetch-Site`).
- **Champ en écriture seule** : vide à l'affichage ; saisir un chemin le
  remplace, un champ vide le **conserve**, la case « Supprimer le chemin
  réseau » l'efface. Via l'API : `_officelinks_remove=1` pour supprimer.
- Message de refus sans le chemin saisi.
- **Colonne et recherche « Chemin réseau »** (Gestion > Documents) : la
  colonne affiche le nom du fichier (jamais le chemin) ; la recherche porte
  sur le chemin complet, déchiffré et filtré côté serveur (« contient »,
  « est », « n'est pas », « est vide », casse ignorée). Tri désactivé sur
  cette colonne. La recherche ne porte que sur les documents que
  l'utilisateur peut lire (droit de lecture des Documents et entités
  actives) : sans ce droit, y compris depuis une recherche sur les tickets,
  la FAQ ou les matériels, aucun chemin n'est déchiffré ni comparé, et la
  colonne reste vide ; la requête SQL générée ne mentionne aucun document
  d'une autre entité.
- **Page de configuration en écriture seule** : les racines, lecteurs et
  alias enregistrés sont affichés partiellement masqués
  (`\\int•••\DFS\Inf•••`) et ne sont jamais envoyés en entier au
  navigateur ; une case supprime une entrée, un champ « Ajouter » en crée.
  Les erreurs sur une entrée existante affichent sa forme masquée. Une liste
  modifiée entre-temps (autre administrateur, formulaire renvoyé) n'est pas
  écrasée : chaque liste porte l'empreinte de sa valeur enregistrée, et rien
  n'est appliqué ni recoché si elle a changé.

### Supprimé

- Bouton « Afficher dans l'Explorateur » et son option : le lien `file://`
  exposait le chemin dans la page (et une redirection serveur vers `file://`
  est bloquée par les navigateurs).

### Modifié

- Recette fonctionnelle validée sur GLPI 12.0.2 (README, `docs/compat.md`).
- README : statut du projet (conçu pour un usage interne, testé dans un seul
  environnement, fourni sans garantie) et licence GPL-3.0-or-later expliquée.
- `SECURITY.md` : signalement privé des vulnérabilités.

## [1.0.0] - 2026-11-20

Première version publiée.

### Ajouté

- Squelette du plugin : `setup.php`, `hook.php` (table
  `glpi_plugin_officelinks_documents`, configuration `plugin:officelinks`
  vide par défaut), `composer.json`, `docs/compat.md`.
- Classe pure `PathNormalizer` (normalisation, validation et encodage
  `file://` des chemins UNC) et exception `InvalidPathException` à motifs
  stables, avec leurs tests PHPUnit.
- Page de configuration (Configuration > Plugins > OfficeLinks, droit
  « config » en mise à jour) : racines autorisées, lettres de lecteur,
  alias d'hôtes, option des liens `file://`. Rien n'est enregistré tant
  qu'une ligne est invalide.
- Champ « Chemin réseau » sur la fiche Document (création et modification) :
  normalisation et validation côté serveur, enregistrement du chemin UNC
  canonique, suppression si le champ est vidé ou si le document est purgé.
- Boutons d'ouverture sous le champ : « Ouvrir dans Word/Excel/PowerPoint/
  Visio » (`ofe`), « Copier le chemin » et, si
  l'option est activée, « Afficher dans l'Explorateur » (dossier parent en
  `file://`). Le chemin enregistré est revalidé à l'affichage : hors racine,
  aucun lien d'ouverture n'est généré.
- JavaScript : aperçu du chemin normalisé pendant la saisie, préremplissage
  du nom du document, copie avec repli pour GLPI servi en http. Tests Node
  comparant l'aperçu aux résultats de PathNormalizer.
- Option de recherche « Chemin réseau » (identifiant 21500) dans
  Gestion > Documents : colonne affichable et critère de recherche.
- Historique du document : une ligne « Chemin réseau : ancien → nouveau » à
  chaque modification ou suppression du chemin. Au-delà de 255 caractères
  (limite de `glpi_logs`), la fin du chemin est conservée, précédée de « … ».
- Suppression du bouton « Lecture seule » (`ofv` ignoré par Office pour les
  chemins `file://`).
- Traduction française (fr_FR, fr_CA, fr_BE) ; fichiers anglais (en_GB,
  en_US) pour qu'un utilisateur anglophone ne reçoive pas la langue par
  défaut de l'instance. Outil `tools/locales.php` (extraction, mise à jour
  des .po, compilation des .mo) et test de cohérence des traductions.
- « Afficher dans l'Explorateur » pointe vers le fichier : avec
  `IntranetFileLinksEnabled`, l'Explorateur s'ouvre sur le dossier, fichier
  sélectionné.
- README complet : installation, mise à jour, configuration, utilisation,
  déploiement GPO (zone Intranet local, `AutoLaunchProtocolsFromOrigins`,
  `IntranetFileLinksEnabled`), limites connues, dépannage.
- README en anglais (`README.md`) et en français (`README.fr.md`).
- Mise à jour : le bouton « Mettre à jour » de GLPI vide lui-même le cache
  des templates (plus besoin de `cache:clear` quand la version change). La
  page de configuration affiche la version installée et signale une version
  plus récente publiée sur GitHub.
- Actions GitHub : tests (PHP 8.2 à 8.4, Node) et construction de l'archive
  de release `officelinks-X.Y.Z.zip` (fichiers du plugin uniquement).

### Sécurité (audit avant v1.0.0)

Audit avec la méthode Cloudflare *security-audit-skill* et zizmor : aucune
vulnérabilité confirmée. Renforcements appliqués :

- Chemins : refus des caractères invisibles de mise en forme (catégorie
  Unicode Cf, dont U+200B, U+FEFF, U+061C, U+00AD) et des séparateurs de
  ligne/paragraphe, ainsi que de `¥ ₩ ∕ ∖` (convertis en séparateurs par
  certaines pages de code Windows). Même contrôle dans l'aperçu JavaScript.
- Le chemin n'est enregistré qu'une fois la mise à jour du Document acceptée
  par GLPI (y compris pour deux enregistrements dans la même seconde).
- Nouveau document : le champ et la configuration utilisée par l'aperçu ne
  sont proposés qu'avec le droit « Documents » en création (plus avec le
  seul droit d'ajout de suivi).
- Installation et mise à jour : suppression des chemins dont le document
  n'existe plus.
- Configuration : un alias dont la source contient « = » est relu
  correctement ; la page signale les entrées enregistrées invalides
  (ignorées, supprimées au prochain enregistrement).
- JavaScript : écouteurs limités au bloc du plugin ; message de mise à jour
  insensible aux motifs `$&` d'un tag GitHub.
- Release : construction et tests sans droit d'écriture, publication dans un
  job séparé (tag uniquement) qui vérifie le sha256 de l'archive ; version
  validée et passée par variable d'environnement ; actions épinglées par SHA
  avec Dependabot ; `persist-credentials: false` ; exécutions concurrentes
  sérialisées.
