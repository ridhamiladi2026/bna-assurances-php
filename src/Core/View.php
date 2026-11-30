<?php
namespace App\Core;

/**
 * Rendu des vues.
 *
 * Une vue ne contient que de l'affichage : elle reçoit des données déjà
 * préparées par le contrôleur et ne connaît ni la base ni les règles métier.
 */
final class View
{
    public static function render(string $view, array $data = [], string $layout = 'app'): void
    {
        $content = self::capture($view, $data);

        $data['content']  = $content;
        $data['flash']    = Session::takeFlash();
        $data['authUser'] = Auth::user();

        extract($data, EXTR_SKIP);
        require App::root() . '/views/layouts/' . $layout . '.php';
    }

    /** Rend une vue et renvoie son HTML sans l'afficher. */
    public static function capture(string $view, array $data = []): string
    {
        $path = App::root() . '/views/' . $view . '.php';
        if (!is_file($path)) {
            throw new \RuntimeException("Vue introuvable : {$view}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return (string) ob_get_clean();
    }

    /** Inclut une vue partielle depuis une autre vue. */
    public static function partial(string $view, array $data = []): void
    {
        echo self::capture('partials/' . $view, $data);
    }
}
