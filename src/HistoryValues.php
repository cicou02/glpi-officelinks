<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

/**
 * Valeurs neutres écrites dans l'historique de GLPI (glpi_logs).
 *
 * L'historique garde qui a changé quoi et quand, jamais la valeur : un
 * chemin ou une racine y apparaît sous la forme « ******** », comme les
 * réglages sécurisés du cœur (Config::logConfigChange()).
 *
 * - ajout       : « » → « ******** »
 * - modification : « ******** » → « ******** »
 * - suppression : « ******** » → « »
 *
 * Classe pure, sans dépendance à GLPI.
 */
final class HistoryValues
{
    /** Même masque que le cœur pour les réglages sécurisés. */
    public const MASK = '********';

    /**
     * Valeur d'historique pour un chemin : vide si absent, masque sinon.
     */
    public static function forPath(string $path): string
    {
        return $path === '' ? '' : self::MASK;
    }

    /**
     * Neutralise une valeur d'historique de chemin écrite en clair (1.x).
     */
    public static function neutralizePath(?string $value): string
    {
        return ($value === null || $value === '') ? '' : self::MASK;
    }

    /**
     * Neutralise une ligne d'historique de configuration écrite en clair
     * (1.x) par Config::logConfigChange() : ancienne valeur
     * « nom (contexte) valeur », nouvelle valeur « valeur ».
     *
     * @param list<string> $names Réglages concernés.
     *
     * @return array{string, string}|null [ancienne, nouvelle] neutralisées,
     *         ou null si la ligne ne concerne pas ces réglages ou est déjà neutre.
     */
    public static function neutralizeConfigLog(string $context, array $names, string $old_value, string $new_value): ?array
    {
        foreach ($names as $name) {
            $prefix = $name . ' (' . $context . ') ';
            if (!str_starts_with($old_value, $prefix)) {
                continue;
            }
            $old_rest = substr($old_value, strlen($prefix));
            $neutral  = [
                $prefix . ($old_rest === '' ? '' : self::MASK),
                $new_value === '' ? '' : self::MASK,
            ];
            return $neutral === [$old_value, $new_value] ? null : $neutral;
        }
        return null;
    }
}
