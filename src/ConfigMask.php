<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

/**
 * Masquage des entrées de configuration sur la page du plugin (2.0,
 * option B) : la liste est en écriture seule, les valeurs complètes ne sont
 * jamais envoyées au navigateur. Chaque dossier d'un chemin UNC est réduit
 * à ses trois premiers caractères suivis de « ••• » :
 *
 *   \\internal.example.com\DFS\Informatique → \\int•••\DFS\Inf•••
 *   I: = \\srv\Partage$                     → I: = \\srv\Par•••
 *
 * But : ne pas lire l'arborescence d'un coup d'œil, tout en reconnaissant
 * l'entrée à supprimer. Classe pure, sans dépendance à GLPI.
 */
final class ConfigMask
{
    public const VISIBLE_CHARS = 3;
    public const MASK          = '•••';

    /**
     * Chemin UNC canonique (« \\hôte\partage\… ») masqué.
     */
    public static function maskPath(string $path): string
    {
        if (!str_starts_with($path, '\\\\')) {
            return self::maskSegment($path);
        }
        $segments = explode('\\', substr($path, 2));
        return '\\\\' . implode('\\', array_map([self::class, 'maskSegment'], $segments));
    }

    /**
     * Entrée telle qu'affichée par Settings::entries() : « chemin »,
     * « I: = chemin » ou « chemin = chemin ». La lettre de lecteur n'est pas
     * masquée.
     */
    public static function maskEntry(string $entry): string
    {
        $parts = explode(' = ', $entry, 2);
        if (count($parts) === 2) {
            $left = PathNormalizer::normalizeDriveKey($parts[0]) !== null ? $parts[0] : self::maskPath($parts[0]);
            return $left . ' = ' . self::maskPath($parts[1]);
        }
        return self::maskPath($entry);
    }

    private static function maskSegment(string $segment): string
    {
        if (mb_strlen($segment, 'UTF-8') <= self::VISIBLE_CHARS) {
            return $segment;
        }
        return mb_substr($segment, 0, self::VISIBLE_CHARS, 'UTF-8') . self::MASK;
    }
}
