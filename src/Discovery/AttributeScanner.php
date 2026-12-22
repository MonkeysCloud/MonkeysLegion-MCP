<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Discovery;

use MonkeysLegion\Mcp\Attributes\McpPrompt;
use MonkeysLegion\Mcp\Attributes\McpResource;
use MonkeysLegion\Mcp\Attributes\McpTool;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;
use MonkeysLegion\Mcp\Resource\ResourceDefinition;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\SchemaGenerator;
use MonkeysLegion\Mcp\Tool\ToolDefinition;

use ReflectionClass;
use ReflectionMethod;

/**
 * Scans PHP classes for #[McpTool], #[McpResource], and #[McpPrompt] attributes
 * and registers discovered capabilities in an McpServer instance.
 */
final class AttributeScanner
{
    /**
     * Scan one or more class names and register their MCP capabilities.
     *
     * @param list<string|object> $classes Class names or instances to scan
     */
    public static function scan(McpServer $server, array $classes): void
    {
        foreach ($classes as $classOrInstance) {
            $instance = is_object($classOrInstance) ? $classOrInstance : null;
            $className = is_object($classOrInstance) ? $classOrInstance::class : $classOrInstance;

            $reflection = new ReflectionClass($className);

            // Check for class-level #[McpTool] — all public methods become tools
            $classToolAttrs = $reflection->getAttributes(McpTool::class);
            $classTool = $classToolAttrs === [] ? null : $classToolAttrs[0]->newInstance();

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                // Skip constructor and magic methods
                if ($method->isConstructor() || str_starts_with($method->getName(), '__')) {
                    continue;
                }

                self::processToolAttribute($server, $method, $instance, $classTool);
                self::processResourceAttribute($server, $method, $instance);
                self::processPromptAttribute($server, $method, $instance);
            }
        }
    }

    /**
     * Scan a directory for PHP classes and register their MCP capabilities.
     *
     * @param string $directory Directory path to scan
     * @param string $namespace Base namespace for the directory
     */
    public static function scanDirectory(McpServer $server, string $directory, string $namespace): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $classes = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = str_replace(
                [$directory . DIRECTORY_SEPARATOR, '.php', DIRECTORY_SEPARATOR],
                ['', '', '\\'],
                $file->getPathname(),
            );

            $className = $namespace . '\\' . $relativePath;

            if (class_exists($className)) {
                $classes[] = $className;
            }
        }

        if ($classes !== []) {
            self::scan($server, $classes);
        }
    }

    /**
     * Process #[McpTool] attribute on a method.
     */
    private static function processToolAttribute(
        McpServer $server,
        ReflectionMethod $method,
        ?object $instance,
        ?McpTool $classTool,
    ): void {
        $attrs = $method->getAttributes(McpTool::class);
        $hasTool = $attrs !== [];

        // If neither method-level nor class-level tool, skip
        if (!$hasTool && $classTool === null) {
            return;
        }

        $attr = $hasTool ? $attrs[0]->newInstance() : null;

        $toolName = $attr?->name ?? $method->getName();
        $toolDesc = $attr?->description ?? self::extractDocComment($method);
        $schema   = SchemaGenerator::fromMethod($method);

        $callable = self::buildCallable($method, $instance);

        // Wrap the callable so it receives an $arguments array and
        // maps keys to the method's named parameters.
        $paramNames = array_map(
            fn(\ReflectionParameter $p) => $p->getName(),
            $method->getParameters(),
        );
        $wrappedHandler = static function (array $arguments) use ($callable, $paramNames): mixed {
            $ordered = [];
            foreach ($paramNames as $name) {
                $ordered[] = $arguments[$name] ?? null;
            }
            return $callable(...$ordered);
        };

        $scopes = [];
        foreach (array_merge($classTool?->scopes ?? [], $attr?->scopes ?? []) as $scope) {
            if (!in_array($scope, $scopes, true)) {
                $scopes[] = $scope;
            }
        }

        $server->addToolDefinition(new ToolDefinition(
            name: $toolName,
            description: $toolDesc,
            inputSchema: $schema,
            handler: $wrappedHandler,
            scopes: $scopes,
        ));
    }

    /**
     * Process #[McpResource] attribute on a method.
     */
    private static function processResourceAttribute(
        McpServer $server,
        ReflectionMethod $method,
        ?object $instance,
    ): void {
        $attrs = $method->getAttributes(McpResource::class);
        if ($attrs === []) {
            return;
        }

        $attr = $attrs[0]->newInstance();
        $callable = self::buildCallable($method, $instance);

        $server->addResourceDefinition(new ResourceDefinition(
            name: $attr->name ?? $method->getName(),
            uri: $attr->uri,
            mimeType: $attr->mimeType,
            description: $attr->description ?? self::extractDocComment($method),
            provider: fn(array $params) => $callable($params),
        ));
    }

    /**
     * Process #[McpPrompt] attribute on a method.
     */
    private static function processPromptAttribute(
        McpServer $server,
        ReflectionMethod $method,
        ?object $instance,
    ): void {
        $attrs = $method->getAttributes(McpPrompt::class);
        if ($attrs === []) {
            return;
        }

        $attr     = $attrs[0]->newInstance();
        $callable = self::buildCallable($method, $instance);

        // The method should return a PromptDefinition or a compatible array
        $result = $callable([]);

        if ($result instanceof PromptDefinition) {
            $server->addPrompt($result);
            return;
        }

        // Build a PromptDefinition from the return value
        $server->addPrompt(new PromptDefinition(
            name: $attr->name ?? $method->getName(),
            description: $attr->description ?? self::extractDocComment($method),
            arguments: $result['arguments'] ?? [],
            messages: $result['messages'] ?? [],
        ));
    }

    /**
     * Build a callable from a reflection method and optional instance.
     *
     * @return callable
     */
    private static function buildCallable(ReflectionMethod $method, ?object $instance): \Closure
    {
        if ($instance !== null) {
            return $method->getClosure($instance);
        }

        if ($method->isStatic()) {
            return $method->getClosure();
        }

        // Create a new instance (requires no constructor params)
        $class    = $method->getDeclaringClass();
        $newInstance = $class->newInstance();
        return $method->getClosure($newInstance);
    }

    /**
     * Extract the first line of a method's doc comment as a description.
     */
    private static function extractDocComment(ReflectionMethod $method): string
    {
        $doc = $method->getDocComment();
        if ($doc === false) {
            return $method->getName();
        }

        // Extract first meaningful line from PHPDoc
        $lines = explode("\n", $doc);
        foreach ($lines as $line) {
            $line = trim($line, " \t\n\r\0\x0B/*");
            if ($line !== '' && !str_starts_with($line, '@')) {
                return $line;
            }
        }

        return $method->getName();
    }
}
