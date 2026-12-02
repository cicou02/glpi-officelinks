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

if (isset($_POST['update'])) {
    $roots_text   = is_string($_POST['allowed_roots'] ?? null) ? $_POST['allowed_roots'] : '';
    $drives_text  = is_string($_POST['drive_mappings'] ?? null) ? $_POST['drive_mappings'] : '';
    $aliases_text = is_string($_POST['host_aliases'] ?? null) ? $_POST['host_aliases'] : '';
    // 2.0 : bouton « Afficher dans l'Explorateur » retiré (le lien file://
    // exposerait le chemin dans la page) ; réglage conservé à false.
    $file_links   = false;

    $result = Settings::fromForm($roots_text, $drives_text, $aliases_text, $file_links);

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

    // Rien n'est enregistré : on réaffiche la saisie avec les erreurs.
    $form   = [
        Settings::FIELD_ALLOWED_ROOTS  => $roots_text,
        Settings::FIELD_DRIVE_MAPPINGS => $drives_text,
        Settings::FIELD_HOST_ALIASES   => $aliases_text,
    ];
} else {
    $settings   = PluginConfig::load();
    $form       = $settings->toFormText();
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
    'form'       => $form,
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
