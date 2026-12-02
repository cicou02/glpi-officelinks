<?php

/**
 * OfficeLinks — chemin d'un document pour le bouton « Copier le chemin ».
 *
 * Appelé par public/js/officelinks.js au moment du clic (fetch, même
 * origine) : le chemin n'est pas écrit dans la page. Réponse JSON
 * {"path": "\\\\hôte\\partage\\…"}, jamais mise en cache.
 *
 * Lecture seule (GET), aucun effet en base.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\NotFoundHttpException;
use GlpiPlugin\Officelinks\DocumentAccess;

if (!Plugin::isPluginActive('officelinks')) {
    throw new NotFoundHttpException();
}

// Uniquement depuis le JavaScript du plugin : même origine et en-tête
// propre au plugin (absent d'une simple navigation vers cette adresse).
DocumentAccess::assertFromGlpi(false);
if (($_SERVER['HTTP_X_OFFICELINKS_REQUEST'] ?? '') !== 'copy') {
    throw new AccessDeniedHttpException();
}

$path = DocumentAccess::readablePath(DocumentAccess::requestedId());

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
Html::header_nocache();
echo json_encode(['path' => $path], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
