<?php

/**
 * OfficeLinks — tests de la recherche sur les chemins déchiffrés.
 *
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Officelinks\Tests;

use GlpiPlugin\Officelinks\PathSearch;
use PHPUnit\Framework\TestCase;

final class PathSearchTest extends TestCase
{
    private const PATH = '\\\\internal.example.com\\DFS\\Informatique\\Inventaire\\Licences Office 2019.xlsx';

    public function testContainsIsCaseInsensitive(): void
    {
        $this->assertTrue(PathSearch::matches(self::PATH, 'contains', 'inventaire'));
        $this->assertTrue(PathSearch::matches(self::PATH, 'contains', 'LICENCES office'));
        $this->assertTrue(PathSearch::matches(self::PATH, 'contains', '  .xlsx  '));
        $this->assertFalse(PathSearch::matches(self::PATH, 'contains', 'Comptabilité'));
    }

    public function testAccentsAndUnicode(): void
    {
        $path = '\\\\h\\DFS\\Équipe Été\\Résumé.docx';
        $this->assertTrue(PathSearch::matches($path, 'contains', 'équipe été'));
        $this->assertTrue(PathSearch::matches($path, 'contains', 'RÉSUMÉ'));
    }

    public function testAnchors(): void
    {
        $this->assertTrue(PathSearch::matches(self::PATH, 'contains', '^\\\\internal'));
        $this->assertFalse(PathSearch::matches(self::PATH, 'contains', '^DFS'));
        $this->assertTrue(PathSearch::matches(self::PATH, 'contains', '2019.xlsx$'));
        $this->assertFalse(PathSearch::matches(self::PATH, 'contains', 'Office$'));
        $this->assertTrue(PathSearch::matches(self::PATH, 'contains', '^' . strtoupper(self::PATH) . '$'));
    }

    public function testEquals(): void
    {
        $this->assertTrue(PathSearch::matches(self::PATH, 'equals', strtolower(self::PATH)));
        $this->assertFalse(PathSearch::matches(self::PATH, 'equals', 'Inventaire'));
        $this->assertTrue(PathSearch::matches(self::PATH, 'notequals', 'Inventaire'));
        $this->assertFalse(PathSearch::matches(self::PATH, 'notequals', self::PATH));
    }

    public function testDollarAloneIsLiteral(): void
    {
        $this->assertTrue(PathSearch::matches('\\\\h\\Partage$\\a.docx', 'contains', '$'));
        $this->assertTrue(PathSearch::matches('\\\\h\\Partage$\\a.docx', 'contains', 'partage$\\'));
    }

    public function testMatchingIds(): void
    {
        $paths = [
            12 => '\\\\h\\DFS\\RH\\Contrat.docx',
            3  => '\\\\h\\DFS\\Info\\Inventaire.xlsx',
            7  => '\\\\h\\DFS\\RH\\Fiche de poste.docx',
        ];
        $this->assertSame([7, 12], PathSearch::matchingIds($paths, 'contains', '\\rh\\'));
        $this->assertSame([], PathSearch::matchingIds($paths, 'contains', 'compta'));
        $this->assertSame([3], PathSearch::matchingIds($paths, 'equals', '\\\\h\\dfs\\info\\inventaire.xlsx'));
    }

    // --- whereCriteria() : hook addWhere (audit 2.0, F1 et F2) ---

    private const COLUMN = 'glpi_documents.id';

    /**
     * @param array<int, string> $paths
     * @param list<int>          $with_path
     *
     * @return array<mixed>
     */
    private function where(bool $can_view, array $paths, array $with_path, mixed $nott, mixed $val, string $type, int &$calls = 0): array
    {
        return PathSearch::whereCriteria(
            self::COLUMN,
            $can_view,
            static function () use ($paths, &$calls): array {
                $calls++;
                return $paths;
            },
            static function () use ($with_path, &$calls): array {
                $calls++;
                return $with_path;
            },
            $nott,
            $val,
            $type
        );
    }

    public function testNoDocumentRightMatchesNothingAndDecryptsNothing(): void
    {
        $paths = [20 => '\\\\h\\DFS\\RH\\salaires.xlsx'];
        foreach (['contains', 'equals', 'notequals', 'empty'] as $type) {
            foreach ([false, true] as $nott) {
                $calls = 0;
                $this->assertSame(
                    [self::COLUMN => 0],
                    $this->where(false, $paths, [20], $nott, '^\\\\h\\DFS\\RH', $type, $calls),
                    "$type / nott=" . var_export($nott, true)
                );
                $this->assertSame(0, $calls, 'aucun déchiffrement sans droit de lecture');
            }
        }
    }

    public function testMatchingIdsComeOnlyFromTheVisibleScope(): void
    {
        // Le fournisseur ne renvoie que les documents des entités visibles :
        // un document d'une autre entité ne peut pas apparaître dans le critère.
        $visible = [7 => '\\\\corp.test\\DFS\\Board\\a.docx'];
        $this->assertSame([self::COLUMN => [7]], $this->where(true, $visible, [7], 0, '^\\\\corp.test\\DFS\\Board\\', 'contains'));
        $this->assertSame([self::COLUMN => 0], $this->where(true, $visible, [7], 0, '^\\\\corp.test\\DFS\\Board\\s', 'contains'));
        $this->assertSame(['NOT' => [self::COLUMN => [7]]], $this->where(true, $visible, [7], 1, 'board', 'contains'));
    }

    public function testEmptySearchUsesVisibleIdsOnly(): void
    {
        $this->assertSame(['NOT' => [self::COLUMN => [7, 9]]], $this->where(true, [], [7, 9], 0, '', 'empty'));
        $this->assertSame(['NOT' => [['NOT' => [self::COLUMN => [7, 9]]]]], $this->where(true, [], [7, 9], 1, '', 'empty'));
        $this->assertSame([self::COLUMN => ['>', 0]], $this->where(true, [], [], 0, '', 'empty'));
    }

    public function testBlankContainsAndNonStringValue(): void
    {
        $calls = 0;
        $this->assertSame([self::COLUMN => ['>', 0]], $this->where(true, [1 => '\\\\h\\a.docx'], [1], 0, '  ', 'contains', $calls));
        $this->assertSame(0, $calls, 'pas de déchiffrement pour « contient » vide');
        $this->assertSame([self::COLUMN => 0], $this->where(true, [1 => '\\\\h\\a.docx'], [1], 0, ['x'], 'equals'));
    }
}
