<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

/**
 * Recherche sur les chemins chiffrés (option B, décision du 2026-12-02).
 *
 * Le chiffrement (nonce aléatoire) empêche toute recherche SQL : le plugin
 * déchiffre les chemins en PHP et ne renvoie à GLPI que la liste des
 * documents correspondants. Adapté à un volume modeste (quelques milliers
 * de chemins). La recherche porte sur le chemin complet ; l'affichage de la
 * colonne ne montre que le nom du fichier.
 *
 * Classe pure, sans dépendance à GLPI.
 */
final class PathSearch
{
    /**
     * Vrai si le chemin correspond au critère, avec la sémantique des
     * critères texte de GLPI : sans tenir compte de la casse, « ^ » ancre
     * au début, « $ » ancre à la fin.
     *
     * @param string $searchtype contains | equals | notequals (la négation
     *                           de « contains » est portée par $nott).
     */
    public static function matches(string $path, string $searchtype, string $value): bool
    {
        $haystack = self::fold($path);
        $needle   = self::fold(trim($value));

        if ($searchtype === 'equals' || $searchtype === 'notequals') {
            $equal = $haystack === $needle;
            return $searchtype === 'equals' ? $equal : !$equal;
        }

        $start = str_starts_with($needle, '^');
        $end   = strlen($needle) > ($start ? 1 : 0) && str_ends_with($needle, '$');
        $core  = substr($needle, $start ? 1 : 0, strlen($needle) - ($start ? 1 : 0) - ($end ? 1 : 0));

        return match (true) {
            $start && $end => $haystack === $core,
            $start         => str_starts_with($haystack, $core),
            $end           => str_ends_with($haystack, $core),
            default        => str_contains($haystack, $core),
        };
    }

    /**
     * Identifiants des documents dont le chemin correspond.
     *
     * @param iterable<int, string> $paths Chemins déchiffrés, par identifiant de document.
     *
     * @return list<int>
     */
    public static function matchingIds(iterable $paths, string $searchtype, string $value): array
    {
        $ids = [];
        foreach ($paths as $id => $path) {
            if (self::matches($path, $searchtype, $value)) {
                $ids[] = (int) $id;
            }
        }
        sort($ids);
        return $ids;
    }

    private static function fold(string $value): string
    {
        return mb_strtolower($value, 'UTF-8');
    }
}
