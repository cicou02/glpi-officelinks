<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

use DBmysql;

/**
 * Accès à la table glpi_plugin_officelinks_documents (un chemin par document).
 *
 * Seul le chemin UNC canonique est stocké, chiffré par GLPIKey (voir
 * PathCipher) ; les URI sont générées à l'affichage.
 */
final class DocumentPath
{
    public const TABLE = 'glpi_plugin_officelinks_documents';

    /**
     * Identifiant de l'option de recherche « Chemin réseau » (Document).
     *
     * GLPI ne tient aucun registre des identifiants des plugins : valeur
     * choisie hors des identifiants du cœur (littéraux <= 4000, statuts
     * 4000 + n, champs personnalisés 45000 + n). Ne JAMAIS la changer : les
     * lignes d'historique (glpi_logs.id_search_option) y font référence.
     */
    public const SEARCH_OPTION_ID = 21500;

    /** Colonne chiffrée, déclarée au hook secured_fields (rotation de clé). */
    public const SECURED_FIELD = self::TABLE . '.unc_path';

    /**
     * Chemin UNC canonique (déchiffré) du document, ou null s'il n'en a pas
     * ou s'il ne peut pas être déchiffré.
     */
    public static function get(int $documents_id): ?string
    {
        if ($documents_id <= 0) {
            return null;
        }

        $iterator = self::db()->request([
            'SELECT' => ['unc_path'],
            'FROM'   => self::TABLE,
            'WHERE'  => ['documents_id' => $documents_id],
            'LIMIT'  => 1,
        ]);
        foreach ($iterator as $row) {
            return PathCipher::create()->decrypt($row['unc_path'] ?? null);
        }
        return null;
    }

    /**
     * Vrai si le document a une ligne (même indéchiffrable).
     */
    public static function exists(int $documents_id): bool
    {
        return $documents_id > 0
            && count(self::db()->request([
                'SELECT' => ['id'],
                'FROM'   => self::TABLE,
                'WHERE'  => ['documents_id' => $documents_id],
                'LIMIT'  => 1,
            ])) > 0;
    }

    /**
     * Crée ou remplace le chemin du document (chemin déjà normalisé et validé).
     *
     * @throws \RuntimeException Clé de chiffrement de GLPI indisponible :
     *                           rien n'est écrit.
     */
    public static function save(int $documents_id, string $unc_path): void
    {
        if ($documents_id <= 0) {
            return;
        }

        $encrypted = PathCipher::create()->encrypt($unc_path);
        $now       = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');

        if (!self::exists($documents_id)) {
            self::db()->insert(self::TABLE, [
                'documents_id'  => $documents_id,
                'unc_path'      => $encrypted,
                'date_creation' => $now,
                'date_mod'      => $now,
            ]);
            return;
        }

        self::db()->updateOrInsert(
            self::TABLE,
            [
                'unc_path' => $encrypted,
                'date_mod' => $now,
            ],
            ['documents_id' => $documents_id]
        );
    }

    /**
     * Supprime le chemin du document (sans effet s'il n'en a pas).
     */
    public static function delete(int $documents_id): void
    {
        if ($documents_id <= 0) {
            return;
        }
        self::db()->delete(self::TABLE, ['documents_id' => $documents_id]);
    }

    /**
     * Chemins déchiffrés des documents visibles, par identifiant de document
     * (recherche, option B). Les valeurs indéchiffrables sont ignorées.
     *
     * @param array<mixed> $scope Critères sur glpi_documents (restriction
     *                            d'entité de l'utilisateur) : seuls ces
     *                            documents sont déchiffrés (audit 2.0, F1).
     *
     * @return array<int, string>
     */
    public static function visibleDecrypted(array $scope): array
    {
        $cipher = PathCipher::create();
        $paths  = [];
        $rows   = self::db()->request(self::scopedQuery([self::TABLE . '.documents_id', self::TABLE . '.unc_path'], $scope));
        foreach ($rows as $row) {
            $path = $cipher->decrypt($row['unc_path'] ?? null);
            if ($path !== null) {
                $paths[(int) $row['documents_id']] = $path;
            }
        }
        return $paths;
    }

    /**
     * Identifiants des documents visibles ayant une ligne (chemin enregistré).
     *
     * @param array<mixed> $scope Voir visibleDecrypted().
     *
     * @return list<int>
     */
    public static function visibleDocumentIds(array $scope): array
    {
        $ids = [];
        foreach (self::db()->request(self::scopedQuery([self::TABLE . '.documents_id'], $scope)) as $row) {
            $ids[] = (int) $row['documents_id'];
        }
        return $ids;
    }

    /**
     * Requête sur la table du plugin, jointe aux documents et restreinte par
     * $scope.
     *
     * @param list<string> $select
     * @param array<mixed> $scope
     *
     * @return array<string, mixed>
     */
    private static function scopedQuery(array $select, array $scope): array
    {
        return [
            'SELECT'     => $select,
            'FROM'       => self::TABLE,
            'INNER JOIN' => [
                'glpi_documents' => [
                    'ON' => [
                        self::TABLE      => 'documents_id',
                        'glpi_documents' => 'id',
                    ],
                ],
            ],
            'WHERE'      => $scope,
        ];
    }

    /**
     * Migration 1.x → 2.0 : chiffre les chemins encore stockés en clair.
     * Idempotente (les valeurs déjà chiffrées sont ignorées).
     *
     * @return int Nombre de lignes chiffrées.
     *
     * @throws \RuntimeException Clé de chiffrement de GLPI indisponible.
     */
    public static function encryptLegacyRows(PathCipher $cipher): int
    {
        $count = 0;
        $rows  = self::db()->request([
            'SELECT' => ['id', 'unc_path'],
            'FROM'   => self::TABLE,
        ]);
        foreach ($rows as $row) {
            $value = (string) ($row['unc_path'] ?? '');
            if (!PathCipher::isPlaintext($value)) {
                continue;
            }
            self::db()->update(
                self::TABLE,
                ['unc_path' => $cipher->encrypt($value)],
                ['id' => (int) $row['id']]
            );
            $count++;
        }
        return $count;
    }

    private static function db(): DBmysql
    {
        /** @var DBmysql $DB */
        global $DB;
        return $DB;
    }
}
