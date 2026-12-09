<?php

/**
 * OfficeLinks — plugin GLPI.
 *
 * @license GPL-3.0-or-later
 * @link    https://github.com/cicou02/glpi-officelinks
 */

namespace GlpiPlugin\Officelinks;

use Document;
use Glpi\Application\View\TemplateRenderer;
use Log;
use RuntimeException;
use Session;

/**
 * Hooks de la fiche Document : champ « Chemin réseau », validation,
 * persistance et purge.
 *
 * Aucune sous-classe de CommonDBTM : les méthodes reçoivent l'objet Document
 * transmis par Plugin::doHook().
 */
final class DocumentHooks
{
    /**
     * Nom du champ du formulaire. Le préfixe « _ » garantit que GLPI ne
     * l'écrit jamais dans glpi_documents (CommonDBTM::add()/update()).
     */
    public const FIELD = '_officelinks_path';

    /**
     * Case « Supprimer le chemin réseau » : le champ étant en écriture seule
     * (vide à l'affichage), un champ vide CONSERVE le chemin enregistré ;
     * seule cette case (valeur non vide) le supprime.
     */
    public const REMOVE_FIELD = '_officelinks_remove';

    /**
     * post_item_form : affiche le champ sur la fiche Document uniquement.
     *
     * Appel standard (non indexé par type) : reçoit
     * ['item' => CommonGLPI, 'options' => array].
     *
     * @param mixed $params
     */
    public static function showField($params): void
    {
        $item = is_array($params) ? ($params['item'] ?? null) : null;
        if (!$item instanceof Document) {
            return;
        }

        $id      = $item->isNewItem() ? 0 : (int) $item->getID();
        $path    = $id > 0 ? DocumentPath::get($id) : null;
        // Nouveau document : droit « document » en création exigé.
        // Document::canCreate() est vrai aussi avec le seul droit d'ajout de
        // suivi (ITILFollowup::ADDMY) ; ces utilisateurs ne voient pas le champ
        // ni la configuration (racines, lecteurs, alias) envoyée à l'aperçu.
        $canedit = $id > 0
            ? Document::canUpdate() && $item->canUpdateItem()
            : Session::haveRight(Document::$rightname, CREATE);

        if (!$canedit && $path === null) {
            return;
        }

        // Le chemin lui-même n'est jamais transmis au template (masquage).
        TemplateRenderer::getInstance()->display('@officelinks/document_field.html.twig', [
            'field'        => self::FIELD,
            'remove_field' => self::REMOVE_FIELD,
            'rand'         => mt_rand(),
            'canedit'      => $canedit,
            'max_length'   => PathNormalizer::MAX_LENGTH,
            'links'        => $path === null ? null : self::buildLinks($id, $path, PluginConfig::load()),
            'js_config'    => $canedit ? self::jsConfig() : null,
        ]);
    }

    /**
     * Données d'affichage d'un chemin enregistré, sans le chemin : nom du
     * fichier, application Office, adresses des pages d'ouverture et de
     * copie (front/open.php, front/path.php).
     *
     * Le chemin est revalidé avec la configuration courante : si sa racine a
     * été retirée, aucun bouton d'ouverture n'est proposé (un chemin UNC hors
     * racine dans un lien ms-word: peut faire fuiter le hash NetNTLM) ;
     * front/open.php refait ce contrôle. La copie reste possible.
     *
     * @return array{
     *     file_name: string,
     *     error: ?string,
     *     application: ?string,
     *     icon: string,
     *     open_url: ?string,
     *     copy_url: string
     * }
     */
    private static function buildLinks(int $id, string $path, Settings $settings): array
    {
        /** @var array<string, mixed> $CFG_GLPI */
        global $CFG_GLPI;
        $front = $CFG_GLPI['root_doc'] . '/plugins/officelinks/front/';

        $links = [
            'file_name'      => LinkBuilder::fileName($path),
            'error'          => null,
            'application'    => null,
            'icon'           => 'ti-file',
            'open_url'       => null,
            // Type Office mais chemin non ASCII : ouverture directe impossible
            // (LinkBuilder::isOfficeLaunchable()).
            'not_launchable' => false,
            'copy_url'       => $front . 'path.php?id=' . $id,
        ];

        try {
            $canonical = $settings->createNormalizer()->normalize($path);
        } catch (InvalidPathException $e) {
            $links['error'] = self::reasonMessage($e->getReason());
            return $links;
        }

        $type = LinkBuilder::officeType($canonical);
        if ($type !== null) {
            $links['application'] = $type['application'];
            $links['icon']        = $type['icon'];
            if (LinkBuilder::isOfficeLaunchable($canonical)) {
                $links['open_url'] = $front . 'open.php?id=' . $id;
            } else {
                $links['not_launchable'] = true;
            }
        }
        return $links;
    }

