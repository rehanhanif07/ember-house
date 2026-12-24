<?php

namespace App\Chat\Ai;

use Anthropic\Client;

/**
 * Claude, through Anthropic's official PHP SDK. Runs the tool loop: Claude asks for a tool,
 * we run it and send the result back, until Claude answers.
 */
class ClaudeModel implements ChatModel
{
    /** A chat turn that needs more tool rounds than this is going in circles. */
    private const MAX_ROUNDS = 6;

    public function __construct(private Client $client, private string $model) {}

    public function reply(array $system, array $messages, array $tools, callable $runTool): ModelReply
    {
        $toolDefinitions = array_map(fn (array $t) => [
            'name' => $t['name'],
            'description' => $t['description'],
            'inputSchema' => $t['schema'],
        ], $tools);

        // The fixed instructions and the tools are cached, so each message only pays in full for what's new.
        $systemBlocks = [
            ['type' => 'text', 'text' => $system['cached'], 'cacheControl' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => $system['fresh']],
        ];

        $usage = ['in' => 0, 'out' => 0, 'read' => 0, 'write' => 0];

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $response = $this->client->beta->messages->create(
                model: $this->model,
                maxTokens: 16000,
                system: $systemBlocks,
                tools: $toolDefinitions,
                messages: $messages,
                // Chat answers are short and quick; low effort keeps them fast and cheap.
                outputConfig: ['effort' => 'low'],
                // If this model declines a request, the API retries it on a suitable fallback model.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );

            $usage['in'] += $response->usage->inputTokens;
            $usage['out'] += $response->usage->outputTokens;
            $usage['read'] += $response->usage->cacheReadInputTokens ?? 0;
            $usage['write'] += $response->usage->cacheCreationInputTokens ?? 0;

            if ($response->stopReason === 'refusal') {
                return $this->done('', $usage, refused: true);
            }

            if ($response->stopReason !== 'tool_use') {
                $text = '';

                foreach ($response->content as $block) {
                    if ($block->type === 'text') {
                        $text .= $block->text;
                    }
                }

                return $this->done(trim($text), $usage);
            }

            $results = [];

            foreach ($response->content as $block) {
                if ($block->type === 'tool_use') {
                    $results[] = [
                        'type' => 'tool_result',
                        'toolUseID' => $block->id,
                        'content' => $runTool($block->name, is_array($block->input) ? $block->input : []),
                    ];
                }
            }

            // The whole assistant turn goes back unchanged (thinking and fallback blocks included).
            $messages[] = ['role' => 'assistant', 'content' => $response->content];
            $messages[] = ['role' => 'user', 'content' => $results];
        }

        return $this->done('', $usage);
    }

    /** @param  array{in: int, out: int, read: int, write: int}  $usage */
    private function done(string $text, array $usage, bool $refused = false): ModelReply
    {
        return new ModelReply($text, $usage['in'], $usage['out'], $usage['read'], $usage['write'], $refused);
    }
}
