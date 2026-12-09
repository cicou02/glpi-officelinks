<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

use InvalidArgumentException;

/**
 * Génération des liens d'ouverture à l'affichage, à partir du chemin UNC
 * canonique stocké. Classe pure, sans dépendance à GLPI.
 *
 * Format validé sur le parc (Edge, Microsoft 365) :
 *   ms-word:ofe|u|file://hôte/DFS/dossier/Nom%20du%20fichier.docx
 *
 * Registre extensible : une entrée = extensions, application, icône Tabler,
 * schéma d'URI Office.
 */
final class LinkBuilder
{
    /**
     * Commande Office « ouvrir en édition ».
     *
     * La commande « ofv » (lecture seule) n'est pas utilisée : la
     * spécification Office URI Schemes ne la prévoit que pour des URI
     * http(s) ; pour un fichier file:// du DFS, Office l'ignore et ouvre en
     * édition (constaté sur le parc).
     */
    public const MODE_EDIT = 'ofe';

    /**
     * @var array<string, array{application: string, icon: string, scheme: string, extensions: list<string>}>
     */
    private const OFFICE_TYPES = [
        'word' => [
            'application' => 'Word',
            'icon'        => 'ti-file-type-doc',
            'scheme'      => 'ms-word',
            'extensions'  => ['doc', 'docx', 'docm', 'dot', 'dotx', 'dotm', 'rtf'],
        ],
        'excel' => [
            'application' => 'Excel',
            'icon'        => 'ti-file-type-xls',
            'scheme'      => 'ms-excel',
            'extensions'  => ['xls', 'xlsx', 'xlsm', 'xlsb', 'xltx', 'xltm', 'csv'],
        ],
        'powerpoint' => [
            'application' => 'PowerPoint',
            'icon'        => 'ti-file-type-ppt',
            'scheme'      => 'ms-powerpoint',
            'extensions'  => ['ppt', 'pptx', 'pptm', 'pps', 'ppsx', 'potx'],
        ],
        'visio' => [
            'application' => 'Visio',
            'icon'        => 'ti-sitemap',
            'scheme'      => 'ms-visio',
            'extensions'  => ['vsd', 'vsdx', 'vsdm'],
        ],
    ];

    /**
     * Type Office du fichier, ou null s'il n'a pas d'application associée
     * (pdf, html, txt, images...).
     *
     * @return array{key: string, application: string, icon: string, scheme: string}|null
     */
    public static function officeType(string $canonical): ?array
    {
        $extension = self::extension($canonical);
        foreach (self::OFFICE_TYPES as $key => $type) {
            if (in_array($extension, $type['extensions'], true)) {
                return [
                    'key'         => $key,
                    'application' => $type['application'],
                    'icon'        => $type['icon'],
                    'scheme'      => $type['scheme'],
                ];
            }
        }
        return null;
    }

    /**
     * Vrai si Office peut recevoir ce chemin par un lien ms-word: & co.
     *
     * Limite constatée sur le parc (Edge, Microsoft 365, 2026-12-09) : le
     * navigateur encode tout caractère non ASCII en UTF-8 (%E2%80%99 pour
     * « ’ ») avant de passer le lien à Office, et Office ne décode que les
     * séquences ASCII (%20…). Aucune forme ne fonctionne (UTF-8, Windows-1252,
     * %uXXXX, double encodage, file:////, chemin UNC brut) : un chemin qui
     * contient un caractère non ASCII, dans un dossier ou dans le nom, n'est
     * pas ouvert par Office. On ne propose alors que « Copier le chemin ».
     *
     * @param string $canonical Chemin renvoyé par PathNormalizer::normalize().
     */
    public static function isOfficeLaunchable(string $canonical): bool
    {
        return preg_match('/[^\x00-\x7F]/', $canonical) !== 1;
    }

    /**
     * URI Office d'ouverture en édition (ms-word:ofe|u|file://...), ou null
     * pour un type non Office ou un chemin qu'Office ne peut pas recevoir
     * (voir isOfficeLaunchable()).
     *
     * @param string $canonical Chemin renvoyé par PathNormalizer::normalize().
     */
    public static function officeUri(string $canonical): ?string
    {
        $type = self::officeType($canonical);
        if ($type === null || !self::isOfficeLaunchable($canonical)) {
            return null;
        }
        return $type['scheme'] . ':' . self::MODE_EDIT . '|u|' . PathNormalizer::toFileUri($canonical);
    }

    /**
     * URI file:// du fichier (« Afficher dans l'Explorateur »).
     *
     * Avec la stratégie Edge IntranetFileLinksEnabled, un lien vers un
     * fichier ouvre l'Explorateur sur son dossier parent, fichier
     * sélectionné (il n'est pas lancé). Conditions : page GLPI en HTTPS et
     * en zone Intranet local, fichier en zone Intranet local.
     */
    public static function explorerUri(string $canonical): string
    {
        return PathNormalizer::toFileUri($canonical);
    }

    /**
     * Nom du fichier (dernier segment).
     */
    public static function fileName(string $canonical): string
    {
        $position = strrpos($canonical, '\\');
        return $position === false ? $canonical : substr($canonical, $position + 1);
    }

    /**
     * Toutes les extensions Office connues, par type (pour le JavaScript).
     *
     * @return array<string, array{application: string, extensions: list<string>}>
     */
    public static function officeExtensions(): array
    {
        $result = [];
        foreach (self::OFFICE_TYPES as $key => $type) {
            $result[$key] = ['application' => $type['application'], 'extensions' => $type['extensions']];
        }
        return $result;
    }

    private static function extension(string $canonical): string
    {
        $name     = self::fileName($canonical);
        $position = strrpos($name, '.');
        return $position === false ? '' : mb_strtolower(substr($name, $position + 1), 'UTF-8');
    }
}
