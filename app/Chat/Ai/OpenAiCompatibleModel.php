<?php

namespace App\Chat\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Any service with the common "OpenAI-style" chat API: Groq, OpenRouter and others. Most have
 * free tiers with request limits, which suit learning and testing.
 */
class OpenAiCompatibleModel implements ChatModel
{
    private const MAX_ROUNDS = 6;

    /** @param  array<string, string>  $headers  extra headers some services ask for */
    public function __construct(
        private string $baseUrl,
        #[\SensitiveParameter] private string $apiKey,
        private string $model,
        private array $headers = [],
    ) {}

    public function reply(array $system, array $messages, array $tools, callable $runTool): ModelReply
    {
        $chat = [['role' => 'system', 'content' => $system['cached']."\n\n".$system['fresh']], ...$messages];
        $toolDefinitions = array_map(fn (array $t) => [
            'type' => 'function',
            'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema']],
        ], $tools);
        $tokensIn = 0;
        $tokensOut = 0;

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $response = Http::withToken($this->apiKey)
                ->withHeaders($this->headers)
                ->timeout(60)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->model,
                    'messages' => $chat,
                    'tools' => $toolDefinitions,
                    'tool_choice' => 'auto',
                ]);

            if (! $response->successful()) {
                // 429 means the free tier's limit was reached; the chat answers politely either way.
                throw new RuntimeException("{$this->baseUrl} answered {$response->status()}: ".str($response->body())->limit(300));
            }

            $message = $response->json('choices.0.message') ?? [];
            $tokensIn += (int) $response->json('usage.prompt_tokens');
            $tokensOut += (int) $response->json('usage.completion_tokens');
            $calls = $message['tool_calls'] ?? [];

            if ($calls === []) {
                return new ModelReply(trim((string) ($message['content'] ?? '')), $tokensIn, $tokensOut);
            }

            // Send the assistant's tool calls back as they came, then one result per call.
            $chat[] = ['role' => 'assistant', 'content' => $message['content'] ?? null, 'tool_calls' => $calls];

            foreach ($calls as $call) {
                $input = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $chat[] = [
                    'role' => 'tool',
                    'tool_call_id' => (string) ($call['id'] ?? ''),
                    'content' => $runTool((string) ($call['function']['name'] ?? ''), is_array($input) ? $input : []),
                ];
            }
        }

        return new ModelReply('', $tokensIn, $tokensOut);
    }
}