    /**
     * Données de l'aperçu JavaScript (vérification de forme seule : seule la
     * validation serveur fait foi).
     *
     * Aucune racine, lettre de lecteur ni alias n'est envoyé au navigateur
     * (confidentialité de l'arborescence) : ils sont vérifiés à
     * l'enregistrement.
     *
     * @return array<string, mixed>
     */
    private static function jsConfig(): array
    {
        $reasons = [];
        foreach (
            [
                InvalidPathException::EMPTY,
                InvalidPathException::TOO_LONG,
                InvalidPathException::INVALID_ENCODING,
                InvalidPathException::CONTROL_CHAR,
                InvalidPathException::NOT_UNC,
                InvalidPathException::DEVICE_PATH,
                InvalidPathException::DOT_SEGMENT,
                InvalidPathException::FORBIDDEN_CHAR,
                InvalidPathException::FOLDER,
            ] as $reason
        ) {
            $reasons[$reason] = self::reasonMessage($reason);
        }

        return [
            'maxLength'   => PathNormalizer::MAX_LENGTH,
            'officeTypes' => LinkBuilder::officeExtensions(),
            'messages'    => [
                'valid'         => __('Valid format (the allowed roots are checked when saving):', 'officelinks'),
                'invalid'       => __('This path will be rejected:', 'officelinks'),
                'removal'       => __('The network path will be removed when the document is saved.', 'officelinks'),
                'office'        => __('Opens with %s.', 'officelinks'),
                'notLaunchable' => __('Contains accented or special characters: %s cannot open it from GLPI, only "Copy path" will be available.', 'officelinks'),
                'reasons'       => $reasons,
            ],
        ];
    }

    /**
     * pre_item_add (Document) : normalise et valide le chemin saisi.
     */
    public static function preItemAdd(Document $item): void
    {
        self::normalizeInput($item);
    }

    /**
     * pre_item_update (Document) : normalise, valide, et s'assure que
     * item_update sera bien appelé.
     *
     * CommonDBTM::update() ne déclenche item_update que si une colonne de
     * glpi_documents change. Quand seul le chemin change, on met donc à jour
     * date_mod (sans l'historiser). Le chemin n'est enregistré que dans
     * item_update, c'est-à-dire seulement si GLPI accepte toute la mise à jour.
     *
     * Un chemin enregistré mais devenu invalide (racine retirée de la
     * configuration) reste en place tant qu'il n'est pas modifié ou vidé.
     */
    public static function preItemUpdate(Document $item): void
    {
        if (!is_array($item->input)) {
            return;
        }

        // Champ en écriture seule : la case « Supprimer » vide le chemin ; un
        // champ vide (ou absent) conserve le chemin enregistré.
        if (!empty($item->input[self::REMOVE_FIELD])) {
            $item->input[self::FIELD] = '';
        } elseif (!array_key_exists(self::FIELD, $item->input)) {
            return;
        } elseif (is_string($item->input[self::FIELD]) && PathNormalizer::isBlank($item->input[self::FIELD])) {
            unset($item->input[self::FIELD]);
            return;
        }

        $id  = (int) $item->getID();
        $old = DocumentPath::get($id) ?? '';
        // Suppression demandée sans chemin enregistré (ni même de ligne
        // indéchiffrable) : rien à faire.
        if ($item->input[self::FIELD] === '' && $old === '' && !DocumentPath::exists($id)) {
            unset($item->input[self::FIELD]);
            return;
        }

        if (!self::normalizeInput($item)) {
            return;
        }

        $new = $item->input[self::FIELD];
        if ($new !== '' && $new === $old) {
            unset($item->input[self::FIELD]);
            return;
        }

        self::forceUpdateHook($item);
    }

    /**
     * Garantit que CommonDBTM::update() verra au moins une colonne modifiée,
     * et donc déclenchera item_update, sans historiser date_mod.
     *
     * Si date_mod vaut déjà l'heure courante (deux enregistrements dans la
     * même seconde), la copie en mémoire $item->fields['date_mod'] est vidée
     * (chaîne vide et non null, pour que les isset() du cœur restent vrais) :
     * la comparaison de CommonDBTM::update() détecte alors un changement et
     * réécrit la même valeur. updateInDB() renvoie vrai même si aucune ligne
     * n'est modifiée (affected_rows >= 0), donc item_update est bien appelé.
     * Vérifié dans CommonDBTM::update()/updateInDB() en 11.0.8 et 12.0.1
     * (voir docs/compat.md).
     */
    private static function forceUpdateHook(Document $item): void
    {
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $item->input['date_mod'] = $now;
        if (!in_array('date_mod', $item->history_blacklist, true)) {
            $item->history_blacklist[] = 'date_mod';
        }
        if (($item->fields['date_mod'] ?? null) === $now) {
            $item->fields['date_mod'] = '';
        }
    }

    /**
     * item_add (Document) : enregistre le chemin du nouveau document.
     */
    public static function itemAdd(Document $item): void
    {
        $path = $item->input[self::FIELD] ?? null;
        if (is_string($path) && $path !== '') {
            try {
                DocumentPath::save((int) $item->getID(), $path);
            } catch (RuntimeException) {
                self::rejectNoKey();
            }
        }
    }

