<?php
namespace App\Core;

/** Libellés de l'interface : français, arabe et anglais. */
final class Lang
{
    private static array $lines = [];
    private static string $locale = 'fr';

    public static function load(string $locale, string $root): void
    {
        // La langue choisie par l'utilisateur prime sur celle de la configuration.
        $chosen = Session::get('locale');
        if (is_string($chosen) && in_array($chosen, ['fr', 'ar', 'en'], true)) {
            $locale = $chosen;
        }

        $path = $root . '/lang/' . $locale . '.php';
        if (!is_file($path)) {
            $locale = 'fr';
            $path   = $root . '/lang/fr.php';
        }

        self::$locale = $locale;
        self::$lines  = require $path;
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function isRtl(): bool
    {
        return self::$locale === 'ar';
    }

    /** Renvoie la clé elle-même si le libellé n'est pas traduit. */
    public static function get(string $key, array $replace = []): string
    {
        $line = self::$lines[$key] ?? $key;
        foreach ($replace as $k => $v) {
            $line = str_replace(':' . $k, (string) $v, $line);
        }
        return $line;
    }
}
