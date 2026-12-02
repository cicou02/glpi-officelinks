<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

use GLPIKey;
use RuntimeException;

/**
 * Chiffrement des chemins enregistrés en base.
 *
 * Aucune cryptographie propre au plugin : on délègue à GLPIKey (clé
 * config/glpicrypt.key de GLPI, XChaCha20-Poly1305, nonce aléatoire, base64).
 * La colonne est déclarée au hook secured_fields : la commande de rotation
 * de clé de GLPI la rechiffre.
 *
 * Fermé par défaut : si la clé est illisible, GLPIKey::encrypt() renvoie une
 * chaîne vide ; on lève alors une exception au lieu d'enregistrer un chemin
 * vide ou en clair.
 *
 * Le service de chiffrement est injecté (objet exposant encrypt()/decrypt()
 * comme GLPIKey) pour que la classe soit testable sans GLPI.
 */
final class PathCipher
{
    /**
     * @param object $key Instance de GLPIKey (ou doublure de test) :
     *                    encrypt(string): string, decrypt(?string): ?string.
     */
    public function __construct(private readonly object $key)
    {
    }

    public static function create(): self
    {
        return new self(new GLPIKey());
    }

    /**
     * Chiffre un chemin canonique.
     *
     * @throws RuntimeException Clé de chiffrement de GLPI indisponible.
     */
    public function encrypt(string $path): string
    {
        $encrypted = $this->key->encrypt($path);
        if (!is_string($encrypted) || $encrypted === '' || $encrypted === $path) {
            throw new RuntimeException('OfficeLinks: the GLPI encryption key is unavailable.');
        }
        return $encrypted;
    }

    /**
     * Déchiffre une valeur stockée ; null si elle est vide ou indéchiffrable
     * (clé absente ou changée hors de la commande de GLPI, donnée altérée).
     *
     * Un chemin encore en clair (migration interrompue) est renvoyé tel quel :
     * il sera chiffré à la prochaine mise à jour du plugin.
     */
    public function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        if (self::isPlaintext($stored)) {
            return $stored;
        }

        // GLPIKey::decrypt() émet un avertissement PHP si la valeur est
        // altérée ; il est conservé (journal d'erreurs de GLPI).
        $plain = $this->key->decrypt($stored);
        if (!is_string($plain) || $plain === '' || $plain === $stored) {
            return null;
        }
        return $plain;
    }

    /**
     * Déchiffre une valeur de configuration sécurisée (glpi_configs, chiffrée
     * par Config::setConfigurationValues() grâce au hook secured_configs ;
     * GLPI ne la déchiffre pas à la lecture).
     *
     * Une valeur encore en clair (JSON des versions 1.x) est renvoyée telle
     * quelle. Une valeur indéchiffrable donne '' : aucune racine, donc tout
     * chemin refusé (fermé par défaut).
     */
    public function decryptConfigValue(?string $stored): string
    {
        if ($stored === null || $stored === '') {
            return '';
        }
        if (self::isPlainConfigValue($stored)) {
            return $stored;
        }
        $plain = $this->key->decrypt($stored);
        if (!is_string($plain) || $plain === $stored) {
            return '';
        }
        return $plain;
    }

    /**
     * Valeur de configuration en clair : JSON (« [ » ou « { »), caractères
     * absents de l'alphabet base64.
     */
    public static function isPlainConfigValue(string $stored): bool
    {
        return str_starts_with($stored, '[') || str_starts_with($stored, '{');
    }

    /**
     * Vrai si le chiffrement fonctionne (clé de GLPI lisible).
     */
    public function isAvailable(): bool
    {
        try {
            $this->encrypt('\\\\officelinks\\check');
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * Valeur stockée en clair (versions 1.x) : un chemin canonique commence
     * toujours par « \\ », caractère absent de l'alphabet base64.
     */
    public static function isPlaintext(string $stored): bool
    {
        return str_starts_with($stored, '\\\\');
    }
}
