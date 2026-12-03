<?php

/**
 * OfficeLinks — installation et désinstallation.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

use Glpi\DBAL\QuerySubQuery;
use GlpiPlugin\Officelinks\DocumentPath;
use GlpiPlugin\Officelinks\LegacyHistory;
use GlpiPlugin\Officelinks\LinkBuilder;
use GlpiPlugin\Officelinks\PathSearch;
use GlpiPlugin\Officelinks\Maintenance;
use GlpiPlugin\Officelinks\PathCipher;
use GlpiPlugin\Officelinks\PluginConfig;
use GlpiPlugin\Officelinks\Settings;

/**
 * Installation, réinstallation et mise à jour du plugin.
 *
 * GLPI appelle aussi cette fonction pour le bouton « Mettre à jour », affiché
 * quand PLUGIN_OFFICELINKS_VERSION diffère de la version enregistrée.
 *
 * Idempotente : la table n'est créée que si elle n'existe pas et seules
 * les clés de configuration absentes reçoivent leur valeur par défaut.
 *
 * @param array<string, mixed> $args Paramètres transmis par Plugin::install().
 *
 * @return bool
 */
function plugin_officelinks_install(array $args = []): bool
{
    /** @var DBmysql $DB */
    global $DB;

    // Sans clé de chiffrement lisible, l'installation échoue sans rien
    // modifier (ni table, ni données, ni configuration).
    $cipher = PathCipher::create();
    if (!$cipher->isAvailable()) {
        Session::addMessageAfterRedirect(
            htmlescape(__('OfficeLinks: the GLPI encryption key (config/glpicrypt.key) is unavailable; network paths cannot be encrypted.', 'officelinks')),
            false,
            ERROR
        );
        return false;
    }

    if (!$DB->tableExists(DocumentPath::TABLE)) {
        $charset   = DBConnection::getDefaultCharset();
        $collation = DBConnection::getDefaultCollation();
        $sign      = DBConnection::getDefaultPrimaryKeySignOption();

        // SQL brut autorisé uniquement pour CREATE/DROP TABLE.
        $DB->doQuery(
            "CREATE TABLE `" . DocumentPath::TABLE . "` (
                `id` int {$sign} NOT NULL AUTO_INCREMENT,
                `documents_id` int {$sign} NOT NULL DEFAULT '0',
                `unc_path` text COLLATE {$collation} DEFAULT NULL,
                `date_creation` timestamp NULL DEFAULT NULL,
                `date_mod` timestamp NULL DEFAULT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `documents_id` (`documents_id`),
                KEY `date_creation` (`date_creation`),
                KEY `date_mod` (`date_mod`)
            ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation} ROW_FORMAT=DYNAMIC"
        );
    }

    // 2.0 : chemins chiffrés (PathCipher / GLPIKey). Le texte chiffré est
    // plus long que le chemin : la colonne passe de VARCHAR(1024) à TEXT,
    // puis les chemins encore en clair (1.x) sont chiffrés.
    $fields = $DB->listFields(DocumentPath::TABLE, false);
    if (strtolower((string) ($fields['unc_path']['Type'] ?? '')) !== 'text') {
        $migration = new Migration(PLUGIN_OFFICELINKS_VERSION);
        $migration->changeField(DocumentPath::TABLE, 'unc_path', 'unc_path', 'text');
        $migration->executeMigration();
    }
    DocumentPath::encryptLegacyRows($cipher);

    // Chemins orphelins : document purgé pendant que le plugin était
    // désactivé (hook item_purge non appelé). Supprimés pour qu'un identifiant
    // de document réutilisé ne récupère jamais un ancien chemin.
    $DB->delete(DocumentPath::TABLE, [
        'NOT' => [
            'documents_id' => new QuerySubQuery([
                'SELECT' => 'id',
                'FROM'   => Document::getTable(),
            ]),
        ],
    ]);

    // Valeurs par défaut (tout vide, liens file:// désactivés) sans écraser
    // une configuration existante. L'autoloader du plugin est actif ici
    // (Plugin::install() appelle Plugin::load(), cf. docs/compat.md).
    // Les réglages sécurisés sont chiffrés par GLPI (hook secured_configs,
    // actif ici : Plugin::load() appelle plugin_init avant l'installation).
    try {
        $current = Config::getConfigurationValues(PluginConfig::CONTEXT);
        $missing = array_diff_key(Settings::defaultStored(), $current);
        if ($missing !== []) {
            PluginConfig::assertCanEncrypt();
            Config::setConfigurationValues(PluginConfig::CONTEXT, $missing);
        }

        // 2.0 : réglages encore en clair (1.x) chiffrés.
        PluginConfig::encryptLegacyValues();
    } catch (RuntimeException) {
        Session::addMessageAfterRedirect(
            htmlescape(__('OfficeLinks: the GLPI encryption key (config/glpicrypt.key) is unavailable; network paths cannot be encrypted.', 'officelinks')),
            false,
            ERROR
        );
        return false;
    }

    // 2.0 : chemins et réglages écrits en clair dans l'historique par les
    // versions 1.x remplacés par « ******** » (qui et quand sont conservés).
    LegacyHistory::neutralize();

    // Installation ou mise à jour (bouton « Mettre à jour » de GLPI) : les
    // templates du plugin ont pu changer, GLPI ne les recompilerait pas.
    if (!Maintenance::resetTemplateCache()) {
        trigger_error('OfficeLinks: unable to fully clear the compiled templates cache.', E_USER_WARNING);
    }

    return true;
}

