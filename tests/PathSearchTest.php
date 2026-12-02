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
}
