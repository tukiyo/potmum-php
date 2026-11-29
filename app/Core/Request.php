<?php
declare(strict_types=1);

namespace Potmum\Core;

class Request
{
    public string $method;
    public string $path;
    public string $format;
    public array $query;
    public array $body;
    public array $files;
    public array $headers;

    public function __construct()
    {
        $rawMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $this->query = $_GET;
        $this->files = $_FILES;
        $this->headers = $this->extractHeaders();

        $contentType = strtolower((string)($this->headers['content-type'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $raw = (string)file_get_contents('php://input');
            $decoded = json_decode($raw, true);
            $this->body = is_array($decoded) ? $decoded : [];
        } elseif (in_array($rawMethod, ['PUT', 'PATCH', 'DELETE'], true) && empty($_POST)) {
            $raw = (string)file_get_contents('php://input');
            parse_str($raw, $parsed);
            $this->body = is_array($parsed) ? $parsed : [];
        } else {
            $this->body = $_POST;
        }

        // Method override for HTML forms (_method=PUT / DELETE)
        if ($rawMethod === 'POST' && isset($this->body['_method'])) {
            $override = strtoupper((string)$this->body['_method']);
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $rawMethod = $override;
            }
        }
        $this->method = $rawMethod;

        // Parse request path and strip base_path
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string)(parse_url($uri, PHP_URL_PATH) ?: '/');
        $basePath = (string)Config::get('base_path', '');
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }

        // Detect optional .json / .md format suffix (not on tags with dots unless explicitly .json/.md)
        $this->format = 'html';
        if (preg_match('/^(.+)\.(json|md)$/', $path, $m)) {
            $path = $m[1];
            $this->format = $m[2];
        } elseif (str_contains(strtolower((string)($this->headers['accept'] ?? '')), 'application/json')) {
            $this->format = 'json';
        }

        $this->path = '/' . trim($path, '/');
        if ($this->path !== '/') {
            $this->path = rtrim($this->path, '/');
        }
    }

    private function extractHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string)$value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = strtolower(str_replace('_', '-', $key));
                $headers[$name] = (string)$value;
            }
        }
        return $headers;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function csrfToken(): ?string
    {
        return $this->headers['x-csrf-token']
            ?? (isset($this->body['_csrf_token']) ? (string)$this->body['_csrf_token'] : null);
    }

    public function isJson(): bool
    {
        return $this->format === 'json';
    }

    public function isMd(): bool
    {
        return $this->format === 'md';
    }

    public function isWriteMethod(): bool
    {
        return in_array($this->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    public function basicAuthUser(): ?string
    {
        if (!empty($_SERVER['PHP_AUTH_USER'])) {
            return (string)$_SERVER['PHP_AUTH_USER'];
        }
        if (!empty($_SERVER['REMOTE_USER'])) {
            return (string)$_SERVER['REMOTE_USER'];
        }
        if (!empty($_SERVER['REDIRECT_REMOTE_USER'])) {
            return (string)$_SERVER['REDIRECT_REMOTE_USER'];
        }
        return null;
    }
}
