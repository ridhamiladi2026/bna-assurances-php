<?php
namespace App\Models;

use App\Core\Auth;
use App\Core\Database;

/**
 * Journal d'activité.
 *
 * Il n'est jamais modifié ni supprimé une fois écrit : c'est ce qui en fait
 * un enregistrement fiable de qui a fait quoi et quand.
 */
final class JournalAudit
{
    public const ACTIONS = [
        'CREATE' => 'Création',
        'UPDATE' => 'Modification',
        'DELETE' => 'Suppression',
    ];

    public static function ecrire(
        string $action,
        string $typeEntite,
        string $idEntite,
        string $description,
        ?string $acteurId = null
    ): void {
        $acteurId ??= Auth::id();
        $nomActeur = null;

        if ($acteurId !== null) {
            $nomActeur = Database::scalar('SELECT nom FROM utilisateur WHERE id = ?', [$acteurId]);
        }

        Database::run(
            'INSERT INTO journal_audit (id, action, type_entite, id_entite, description, acteur_id, nom_acteur)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [Database::newId(), $action, $typeEntite, $idEntite, $description, $acteurId, $nomActeur]
        );
    }

    public static function paginer(string $typeEntite = '', int $page = 1, int $parPage = 25): array
    {
        $where  = '';
        $params = [];

        if ($typeEntite !== '') {
            $where    = 'WHERE type_entite = ?';
            $params[] = $typeEntite;
        }

        $total = (int) Database::scalar("SELECT COUNT(*) FROM journal_audit {$where}", $params);
        $pages = max(1, (int) ceil($total / $parPage));
        $page  = max(1, min($page, $pages));

        $lignes = Database::all(
            "SELECT * FROM journal_audit {$where}
              ORDER BY cree_le DESC
              LIMIT {$parPage} OFFSET " . (($page - 1) * $parPage),
            $params
        );

        return ['lignes' => $lignes, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public static function typesEntites(): array
    {
        return array_column(
            Database::all('SELECT DISTINCT type_entite FROM journal_audit ORDER BY type_entite'),
            'type_entite'
        );
    }
}
