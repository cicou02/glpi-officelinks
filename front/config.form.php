<?php

/**
 * OfficeLinks — page de configuration.
 *
 * Amorçage assuré par le routeur de GLPI (inc/includes.php est obsolète en
 * 12 et sans effet en 11). Protection CSRF : jeton ajouté par
 * Html::closeForm() en 11, en-têtes Sec-Fetch-Site/Origin en 12.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Officelinks\ConfigMask;
use GlpiPlugin\Officelinks\PluginConfig;
use GlpiPlugin\Officelinks\Settings;

/** @var array<string, mixed> $CFG_GLPI */
global $CFG_GLPI;

if (!Plugin::isPluginActive('officelinks')) {
    throw new NotFoundHttpException();
}

Session::checkRight('config', UPDATE);

$form_url = $CFG_GLPI['root_doc'] . '/plugins/officelinks/front/config.form.php';
$errors   = [];

// Page en écriture seule (2.0) : les valeurs complètes ne sont jamais
// envoyées au navigateur ; les entrées existantes sont affichées masquées
// (ConfigMask), supprimées par case à cocher, et de nouvelles lignes
// s'ajoutent dans des champs vides.
$current = PluginConfig::load();
$entries = $current->entries();
$fields  = [Settings::FIELD_ALLOWED_ROOTS, Settings::FIELD_DRIVE_MAPPINGS, Settings::FIELD_HOST_ALIASES];
$remove  = array_fill_keys($fields, []);
$add     = array_fill_keys($fields, '');

if (isset($_POST['update'])) {
    $stale = false;
    foreach ($fields as $field) {
        $raw_remove = $_POST['remove_' . $field] ?? [];
        foreach (is_array($raw_remove) ? $raw_remove : [] as $index) {
            if (is_string($index) && ctype_digit($index) && (int) $index < count($entries[$field])) {
                $remove[$field][] = (int) $index;
            }
        }
        $add[$field] = is_string($_POST['add_' . $field] ?? null) ? $_POST['add_' . $field] : '';

        // Les index désignent la liste affichée : si elle a changé entre-temps
        // (autre administrateur), on n'applique rien.
        if ((string) count($entries[$field]) !== (string) ($_POST['count_' . $field] ?? '')) {
            $stale = true;
        }
    }

    if ($stale) {
        $errors[] = __('The configuration was changed in the meantime. Reload the page and try again.', 'officelinks');
    } else {
        $result = $current->applyChanges($remove, $add);
        $errors = array_map([PluginConfig::class, 'formErrorMessage'], $result['errors']);

        if ($errors === []) {
            try {
                PluginConfig::save($result['settings']);
                // Les messages après redirection sont affichés sans échappement.
                Session::addMessageAfterRedirect(__s('Configuration saved.', 'officelinks'), false, INFO);
                Html::redirect($form_url);
            } catch (RuntimeException) {
                // Clé de chiffrement indisponible : rien n'est enregistré.
                $errors[] = __('The GLPI encryption key is unavailable: the configuration cannot be saved encrypted.', 'officelinks');
            }
        }
    }
}

// Liste masquée (jamais les valeurs complètes).
$masked = [];
foreach ($fields as $field) {
    $masked[$field] = array_map([ConfigMask::class, 'maskEntry'], $entries[$field]);
}

// Entrées stockées invalides (écrites hors de cette page) : ignorées par le
// plugin, elles disparaîtront au prochain enregistrement.
$labels = [
    Settings::FIELD_ALLOWED_ROOTS  => __('Allowed roots', 'officelinks'),
    Settings::FIELD_DRIVE_MAPPINGS => __('Drive letter mappings', 'officelinks'),
    Settings::FIELD_HOST_ALIASES   => __('Host aliases', 'officelinks'),
];
$ignored = [];
foreach (Settings::ignoredStoredEntries(PluginConfig::loadStored()) as $field => $count) {
    $ignored[] = sprintf(__('%1$s (ignored entries: %2$d)', 'officelinks'), $labels[$field], $count);
}

Html::header(__('OfficeLinks', 'officelinks'), '', 'config', 'plugin');

echo '<form method="post" action="' . htmlescape($form_url) . '">';
TemplateRenderer::getInstance()->display('@officelinks/config.html.twig', [
    'masked'     => $masked,
    'remove'     => $remove,
    'add'        => $add,
    'errors'     => $errors,
    'ignored'    => $ignored,
    // Vérification d'une nouvelle version, faite par le navigateur de
    // l'administrateur (aucun appel sortant depuis le serveur GLPI).
    'update_check' => [
        'version'      => PLUGIN_OFFICELINKS_VERSION,
        'api_url'      => 'https://api.github.com/repos/' . PLUGIN_OFFICELINKS_REPOSITORY . '/releases/latest',
        'releases_url' => 'https://github.com/' . PLUGIN_OFFICELINKS_REPOSITORY . '/releases',
    ],
]);
Html::closeForm();

Html::footer();
