<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

use DBmysql;
use Document;

/**
 * Migration 1.x → 2.0 : remplace par des valeurs neutres (HistoryValues)
 * les chemins et réglages que les versions 1.x ont écrits en clair dans
 * glpi_logs. Idempotente. Décision du 2026-12-02 : les entrées existantes
 * sont réécrites (qui et quand sont conservés, seule la valeur disparaît).
 */
final class LegacyHistory
{
    private const TABLE = 'glpi_logs';

    /**
     * @return int Nombre de lignes modifiées.
     */
    public static function neutralize(): int
    {
        return self::neutralizeDocumentPaths() + self::neutralizeConfigChanges();
    }

    /**
     * Historique des documents : option de recherche « Chemin réseau ».
     */
    private static function neutralizeDocumentPaths(): int
    {
        $count = 0;
        $rows  = self::db()->request([
            'SELECT' => ['id', 'old_value', 'new_value'],
            'FROM'   => self::TABLE,
            'WHERE'  => [
                'itemtype'         => Document::class,
                'id_search_option' => DocumentPath::SEARCH_OPTION_ID,
            ],
        ]);
        foreach ($rows as $row) {
            $old = HistoryValues::neutralizePath($row['old_value'] ?? null);
            $new = HistoryValues::neutralizePath($row['new_value'] ?? null);
            if ($old === (string) $row['old_value'] && $new === (string) $row['new_value']) {
                continue;
            }
            self::db()->update(self::TABLE, ['old_value' => $old, 'new_value' => $new], ['id' => (int) $row['id']]);
            $count++;
        }
        return $count;
    }

    /**
     * Historique de la configuration (Config::logConfigChange() : type
     * Config, élément 1, ancienne valeur « nom (contexte) valeur »).
     */
    private static function neutralizeConfigChanges(): int
    {
        $count    = 0;
        $patterns = [];
        foreach (PluginConfig::SECURED_KEYS as $name) {
            $patterns[] = ['old_value' => ['LIKE', $name . ' (' . PluginConfig::CONTEXT . ')%']];
        }
        $rows = self::db()->request([
            'SELECT' => ['id', 'old_value', 'new_value'],
            'FROM'   => self::TABLE,
            'WHERE'  => [
                'itemtype' => 'Config',
                'OR'       => $patterns,
            ],
        ]);
        foreach ($rows as $row) {
            $neutral = HistoryValues::neutralizeConfigLog(
                PluginConfig::CONTEXT,
                PluginConfig::SECURED_KEYS,
                (string) $row['old_value'],
                (string) $row['new_value']
            );
            if ($neutral === null) {
                continue;
            }
            self::db()->update(
                self::TABLE,
                ['old_value' => $neutral[0], 'new_value' => $neutral[1]],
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