    /**
     * item_update (Document) : enregistre ou supprime le chemin.
     */
    public static function itemUpdate(Document $item): void
    {
        $path = $item->input[self::FIELD] ?? null;
        if (is_string($path)) {
            self::persist($item, $path);
        }
    }

    /**
     * item_purge (Document) : supprime le chemin du document purgé.
     */
    public static function itemPurge(Document $item): void
    {
        DocumentPath::delete((int) $item->getID());
    }

    /**
     * Normalise $item->input[FIELD] en place.
     *
     * @return bool true si le champ est présent et valide (chaîne canonique
     *              ou chaîne vide = suppression), false s'il est absent ou refusé
     *              (dans ce cas $item->input vaut false et un message est affiché).
     */
    private static function normalizeInput(Document $item): bool
    {
        if (!is_array($item->input) || !array_key_exists(self::FIELD, $item->input)) {
            return false;
        }

        $raw = $item->input[self::FIELD];
        if (!is_string($raw)) {
            self::reject(new InvalidPathException(InvalidPathException::NOT_UNC));
            $item->input = false;
            return false;
        }

        if (PathNormalizer::isBlank($raw)) {
            $item->input[self::FIELD] = '';
            return true;
        }

        try {
            $canonical = PluginConfig::load()->createNormalizer()->normalize($raw);
        } catch (InvalidPathException $e) {
            self::reject($e);
            $item->input = false;
            return false;
        }

        // Fermé par défaut : sans clé de chiffrement, rien n'est enregistré
        // (ni le document, ni le chemin).
        if (!PathCipher::create()->isAvailable()) {
            self::rejectNoKey();
            $item->input = false;
            return false;
        }

        $item->input[self::FIELD] = $canonical;
        return true;
    }

    /**
     * Enregistre (ou supprime si vide) le chemin d'un document existant et
     * ajoute une ligne neutre à son historique (« Chemin réseau : ******** »).
     */
    private static function persist(Document $item, string $path): void
    {
        $id  = (int) $item->getID();
        $old = DocumentPath::get($id) ?? '';
        if ($path === $old && ($path !== '' || !DocumentPath::exists($id))) {
            return;
        }

        if ($path === '') {
            DocumentPath::delete($id);
        } else {
            try {
                DocumentPath::save($id, $path);
            } catch (RuntimeException) {
                self::rejectNoKey();
                return;
            }
        }

        // Même condition que CommonDBTM::update() pour historiser. Valeurs
        // neutres : l'historique garde qui et quand, jamais le chemin.
        if ($item->dohistory && empty($item->input['_no_history'])) {
            Log::history(
                $id,
                Document::class,
                [DocumentPath::SEARCH_OPTION_ID, HistoryValues::forPath($old), HistoryValues::forPath($path)],
                '',
                0
            );
        }
    }

    /**
     * Message d'erreur (échappé : les messages après redirection sont
     * affichés sans échappement).
     */
    private static function reject(InvalidPathException $e): void
    {
        // Le chemin saisi n'est pas repris dans le message (masquage).
        $message = sprintf(
            __('Network path rejected: %s', 'officelinks'),
            self::reasonMessage($e->getReason())
        );
        Session::addMessageAfterRedirect(htmlescape($message), false, ERROR);
    }

    /**
     * Message : clé de chiffrement de GLPI indisponible.
     */
    private static function rejectNoKey(): void
    {
        Session::addMessageAfterRedirect(
            htmlescape(__('Network path not saved: the GLPI encryption key is unavailable. Contact your administrator.', 'officelinks')),
            false,
            ERROR
        );
    }

    /**
     * Texte traduit pour un motif de refus.
     */
    public static function reasonMessage(string $reason): string
    {
        return match ($reason) {
            InvalidPathException::EMPTY            => __('the path is empty', 'officelinks'),
            InvalidPathException::TOO_LONG         => __('the path is too long', 'officelinks'),
            InvalidPathException::INVALID_ENCODING => __('the path contains invalid characters', 'officelinks'),
            InvalidPathException::CONTROL_CHAR     => __('the path contains control characters', 'officelinks'),
            InvalidPathException::NOT_UNC          => __('a UNC path (\\\\server\\share\\...) or a mapped drive letter is expected', 'officelinks'),
            InvalidPathException::DEVICE_PATH      => __('\\\\?\\ and \\\\.\\ paths are not allowed', 'officelinks'),
            InvalidPathException::UNMAPPED_DRIVE   => __('this drive letter is not configured', 'officelinks'),
            InvalidPathException::DOT_SEGMENT      => __('".." is not allowed in the path', 'officelinks'),
            InvalidPathException::FORBIDDEN_CHAR   => __('the path contains a character forbidden by Windows', 'officelinks'),
            InvalidPathException::FOLDER           => __('the path must designate a file, not a folder', 'officelinks'),
            InvalidPathException::NO_ALLOWED_ROOTS => __('no allowed root is configured, contact your administrator', 'officelinks'),
            InvalidPathException::ROOT_NOT_ALLOWED => __('the path is outside the allowed roots', 'officelinks'),
            default                                => $reason,
        };
    }
}
