<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

use Config;
use GLPIKey;
use RuntimeException;

/**
 * Lien entre Settings (pur) et la table glpi_configs de GLPI.
 */
final class PluginConfig
{
    /** Contexte de configuration du plugin dans glpi_configs. */
    public const CONTEXT = 'plugin:officelinks';

    /**
     * Réglages chiffrés en base (hook secured_configs) : GLPI les chiffre à
     * l'écriture et écrit « ******** » dans l'historique ; le plugin les
     * déchiffre à la lecture.
     */
    public const SECURED_KEYS = [
        Settings::FIELD_ALLOWED_ROOTS,
        Settings::FIELD_DRIVE_MAPPINGS,
        Settings::FIELD_HOST_ALIASES,
    ];

    /**
     * Réglages enregistrés (entrées invalides écartées).
     */
    public static function load(): Settings
    {
        return Settings::fromStored(self::loadStored());
    }

    /**
     * Valeurs brutes stockées dans glpi_configs (contexte du plugin).
     *
     * @return array<string, mixed>
     */
    public static function loadStored(): array
    {
        $values = Config::getConfigurationValues(self::CONTEXT);
        $cipher = PathCipher::create();
        foreach (self::SECURED_KEYS as $name) {
            if (array_key_exists($name, $values)) {
                $values[$name] = $cipher->decryptConfigValue(is_string($values[$name]) ? $values[$name] : null);
            }
        }
        return $values;
    }

    /**
     * Empreinte de version de chaque liste (page de configuration), calculée
     * sur la valeur chiffrée stockée : voir Settings::listVersion().
     *
     * @return array<string, string>
     */
    public static function listVersions(): array
    {
        $raw      = Config::getConfigurationValues(self::CONTEXT, self::SECURED_KEYS);
        $versions = [];
        foreach (self::SECURED_KEYS as $name) {
            $value           = $raw[$name] ?? null;
            $versions[$name] = Settings::listVersion(is_string($value) ? $value : null);
        }
        return $versions;
    }

    /**
     * Enregistre les réglages (toutes les clés), chiffrés par GLPI.
     *
     * @throws RuntimeException Clé de chiffrement indisponible ou réglages
     *                          non déclarés sécurisés : rien n'est écrit
     *                          (Config::setConfigurationValues() stockerait
     *                          sinon une valeur vide ou en clair).
     */
    public static function save(Settings $settings): void
    {
        self::assertCanEncrypt();
        Config::setConfigurationValues(self::CONTEXT, $settings->toStored());
    }

    /**
     * Migration 1.x → 2.0 : chiffre les réglages encore stockés en clair.
     * Idempotente.
     *
     * @throws RuntimeException Voir save().
     */
    public static function encryptLegacyValues(): void
    {
        self::assertCanEncrypt();
        $raw = Config::getConfigurationValues(self::CONTEXT, self::SECURED_KEYS);
        $legacy = [];
        foreach (self::SECURED_KEYS as $name) {
            $value = $raw[$name] ?? null;
            if (is_string($value) && PathCipher::isPlainConfigValue($value)) {
                $legacy[$name] = $value;
            }
        }
        if ($legacy !== []) {
            Config::setConfigurationValues(self::CONTEXT, $legacy);
        }
    }

    /**
     * Vérifie que les réglages seront bien chiffrés (clé lisible, hook
     * secured_configs enregistré).
     *
     * @throws RuntimeException
     */
    public static function assertCanEncrypt(): void
    {
        if (!PathCipher::create()->isAvailable()) {
            throw new RuntimeException('OfficeLinks: the GLPI encryption key is unavailable.');
        }
        $key = new GLPIKey();
        foreach (self::SECURED_KEYS as $name) {
            if (!$key->isConfigSecured(self::CONTEXT, $name)) {
                throw new RuntimeException('OfficeLinks: secured_configs hook not registered.');
            }
        }
    }

    /**
     * Message traduit (texte brut, à échapper à l'affichage) pour une erreur
     * renvoyée par Settings::fromForm().
     *
     * @param array{field: string, line: int, value: string, reason: string, existing?: bool} $error
     */
    public static function formErrorMessage(array $error): string
    {
        $field = match ($error['field']) {
            Settings::FIELD_ALLOWED_ROOTS  => __('Allowed roots', 'officelinks'),
            Settings::FIELD_DRIVE_MAPPINGS => __('Drive letter mappings', 'officelinks'),
            Settings::FIELD_HOST_ALIASES   => __('Host aliases', 'officelinks'),
            default                        => $error['field'],
        };

        $reason = match ($error['reason']) {
            Settings::ERROR_INVALID_UNC       => __('invalid UNC path (\\\\server\\share expected)', 'officelinks'),
            Settings::ERROR_INVALID_DRIVE     => __('invalid drive letter (A: to Z: expected)', 'officelinks'),
            Settings::ERROR_MISSING_SEPARATOR => __('expected format: source = target', 'officelinks'),
            Settings::ERROR_DUPLICATE         => __('already defined on a previous line', 'officelinks'),
            Settings::ERROR_OUTSIDE_ROOTS     => __('target is not under an allowed root', 'officelinks'),
            Settings::ERROR_SELF_ALIAS        => __('source and target are identical', 'officelinks'),
            default                           => $error['reason'],
        };

        // Entrée existante : numéro dans la liste et valeur masquée
        // (Settings::applyChanges()) ; ligne ajoutée : valeur saisie.
        return sprintf(
            !empty($error['existing'])
                ? __('%1$s, existing entry %2$d: %3$s (%4$s)', 'officelinks')
                : __('%1$s, added line %2$d: %3$s (%4$s)', 'officelinks'),
            $field,
            $error['line'],
            $reason,
            $error['value']
        );
    }
}
