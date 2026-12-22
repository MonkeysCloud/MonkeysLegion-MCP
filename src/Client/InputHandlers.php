<?php
declare(strict_types=1);

namespace MonkeysLegion\Mcp\Client;

use Closure;

/** Explicit application callbacks; the client never opens roots or invokes a model on its own. */
final readonly class InputHandlers
{
    /** Each callback receives the request params as a stdClass and returns a JSON result object. */
    public function __construct(
        public ?Closure $elicitation = null,
        public ?Closure $sampling = null,
        public ?Closure $roots = null,
        public int $maxRounds = 3,
    ) {
        if ($maxRounds < 1 || $maxRounds > 10) {
            throw new \InvalidArgumentException('MCP input rounds must be between 1 and 10.');
        }
    }

    public function capabilities(): object
    {
        return (object) array_filter([
            'elicitation' => $this->elicitation === null ? null : (object) ['form' => new \stdClass()],
            'sampling' => $this->sampling === null ? null : new \stdClass(),
            'roots' => $this->roots === null ? null : new \stdClass(),
        ]);
    }

    /** @internal */
    public function callback(string $method, object $params): ?Closure
    {
        return match ($method) {
            'elicitation/create' => ($params->mode ?? 'form') === 'form' ? $this->elicitation : null,
            'sampling/createMessage' => isset($params->tools) || isset($params->toolChoice)
                || ($params->includeContext ?? 'none') !== 'none' ? null : $this->sampling,
            'roots/list' => $this->roots,
            default => null,
        };
    }
}
