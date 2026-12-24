<?php

namespace App\Chat\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * A free, open-source model running on Ollama (on this computer or your own server). No API
 * key and no cost per message, but small models make more mistakes: fine for learning.
 */
class OllamaModel implements ChatModel
{
    private const MAX_ROUNDS = 6;

    public function __construct(private string $url, private string $model) {}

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
            $response = Http::timeout(120)->post(rtrim($this->url, '/').'/api/chat', [
                'model' => $this->model,
                'messages' => $chat,
                'tools' => $toolDefinitions,
                'stream' => false,
            ]);

            if (! $response->successful()) {
                throw new RuntimeException('Ollama answered '.$response->status().': '.$response->body());
            }

            $message = $response->json('message') ?? [];
            $tokensIn += (int) $response->json('prompt_eval_count');
            $tokensOut += (int) $response->json('eval_count');
            $calls = $message['tool_calls'] ?? [];

            if ($calls === []) {
                return new ModelReply(trim((string) ($message['content'] ?? '')), $tokensIn, $tokensOut);
            }

            $chat[] = $message;

            foreach ($calls as $call) {
                $name = (string) ($call['function']['name'] ?? '');
                $arguments = $call['function']['arguments'] ?? [];
                $input = is_array($arguments) ? $arguments : (json_decode((string) $arguments, true) ?: []);
                $chat[] = ['role' => 'tool', 'tool_name' => $name, 'content' => $runTool($name, $input)];
            }
        }

        return new ModelReply('', $tokensIn, $tokensOut);
    }
}
