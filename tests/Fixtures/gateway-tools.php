<?php
declare(strict_types=1);

use Mcp\Schema\Elicitation\ElicitationSchema;
use Mcp\Schema\Content\TextContent;
use Mcp\Server\ClientGateway;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\ToolResult;

/** Register deterministic capabilities for wire tests; never used in an application. */
return static function (McpServer $registry): void {
    $empty = ['type' => 'object', 'additionalProperties' => false];
    $registry->addGatewayTool('fixture_sample', 'Request a fixed sample', $empty,
        static function (array $args, ClientGateway $client): ToolResult|string {
            if (!$client->supportsSampling()) {
                return ToolResult::error('Client did not declare sampling.');
            }
            $content = $client->sample('fixture prompt', maxTokens: 32, timeout: 3)->content;
            return $content instanceof TextContent ? $content->text : ToolResult::error('Expected text.');
        });
    $registry->addGatewayTool('fixture_roots', 'Count roots without opening them', $empty,
        static fn (array $args, ClientGateway $client): ToolResult|string => $client->supportsRoots()
            ? 'roots: ' . count($client->listRoots(timeout: 3)->roots)
            : ToolResult::error('Client did not declare roots.'));
    $registry->addGatewayTool('fixture_elicit', 'Request a non-sensitive color', [
        'type' => 'object', 'properties' => ['label' => ['type' => 'string']], 'required' => ['label'],
        'additionalProperties' => false,
    ], static function (array $args, ClientGateway $client): ToolResult|string {
        // The modern SDK checks the client capability when it emits the input-required result.
        $answer = $client->elicit('Choose a color', ElicitationSchema::fromArray([
            'type' => 'object', 'properties' => ['color' => ['type' => 'string', 'enum' => ['blue', 'green']]],
            'required' => ['color'],
        ]), timeout: 3, key: 'color');
        if (!$answer->isAccepted()) {
            return 'declined';
        }
        $color = $answer->content['color'] ?? null;
        if (!in_array($color, ['blue', 'green'], true)) {
            return ToolResult::error('Invalid color.');
        }
        if (PHP_SAPI === 'cli-server') {
            $confirmation = $client->elicit('Confirm the color', ElicitationSchema::fromArray([
                'type' => 'object', 'properties' => ['confirm' => ['type' => 'boolean']],
                'required' => ['confirm'],
            ]), timeout: 3, key: 'confirm');
            if (!$confirmation->isAccepted() || ($confirmation->content['confirm'] ?? null) !== true) {
                return 'declined';
            }
        }
        return $args['label'] . ': ' . $color;
    }, scopes: PHP_SAPI === 'cli-server' ? ['fixture:read'] : []);
};
