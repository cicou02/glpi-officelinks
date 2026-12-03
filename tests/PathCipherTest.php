<?php

/**
 * OfficeLinks — tests de PathCipher.
 *
 * @license GPL-3.0-or-later
 */

namespace GlpiPlugin\Officelinks\Tests;

use GlpiPlugin\Officelinks\PathCipher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Doublure de GLPIKey : même format (XChaCha20-Poly1305, nonce aléatoire
 * en données associées, base64), même comportement sans clé (encrypt()
 * renvoie '', decrypt() renvoie la valeur reçue) ou avec une autre clé
 * (decrypt() renvoie '').
 */
final class FakeGlpiKey
{
    public function __construct(private readonly ?string $key)
    {
    }

    public function encrypt(string $string): string
    {
        if ($this->key === null) {
            return '';
        }
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        return base64_encode($nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($string, $nonce, $nonce, $this->key));
    }

    public function decrypt(?string $string): ?string
    {
        if (empty($string) || $this->key === null) {
            return $string;
        }
        $raw   = (string) base64_decode($string, true);
        $nonce = substr($raw, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        if (strlen($nonce) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES) {
            return '';
        }
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
            substr($raw, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES),
            $nonce,
            $nonce,
            $this->key
        );
        return $plain === false ? '' : $plain;
    }
}

final class PathCipherTest extends TestCase
{
    private const PATH = '\\\\internal.example.com\\DFS\\Informatique\\RH\\Dossier été #1\\Contrat & avenant.docx';

    private static function cipher(?string $key = null): PathCipher
    {
        return new PathCipher(new FakeGlpiKey($key ?? str_repeat('k', SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES)));
    }

    public function testRoundTrip(): void
    {
        $cipher    = self::cipher();
        $encrypted = $cipher->encrypt(self::PATH);

        $this->assertSame(self::PATH, $cipher->decrypt($encrypted));
        $this->assertStringNotContainsString('internal', $encrypted);
        $this->assertStringNotContainsString('Informatique', $encrypted);
        $this->assertFalse(PathCipher::isPlaintext($encrypted));
    }

    public function testNonceIsRandom(): void
    {
        $cipher = self::cipher();
        $this->assertNotSame($cipher->encrypt(self::PATH), $cipher->encrypt(self::PATH));
    }

    public function testMaximumLengthFitsTextColumn(): void
    {
        // 1024 caractères de 4 octets (pire cas UTF-8) : < 65 535 octets (TEXT).
        $path      = '\\\\h\\s\\' . str_repeat("\u{1F600}", 1015) . '.docx';
        $encrypted = self::cipher()->encrypt($path);

        $this->assertLessThan(65535, strlen($encrypted));
        $this->assertSame($path, self::cipher()->decrypt($encrypted));
    }

    public function testMissingKeyRefusesToEncrypt(): void
    {
        $cipher = new PathCipher(new FakeGlpiKey(null));

        $this->assertFalse($cipher->isAvailable());
        $this->expectException(RuntimeException::class);
        $cipher->encrypt(self::PATH);
    }

    public function testAvailableWithKey(): void
    {
        $this->assertTrue(self::cipher()->isAvailable());
    }

    public function testMissingKeyNeverReturnsCiphertextAsPath(): void
    {
        $encrypted = self::cipher()->encrypt(self::PATH);

        $this->assertNull((new PathCipher(new FakeGlpiKey(null)))->decrypt($encrypted));
    }

    public function testWrongKeyOrTamperedValueGivesNull(): void
    {
        $encrypted = self::cipher()->encrypt(self::PATH);
        $other     = self::cipher(str_repeat('x', SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));

        $this->assertNull($other->decrypt($encrypted));

        $raw      = base64_decode($encrypted, true);
        $tampered = base64_encode(substr($raw, 0, -1) . chr(ord(substr($raw, -1)) ^ 1));
        $this->assertNull(self::cipher()->decrypt($tampered));
    }

    public function testEmptyValues(): void
    {
        $this->assertNull(self::cipher()->decrypt(null));
        $this->assertNull(self::cipher()->decrypt(''));
    }

    public function testLegacyPlaintextIsReadAsIs(): void
    {
        $this->assertTrue(PathCipher::isPlaintext(self::PATH));
        $this->assertSame(self::PATH, self::cipher()->decrypt(self::PATH));
    }

    public function testConfigValueRoundTrip(): void
    {
        $key    = new FakeGlpiKey(str_repeat('k', SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));
        $json   = '["\\\\internal.example.com\\DFS\\RH"]';
        $stored = $key->encrypt($json);

        $this->assertFalse(PathCipher::isPlainConfigValue($stored));
        $this->assertSame($json, self::cipher()->decryptConfigValue($stored));
    }

    public function testConfigValueLegacyAndEmpty(): void
    {
        $this->assertSame('[]', self::cipher()->decryptConfigValue('[]'));
        $this->assertSame('{"I:":"x"}', self::cipher()->decryptConfigValue('{"I:":"x"}'));
        $this->assertSame('', self::cipher()->decryptConfigValue(''));
        $this->assertSame('', self::cipher()->decryptConfigValue(null));
    }

    public function testUndecryptableConfigValueFailsClosed(): void
    {
        $stored = (new FakeGlpiKey(str_repeat('k', SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES)))->encrypt('["\\\\h\\s"]');

        // Autre clé, ou clé absente : aucune racine (tout chemin refusé).
        $this->assertSame('', self::cipher(str_repeat('x', SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES))->decryptConfigValue($stored));
        $this->assertSame('', (new PathCipher(new FakeGlpiKey(null)))->decryptConfigValue($stored));
    }
}
