<?php
namespace App\Core;

/**
 * Routeur du contrôleur frontal.
 *
 * Une route est déclarée avec une méthode HTTP, un motif d'URL et le couple
 * contrôleur/action à appeler. Les segments dynamiques s'écrivent {nom} et
 * sont transmis en arguments à l'action.
 */
final class Router
{
    private array $routes = [];

    public function get(string $pattern, string $handler, array $options = []): void
    {
        $this->add('GET', $pattern, $handler, $options);
    }

    public function post(string $pattern, string $handler, array $options = []): void
    {
        $this->add('POST', $pattern, $handler, $options);
    }

    private function add(string $method, string $pattern, string $handler, array $options): void
    {
        $this->routes[] = [
            'method'  => $method,
            'regex'   => $this->toRegex($pattern),
            'handler' => $handler,
            // 'auth' => true exige une session ; 'role' => 'MANAGER' restreint
            // l'accès au responsable.
            'auth'    => $options['auth'] ?? true,
            'role'    => $options['role'] ?? null,
        ];
    }

    private function toRegex(string $pattern): string
    {
        $regex = preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $pattern);
        return '#^' . $regex . '$#';
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            // Contrôle d'accès effectué côté serveur : masquer un lien dans
            // l'interface ne suffirait pas à protéger une action.
            if ($route['auth'] && !Auth::check()) {
                Response::redirect('/connexion?suite=' . urlencode($path));
                return;
            }
            if ($route['role'] !== null && !Auth::hasRole($route['role'])) {
                Response::forbidden();
                return;
            }

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            [$controllerName, $action] = explode('@', $route['handler']);
            $class = 'App\\Controllers\\' . $controllerName;

            $controller = new $class();
            $controller->{$action}(...array_values($params));
            return;
        }

        Response::notFound();
    }
}
