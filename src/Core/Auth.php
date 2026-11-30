<?php
namespace App\Core;

use App\Models\Utilisateur;

/**
 * Authentification : connexion, session, « se souvenir de moi » et rôles.
 *
 * Les mots de passe ne sont jamais conservés en clair : seule l'empreinte
 * calculée par password_hash() est stockée.
 */
final class Auth
{
    private static ?array $user = null;

    public const COOKIE = 'bna_memo';

    /** Vérifie les identifiants et ouvre la session. */
    public static function attempt(string $identifiant, string $motDePasse, bool $remember = false): bool
    {
        $user = Utilisateur::findByIdentifier($identifiant);

        // password_verify est exécuté même sans compte trouvé pour que le
        // temps de réponse ne révèle pas quels comptes existent.
        $hash = $user['mot_de_passe'] ?? '$2y$10$usessomethingthatwillneververifyxxxxxxxxxxxxxxxxxxxxxxxxx';
        if (!password_verify($motDePasse, $hash) || $user === null) {
            return false;
        }

        self::login($user, $remember);
        return true;
    }

    public static function login(array $user, bool $remember = false): void
    {
        session_regenerate_id(true);
        Session::put('user_id', $user['id']);
        self::$user = $user;

        if ($remember) {
            self::rememberUser($user['id']);
        }
    }

    public static function logout(): void
    {
        $user = self::user();
        if ($user !== null) {
            Database::run('DELETE FROM jeton_memorisation WHERE utilisateur_id = ?', [$user['id']]);
        }
        self::clearRememberCookie();
        self::$user = null;
        Session::destroy();
    }

    /** Utilisateur connecté, ou null. */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }

        $id = Session::get('user_id');
        if ($id !== null) {
            self::$user = Utilisateur::find($id);
            if (self::$user !== null) {
                return self::$user;
            }
            Session::forget('user_id');
        }

        return self::$user = self::fromRememberCookie();
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?string
    {
        return self::user()['id'] ?? null;
    }

    public static function isManager(): bool
    {
        return (self::user()['role'] ?? null) === 'MANAGER';
    }

    /** Le responsable dispose de toutes les permissions de l'agent. */
    public static function hasRole(string $role): bool
    {
        $current = self::user()['role'] ?? null;
        if ($current === null) {
            return false;
        }
        return $role === 'MANAGER' ? $current === 'MANAGER' : true;
    }

    // ---- « Se souvenir de moi » ----------------------------------------

    private static function rememberUser(string $userId): void
    {
        $days  = (int) (App::config('security', 'remember_days') ?? 30);
        $token = bin2hex(random_bytes(32));

        Database::run(
            'INSERT INTO jeton_memorisation (id, utilisateur_id, jeton_hash, expire_le)
             VALUES (?, ?, ?, ?)',
            [
                Database::newId(),
                $userId,
                hash('sha256', $token),
                date('Y-m-d H:i:s', strtotime("+{$days} days")),
            ]
        );

        setcookie(self::COOKIE, $userId . ':' . $token, [
            'expires'  => time() + $days * 86400,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function fromRememberCookie(): ?array
    {
        $raw = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($raw) || !str_contains($raw, ':')) {
            return null;
        }

        [$userId, $token] = explode(':', $raw, 2);
        $row = Database::first(
            'SELECT * FROM jeton_memorisation
             WHERE utilisateur_id = ? AND jeton_hash = ? AND expire_le > now()',
            [$userId, hash('sha256', $token)]
        );
        if ($row === null) {
            self::clearRememberCookie();
            return null;
        }

        $user = Utilisateur::find($userId);
        if ($user === null) {
            self::clearRememberCookie();
            return null;
        }

        Session::put('user_id', $user['id']);
        return $user;
    }

    private static function clearRememberCookie(): void
    {
        if (isset($_COOKIE[self::COOKIE])) {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
            unset($_COOKIE[self::COOKIE]);
        }
    }
}
