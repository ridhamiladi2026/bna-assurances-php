<?php
namespace App\Core;

/** Configuration globale et chargement automatique des classes. */
final class App
{
    private static array $config = [];

    public static function boot(string $root): void
    {
        self::$config = require $root . '/config/config.php';

        date_default_timezone_set(self::$config['app']['timezone'] ?? 'UTC');

        if (self::$config['app']['debug'] ?? false) {
            ini_set('display_errors', '1');
            error_reporting(E_ALL);
        } else {
            ini_set('display_errors', '0');
        }

        // Chargement automatique : App\Core\Database -> src/Core/Database.php
        spl_autoload_register(static function (string $class) use ($root): void {
            if (!str_starts_with($class, 'App\\')) {
                return;
            }
            $path = $root . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($path)) {
                require_once $path;
            }
        });

        Session::start();
        Lang::load(self::$config['app']['locale'] ?? 'fr', $root);
    }

    /** config('db') ou config('app', 'name'). */
    public static function config(string $section, ?string $key = null)
    {
        $value = self::$config[$section] ?? null;
        if ($key === null) {
            return $value;
        }
        return $value[$key] ?? null;
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function url(string $path = ''): string
    {
        $base = rtrim(self::config('app', 'url') ?? '', '/');
        return $base . '/' . ltrim($path, '/');
    }
}