/**
 * Options de recherche ajoutées par le plugin.
 *
 * « Chemin réseau » sur Document : affichable comme colonne et utilisable
 * comme critère dans Gestion > Documents. Jointure « child » :
 * glpi_documents.id = glpi_plugin_officelinks_documents.documents_id.
 * Sert aussi de libellé aux lignes d'historique des changements de chemin.
 *
 * @param string $itemtype
 *
 * @return array<int, array<string, mixed>>
 */
function plugin_officelinks_getAddSearchOptionsNew($itemtype): array
{
    if ($itemtype !== Document::class) {
        return [];
    }

    return [
        [
            'id'            => DocumentPath::SEARCH_OPTION_ID,
            'table'         => DocumentPath::TABLE,
            'field'         => 'unc_path',
            'name'          => __('Network path', 'officelinks'),
            'datatype'      => 'string',
            // Indispensable : sans 'itemtype', GLPI déduit la classe de la
            // table (getItemTypeForTable()), ne trouve aucune classe pour
            // glpi_plugin_officelinks_documents et l'affichage de la colonne
            // échoue (TypeError dans getItemForItemtype(null)). Document ne
            // traite pas le champ unc_path : affichage et recherche passent par
            // plugin_officelinks_giveItem() / plugin_officelinks_addWhere().
            'itemtype'      => Document::class,
            // Pas de modification en masse : elle contournerait la validation.
            'massiveaction' => false,
            // Valeur chiffrée (nonce aléatoire) : aucun tri possible en SQL.
            'nosort'        => true,
            'joinparams'    => [
                'jointype' => 'child',
            ],
        ],
    ];
}

/**
 * Affichage de la colonne « Chemin réseau » (hook giveItem, appelé par GLPI
 * pour les options dont la table est celle du plugin).
 *
 * La valeur en base est chiffrée : on n'affiche que le nom du fichier
 * (masquage), jamais le chemin. Le résultat doit être du HTML sûr.
 *
 * @param string               $itemtype
 * @param int|string           $search_option_id Identifiant de l'option (21500).
 * @param array<string, mixed> $data             Ligne de résultat.
 * @param string               $key              Clé « Document_21500 » dans $data.
 */
function plugin_officelinks_giveItem($itemtype, $search_option_id, $data, $key): string
{
    if ($itemtype !== Document::class || (int) $search_option_id !== DocumentPath::SEARCH_OPTION_ID) {
        return '';
    }

    // GLPI appelle aussi ce hook pour une colonne « méta » d'une recherche sur
    // les tickets, la FAQ, les matériels… sans vérifier le droit de lecture
    // des Documents : rien n'est déchiffré sans ce droit.
    if (!Document::canView()) {
        return '&nbsp;';
    }

    $stored = $data[$key][0]['name'] ?? null;
    if (!is_string($stored) || $stored === '') {
        // Pas de chemin : une espace insécable (une chaîne vide ferait
        // afficher la valeur brute par GLPI).
        return '&nbsp;';
    }

    $path = PathCipher::create()->decrypt($stored);
    if ($path === null) {
        return htmlescape('—');
    }
    return htmlescape(LinkBuilder::fileName($path));
}

/**
 * Critère de recherche sur « Chemin réseau » (hook addWhere).
 *
 * Option B : les chemins sont déchiffrés en PHP et filtrés (PathSearch) ;
 * GLPI reçoit seulement la liste des documents correspondants.
 *
 * @param string     $link
 * @param int|bool   $nott       Négation (« ne contient pas »).
 * @param string     $itemtype
 * @param int|string $search_option_id
 * @param string     $val
 * @param string     $searchtype contains, equals, notequals, empty…
 *
 * @return array<mixed>
 */
function plugin_officelinks_addWhere($link, $nott, $itemtype, $search_option_id, $val, $searchtype): array
{
    if ($itemtype !== Document::class || (int) $search_option_id !== DocumentPath::SEARCH_OPTION_ID) {
        return [];
    }

    // Droit de lecture des Documents (critère « méta » depuis une autre
    // recherche) et restriction aux entités actives de l'utilisateur : voir
    // PathSearch::whereCriteria(). Le déchiffrement n'a lieu qu'à la demande.
    $scope = getEntitiesRestrictCriteria(Document::getTable(), '', '', true);

    return PathSearch::whereCriteria(
        Document::getTable() . '.id',
        Document::canView(),
        static fn (): array => DocumentPath::visibleDecrypted($scope),
        static fn (): array => DocumentPath::visibleDocumentIds($scope),
        $nott,
        $val,
        (string) $searchtype
    );
}

/**
 * Désinstallation : suppression de la table et de toute la configuration.
 *
 * @return bool
 */
function plugin_officelinks_uninstall(): bool
{
    /** @var DBmysql $DB */
    global $DB;

    $DB->dropTable(DocumentPath::TABLE, true);

    // Supprime toutes les clés du contexte, y compris d'éventuelles
    // clés ajoutées par une version ultérieure.
    $keys = array_keys(Config::getConfigurationValues(PluginConfig::CONTEXT));
    if ($keys !== []) {
        Config::deleteConfigurationValues(PluginConfig::CONTEXT, $keys);
    }

    return true;
}
