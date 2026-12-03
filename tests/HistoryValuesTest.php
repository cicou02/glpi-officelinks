<?php

/**
 * OfficeLinks — tests des valeurs neutres de l'historique.
 *
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Officelinks\Tests;

use GlpiPlugin\Officelinks\HistoryValues;
use PHPUnit\Framework\TestCase;

final class HistoryValuesTest extends TestCase
{
    private const CONTEXT = 'plugin:officelinks';
    private const NAMES   = ['allowed_roots', 'drive_mappings', 'host_aliases'];

    public function testPathValueNeverContainsThePath(): void
    {
        $this->assertSame('', HistoryValues::forPath(''));
        $this->assertSame('********', HistoryValues::forPath('\\\\h\\DFS\\RH\\Contrat.docx'));
    }

    public function testLegacyPathValues(): void
    {
        $this->assertSame('', HistoryValues::neutralizePath(null));
        $this->assertSame('', HistoryValues::neutralizePath(''));
        $this->assertSame('********', HistoryValues::neutralizePath('…\\RH\\Contrat.docx'));
        $this->assertSame('********', HistoryValues::neutralizePath('********'));
    }

    public function testConfigLogIsNeutralized(): void
    {
        $this->assertSame(
            ['allowed_roots (plugin:officelinks) ********', '********'],
            HistoryValues::neutralizeConfigLog(
                self::CONTEXT,
                self::NAMES,
                'allowed_roots (plugin:officelinks) ["\\\\\\\\h\\\\DFS"]',
                '["\\\\\\\\h\\\\DFS\\\\RH"]'
            )
        );
    }

    public function testConfigLogCreationAndDeletion(): void
    {
        // Création (ancienne valeur vide) ; nouvelle valeur JSON déjà vidée par Log::history().
        $this->assertSame(
            ['host_aliases (plugin:officelinks) ', '********'],
            HistoryValues::neutralizeConfigLog(self::CONTEXT, self::NAMES, 'host_aliases (plugin:officelinks) ', '{"a":"b"}')
        );
        $this->assertSame(
            ['drive_mappings (plugin:officelinks) ********', ''],
            HistoryValues::neutralizeConfigLog(self::CONTEXT, self::NAMES, 'drive_mappings (plugin:officelinks) {"I:":"x"}', '')
        );
    }

    public function testAlreadyNeutralOrUnrelatedLogsAreLeftAlone(): void
    {
        $this->assertNull(HistoryValues::neutralizeConfigLog(
            self::CONTEXT,
            self::NAMES,
            'allowed_roots (plugin:officelinks) ********',
            '********'
        ));
        $this->assertNull(HistoryValues::neutralizeConfigLog(self::CONTEXT, self::NAMES, 'enable_file_links (plugin:officelinks) 0', '1'));
        $this->assertNull(HistoryValues::neutralizeConfigLog(self::CONTEXT, self::NAMES, 'allowed_roots (plugin:other) x', 'y'));
        $this->assertNull(HistoryValues::neutralizeConfigLog(self::CONTEXT, self::NAMES, 'allowed_roots_extra (plugin:officelinks) x', 'y'));
    }
}
