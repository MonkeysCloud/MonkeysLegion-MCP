<?php
declare(strict_types=1);

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Elicitation\ElicitationSchema;
use Mcp\Schema\Enum\Role;
use Mcp\Schema\Request\CreateSamplingMessageRequest;
use Mcp\Schema\Request\ElicitRequest;
use Mcp\Schema\Request\ListRootsRequest;
use Mcp\Schema\Result\InputRequiredResult;
use Mcp\Schema\Content\SamplingMessage;
use Mcp\Server\ClientGateway;
use Mcp\Server\RequestContext;
use MonkeysLegion\Mcp\Prompt\PromptDefinition;
use MonkeysLegion\Mcp\Server\McpServer;
use MonkeysLegion\Mcp\Tool\ToolResult;

return static function (McpServer $registry): void {
    $schema = ['type' => 'object', 'additionalProperties' => false];
    $sample = new CreateSamplingMessageRequest([
        new SamplingMessage(Role::User, new TextContent('What is the capital of France?')),
    ], maxTokens: 100);
    $elicit = ElicitRequest::forForm('What is your name?', ElicitationSchema::fromArray([
        'type' => 'object', 'properties' => ['name' => ['type' => 'string']], 'required' => ['name'],
    ]));
    $roots = new ListRootsRequest();
    $confirm = ElicitRequest::forForm('Please confirm', ElicitationSchema::fromArray([
        'type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'],
    ]));
    $color = ElicitRequest::forForm('What is your favorite color?', ElicitationSchema::fromArray([
        'type' => 'object', 'properties' => ['color' => ['type' => 'string']], 'required' => ['color'],
    ]));
    $stateHandler = static function (RequestContext $context) use ($confirm): string|InputRequiredResult {
        $input = $context->getInputContext();
        if (($input?->requestState()['step'] ?? null) === 'confirm'
            && ($input->elicitResult('confirm')?->content['ok'] ?? null) === true) {
            return 'state-ok';
        }
        return new InputRequiredResult(['confirm' => $confirm], $context->mintRequestState(['step' => 'confirm']));
    };

    $handlers = [
        'sampling' => static function (RequestContext $context) use ($sample): string|InputRequiredResult {
            $answer = $context->getInputContext()?->samplingResult('capital_question');
            return $answer?->content instanceof TextContent ? $answer->content->text
                : new InputRequiredResult(['capital_question' => $sample]);
        },
        'list_roots' => static function (RequestContext $context) use ($roots): string|InputRequiredResult {
            $answer = $context->getInputContext()?->rootsResult('client_roots');
            return $answer === null ? new InputRequiredResult(['client_roots' => $roots])
                : 'Roots: ' . implode(', ', array_map(static fn ($root) => $root->uri, $answer->roots));
        },
        'elicitation' => static function (RequestContext $context) use ($elicit): string|InputRequiredResult {
            $answer = $context->getInputContext()?->elicitResult('user_name');
            if ($answer === null || ($answer->isAccepted() && !is_string($answer->content['name'] ?? null))) {
                return new InputRequiredResult(['user_name' => $elicit]);
            }
            return $answer->isAccepted() ? 'Hello, ' . $answer->content['name'] . '!' : 'Declined';
        },
        'multiple_inputs' => static function (RequestContext $context) use ($elicit, $sample, $roots): string|InputRequiredResult {
            $input = $context->getInputContext();
            if (($input?->requestState()['step'] ?? null) === 'collect'
                && $input->elicitResult('user_name') !== null && $input->samplingResult('greeting') !== null
                && $input->rootsResult('client_roots') !== null) {
                return 'All fixture inputs received';
            }
            return new InputRequiredResult(['user_name' => $elicit, 'greeting' => $sample, 'client_roots' => $roots],
                $context->mintRequestState(['step' => 'collect']));
        },
        'request_state' => $stateHandler,
        'tampered_state' => $stateHandler,
        'multi_round' => static function (RequestContext $context) use ($elicit, $color): string|InputRequiredResult {
            $input = $context->getInputContext();
            $step = $input?->requestState()['step'] ?? null;
            if ($step === 'color') {
                if (is_string($input->elicitResult('step2')?->content['color'] ?? null)) {
                    return 'Both answers received';
                }
                return new InputRequiredResult(['step2' => $color], $context->mintRequestState(['step' => 'color']));
            }
            if ($step === 'name' && is_string($input->elicitResult('step1')?->content['name'] ?? null)) {
                return new InputRequiredResult(['step2' => $color], $context->mintRequestState(['step' => 'color']));
            }
            return new InputRequiredResult(['step1' => $elicit], $context->mintRequestState(['step' => 'name']));
        },
        'capabilities' => static fn (RequestContext $context): InputRequiredResult =>
            new InputRequiredResult(['sample' => $sample]),
    ];
    $registry->addPrompt(new PromptDefinition('test_input_required_result_prompt', 'Ask for fixture context',
        gatewayHandler: static function (array $args, ClientGateway $client): array {
            $answer = $client->elicit('What context should the prompt use?', ElicitationSchema::fromArray([
                'type' => 'object', 'properties' => ['context' => ['type' => 'string']], 'required' => ['context'],
            ]), timeout: 3, key: 'user_context');
            $text = $answer->isAccepted() && is_string($answer->content['context'] ?? null)
                ? $answer->content['context'] : 'No context provided';
            return [['role' => 'user', 'content' => ['type' => 'text', 'text' => $text]]];
        }));
    $registry->addGatewayTool('test_streaming_elicitation', 'Report progress and return an elicitation request', $schema,
        static function (array $arguments, ClientGateway $client, RequestContext $context) use ($elicit): ToolResult|InputRequiredResult {
            if (!$context->getProtocolVersion()->isModern()) {
                return ToolResult::error('Modern protocol required.');
            }
            $client->progress(1, 2);
            return new InputRequiredResult(['user_name' => $elicit]);
        });
    $registry->addGatewayTool('test_logging_tool', 'Exercise request-scoped logging', $schema,
        static function (array $arguments, ClientGateway $client): string {
            $client->log(\Mcp\Schema\Enum\LoggingLevel::Info, 'Fixture log');
            return 'Fixture complete';
        });
    $registry->addGatewayTool('test_missing_capability', 'Require a sampling declaration', $schema,
        static fn (array $arguments, ClientGateway $client, RequestContext $context): ToolResult|InputRequiredResult =>
            $context->getProtocolVersion()->isModern()
                ? new InputRequiredResult(['sample' => $sample]) : ToolResult::error('Modern protocol required.'));
    $registry->addTool('test_mirrored_argument', 'Echo a fixture argument mirrored in a request header', [
        'type' => 'object',
        'properties' => ['message' => ['type' => 'string', 'x-mcp-header' => 'Message']],
        'required' => ['message'], 'additionalProperties' => false,
    ], static fn (array $arguments): string => $arguments['message']);
    foreach ($handlers as $name => $handler) {
        $registry->addGatewayTool('test_input_required_result_' . $name, 'Fixed input continuation fixture', $schema,
            static fn (array $arguments, ClientGateway $client, RequestContext $context): string|ToolResult|InputRequiredResult =>
                $context->getProtocolVersion()->isModern() ? $handler($context) : ToolResult::error('Modern protocol required.'));
    }
};
