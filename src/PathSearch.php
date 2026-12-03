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

    /**
     * Critère SQL renvoyé à GLPI par le hook addWhere (option « Chemin réseau »).
     *
     * Sécurité (audit 2.0, F1 et F2) :
     * - sans droit de lecture des Documents, aucun déchiffrement et aucune
     *   correspondance : GLPI appelle aussi ce hook pour un critère « méta »
     *   ajouté à une recherche sur les tickets, changements, FAQ, matériels…,
     *   sans vérifier ce droit ;
     * - les chemins et identifiants fournis par $paths et $with_path sont
     *   limités aux entités visibles par l'appelant : la liste d'identifiants
     *   apparaît dans le texte SQL (renvoyé par l'API v1 avec rawdata=1) et ne
     *   doit rien révéler des autres entités.
     *
     * Ne jamais renvoyer [] : GLPI se rabattrait sur un LIKE sur le texte
     * chiffré.
     *
     * @param string                       $column     Colonne d'identifiant (glpi_documents.id).
     * @param bool                         $can_view   Document::canView() pour l'utilisateur courant.
     * @param callable(): array<int,string> $paths     Chemins déchiffrés visibles, par document.
     * @param callable(): list<int>        $with_path  Documents visibles ayant une ligne.
     * @param mixed                        $nott       Négation demandée par GLPI.
     * @param mixed                        $val        Valeur saisie.
     *
     * @return array<mixed>
     */
    public static function whereCriteria(
        string $column,
        bool $can_view,
        callable $paths,
        callable $with_path,
        mixed $nott,
        mixed $val,
        string $searchtype
    ): array {
        $none = [$column => 0];
        if (!$can_view) {
            // Ni « NOT » ni « vide » : aucun document, quelle que soit la demande.
            return $none;
        }

        if ($searchtype === 'empty') {
            // Documents sans chemin (une ligne indéchiffrable compte comme un chemin).
            $ids      = $with_path();
            $criteria = $ids === [] ? [$column => ['>', 0]] : ['NOT' => [$column => $ids]];
            return $nott ? ['NOT' => [$criteria]] : $criteria;
        }

        $value = is_string($val) ? $val : '';
        if (trim($value) === '' && $searchtype === 'contains') {
            // « contient » sans valeur : aucune restriction (comportement de GLPI).
            return [$column => ['>', 0]];
        }

        $ids      = self::matchingIds($paths(), $searchtype, $value);
        $criteria = $ids === [] ? $none : [$column => $ids];
        return $nott ? ['NOT' => $criteria] : $criteria;
    }

    private static function fold(string $value): string
    {
        return mb_strtolower($value, 'UTF-8');
    }
}
