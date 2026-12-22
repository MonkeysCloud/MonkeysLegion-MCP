<?php
declare(strict_types=1);

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Elicitation\ElicitationSchema;
use Mcp\Schema\Enum\LoggingLevel;
use Mcp\Server\ClientGateway;
use Mcp\Server\RequestContext;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\ToolResult;

return static function (McpServer $registry): void {
    $empty = ['type' => 'object', 'additionalProperties' => false];
    $stringArgument = static fn (string $name): array => [
        'type' => 'object', 'properties' => [$name => ['type' => 'string']],
        'required' => [$name], 'additionalProperties' => false,
    ];
    $registry->addResource('watched_resource', 'test://watched-resource', 'Fixed resource content', 'text/plain');
    $registry->addGatewayTool('test_tool_with_logging', 'Report fixture logs', $empty,
        static function (array $args, ClientGateway $client): string {
            $client->log(LoggingLevel::Info, 'Tool execution started');
            usleep(50_000);
            $client->log(LoggingLevel::Info, 'Tool processing data');
            usleep(50_000);
            $client->log(LoggingLevel::Info, 'Tool execution completed');
            return 'Fixture complete';
        });
    $registry->addGatewayTool('test_sampling', 'Request a synthetic sample', $stringArgument('prompt'),
        static function (array $args, ClientGateway $client, RequestContext $context): string|ToolResult {
            if ($context->getProtocolVersion()->isModern() || !$client->supportsSampling()) {
                return ToolResult::error('Handshake sampling is unavailable.');
            }
            $sample = $client->sample($args['prompt'], maxTokens: 100, timeout: 2)->content;
            return $sample instanceof TextContent ? 'LLM response: ' . $sample->text : ToolResult::error('Expected text.');
        });
    $ask = static function (ClientGateway $client, RequestContext $context, string $message, array $properties): ToolResult|string {
        if ($context->getProtocolVersion()->isModern() || !$client->supportsElicitation()) {
            return ToolResult::error('Handshake elicitation is unavailable.');
        }
        $answer = $client->elicit($message, ElicitationSchema::fromArray([
            'type' => 'object', 'properties' => $properties, 'required' => array_keys($properties),
        ]), timeout: 2);
        return 'Elicitation completed: action=' . $answer->action->value;
    };
    $registry->addGatewayTool('test_elicitation', 'Ask for fixture data', $stringArgument('message'),
        static fn (array $args, ClientGateway $client, RequestContext $context): ToolResult|string =>
            $ask($client, $context, $args['message'], [
                'username' => ['type' => 'string'], 'email' => ['type' => 'string'],
            ]));
    $registry->addGatewayTool('test_elicitation_sep1034_defaults', 'Ask with primitive defaults', $empty,
        static fn (array $args, ClientGateway $client, RequestContext $context): ToolResult|string =>
            $ask($client, $context, 'Review the defaults', [
                'name' => ['type' => 'string', 'default' => 'John Doe'],
                'age' => ['type' => 'integer', 'default' => 30],
                'score' => ['type' => 'number', 'default' => 95.5],
                'status' => ['type' => 'string', 'enum' => ['active', 'inactive', 'pending'], 'default' => 'active'],
                'verified' => ['type' => 'boolean', 'default' => true],
            ]));
    $registry->addGatewayTool('test_elicitation_sep1330_enums', 'Ask with enum variants', $empty,
        static fn (array $args, ClientGateway $client, RequestContext $context): ToolResult|string =>
            $ask($client, $context, 'Choose some options', [
                'untitledSingle' => ['type' => 'string', 'enum' => ['option1', 'option2', 'option3']],
                'titledSingle' => ['type' => 'string', 'oneOf' => [['const' => 'value1', 'title' => 'First Option'], ['const' => 'value2', 'title' => 'Second Option']]],
                'legacyEnum' => ['type' => 'string', 'enum' => ['opt1', 'opt2'], 'enumNames' => ['Option One', 'Option Two']],
                'untitledMulti' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['option1', 'option2', 'option3']]],
                'titledMulti' => ['type' => 'array', 'items' => ['anyOf' => [['const' => 'value1', 'title' => 'First Choice'], ['const' => 'value2', 'title' => 'Second Choice']]]],
            ]));
};
