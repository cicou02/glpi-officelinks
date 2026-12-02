<?php

/**
 * OfficeLinks — tests du masquage de la configuration et des changements
 * de la page en écriture seule.
 *
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Officelinks\Tests;

use GlpiPlugin\Officelinks\ConfigMask;
use GlpiPlugin\Officelinks\Settings;
use PHPUnit\Framework\TestCase;

final class ConfigMaskTest extends TestCase
{
    private const INFO   = '\\\\internal.example.com\\DFS\\Informatique';
    private const COMPTA = '\\\\internal.example.com\\DFS\\Compta';

    public function testMaskPath(): void
    {
        $this->assertSame('\\\\int•••\\DFS\\Inf•••', ConfigMask::maskPath(self::INFO));
        $this->assertSame('\\\\h\\s', ConfigMask::maskPath('\\\\h\\s'));
        $this->assertSame('\\\\srv\\Été•••', ConfigMask::maskPath('\\\\srv\\Été 2026'));
    }

    public function testMaskedValueNeverContainsTheFullPath(): void
    {
        $masked = ConfigMask::maskPath(self::INFO);
        $this->assertStringNotContainsString('internal', $masked);
        $this->assertStringNotContainsString('Informatique', $masked);
    }

    public function testMaskEntry(): void
    {
        $this->assertSame('I: = \\\\int•••\\DFS\\Inf•••', ConfigMask::maskEntry('I: = ' . self::INFO));
        $this->assertSame(
            '\\\\srv•••\\Inf••• = \\\\int•••\\DFS\\Inf•••',
            ConfigMask::maskEntry('\\\\srv-files01\\Informatique$ = ' . self::INFO)
        );
    }

    public function testEntriesFollowFormOrder(): void
    {
        $settings = new Settings([self::INFO, self::COMPTA], ['K:' => self::COMPTA, 'I:' => self::INFO]);

        $this->assertSame(
            [
                'allowed_roots'  => [self::INFO, self::COMPTA],
                'drive_mappings' => ['I: = ' . self::INFO, 'K: = ' . self::COMPTA],
                'host_aliases'   => [],
            ],
            (new Settings($settings->allowedRoots, ['I:' => self::INFO, 'K:' => self::COMPTA]))->entries()
        );
        $this->assertSame([], (new Settings())->entries()['allowed_roots']);
    }

    public function testRemoveAndAdd(): void
    {
        $current = new Settings([self::INFO, self::COMPTA], ['I:' => self::INFO]);

        $result = $current->applyChanges(
            ['allowed_roots' => [1]],
            ['allowed_roots' => "\n\\\\h\\Nouveau\n", 'drive_mappings' => 'K: = \\\\h\\Nouveau']
        );

        $this->assertSame([], $result['errors']);
        $this->assertSame([self::INFO, '\\\\h\\Nouveau'], $result['settings']->allowedRoots);
        $this->assertSame(['I:' => self::INFO, 'K:' => '\\\\h\\Nouveau'], $result['settings']->driveMappings);
    }

    public function testNoChangeKeepsEverything(): void
    {
        $current = new Settings([self::INFO], ['I:' => self::INFO], ['\\\\srv\\Info$' => self::INFO]);
        $result  = $current->applyChanges([], []);

        $this->assertSame([], $result['errors']);
        $this->assertEquals($current, $result['settings']);
    }

    public function testErrorOnExistingEntryIsMasked(): void
    {
        // Supprimer la seule racine rend le lecteur existant hors racine.
        $current = new Settings([self::INFO], ['I:' => self::INFO]);
        $result  = $current->applyChanges(['allowed_roots' => [0]], ['allowed_roots' => self::COMPTA]);

        $this->assertCount(1, $result['errors']);
        $error = $result['errors'][0];
        $this->assertSame('drive_mappings', $error['field']);
        $this->assertTrue($error['existing']);
        $this->assertSame(1, $error['line']);
        $this->assertSame(Settings::ERROR_OUTSIDE_ROOTS, $error['reason']);
        $this->assertSame('I: = \\\\int•••\\DFS\\Inf•••', $error['value']);
        $this->assertStringNotContainsString('Informatique', $error['value']);
    }

    public function testErrorOnAddedLineKeepsInputAndRelativeLine(): void
    {
        $current = new Settings([self::INFO, self::COMPTA]);
        $result  = $current->applyChanges([], ['allowed_roots' => "\\\\h\\ok\nnot a path"]);

        $this->assertCount(1, $result['errors']);
        $this->assertFalse($result['errors'][0]['existing']);
        $this->assertSame(2, $result['errors'][0]['line']);
        $this->assertSame('not a path', $result['errors'][0]['value']);
    }

    public function testUnknownIndexesAreIgnored(): void
    {
        $current = new Settings([self::INFO]);
        $result  = $current->applyChanges(['allowed_roots' => [5]], []);

        $this->assertSame([self::INFO], $result['settings']->allowedRoots);
    }
}
