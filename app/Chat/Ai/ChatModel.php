<?php

namespace App\Chat\Ai;

/**
 * An AI model the chat assistant can talk to: Claude, or a free model on Ollama. Each one runs
 * its own tool loop, because their message formats differ.
 */
interface ChatModel
{
    /**
     * @param  array{cached: string, fresh: string}  $system  instructions: the part that never changes, then today's facts
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages  the conversation, oldest first
     * @param  list<array{name: string, description: string, schema: array<string, mixed>}>  $tools
     * @param  callable(string, array<string, mixed>): string  $runTool  runs one tool, returns its result as text
     */
    public function reply(array $system, array $messages, array $tools, callable $runTool): ModelReply;
}
