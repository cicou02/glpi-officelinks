<?php

/**
 * OfficeLinks — ouverture d'un document dans Office.
 *
 * Le bouton « Ouvrir dans … » pointe ici (front/open.php?id=N) au lieu de
 * contenir le lien ms-word:…|file://… : le chemin n'apparaît ni dans la page
 * ni dans son code source. Après contrôle (voir DocumentAccess), la réponse
 * redirige vers l'URI Office, que le navigateur transmet à Office.
 *
 * Lecture seule (GET), aucun effet en base.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Officelinks\DocumentAccess;

if (!Plugin::isPluginActive('officelinks')) {
    throw new NotFoundHttpException();
}

// Clic depuis GLPI (same-origin) ou navigation directe ; jamais depuis un
// autre site, qui pourrait sinon lancer Office sur le poste.
DocumentAccess::assertFromGlpi(true);

$uri = DocumentAccess::officeUri(DocumentAccess::requestedId());

Html::header_nocache();
Html::redirect($uri);
