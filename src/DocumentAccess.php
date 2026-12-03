<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

use Document;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\NotFoundHttpException;

/**
 * Accès serveur au chemin d'un document, pour les pages front/open.php
 * (ouverture) et front/path.php (copie).
 *
 * Le chemin n'est jamais écrit dans la page HTML : il n'est envoyé qu'à la
 * demande, après contrôle :
 * - utilisateur connecté (pare-feu de GLPI, scripts de plugin) ;
 * - droit de lecture sur ce Document (CommonDBTM::can()) ;
 * - requête venant de GLPI lui-même (en-tête Sec-Fetch-Site) : une page
 *   externe ne peut ni lancer Office ni lire un chemin.
 */
final class DocumentAccess
{
    /**
     * Refuse une requête émise depuis un autre site.
     *
     * @param bool $allow_direct Accepter aussi une navigation directe
     *                           (« none » : favori, adresse saisie).
     */
    public static function assertFromGlpi(bool $allow_direct): void
    {
        $site    = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
        $allowed = $allow_direct ? ['same-origin', 'none'] : ['same-origin'];
        if ($site !== null && !in_array($site, $allowed, true)) {
            throw new AccessDeniedHttpException();
        }
    }

    /**
     * Identifiant du document demandé (paramètre « id »).
     */
    public static function requestedId(): int
    {
        $id = $_GET['id'] ?? null;
        if (!is_string($id) || preg_match('/^[1-9][0-9]{0,9}$/', $id) !== 1) {
            throw new NotFoundHttpException();
        }
        return (int) $id;
    }

    /**
     * Chemin canonique enregistré, si l'utilisateur peut lire le document.
     */
    public static function readablePath(int $documents_id): string
    {
        $document = new Document();
        if (!$document->can($documents_id, READ)) {
            throw new AccessDeniedHttpException();
        }
        $path = DocumentPath::get($documents_id);
        if ($path === null) {
            throw new NotFoundHttpException();
        }
        return $path;
    }

    /**
     * URI d'ouverture Office, après revalidation du chemin avec la
     * configuration courante (racine retirée → refus).
     */
    public static function officeUri(int $documents_id): string
    {
        $path = self::readablePath($documents_id);
        try {
            $canonical = PluginConfig::load()->createNormalizer()->normalize($path);
        } catch (InvalidPathException) {
            throw new AccessDeniedHttpException();
        }
        $uri = LinkBuilder::officeUri($canonical);
        if ($uri === null) {
            throw new NotFoundHttpException();
        }
        return $uri;
    }
}
