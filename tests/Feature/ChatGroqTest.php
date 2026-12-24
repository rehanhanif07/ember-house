<?php

namespace Tests\Feature;

use App\Models\Dish;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The Groq driver, against a fake Groq: no real request leaves the test. */
class ChatGroqTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'ember.timezone' => 'UTC',
            'ember.chatbot' => true,
            'ember.chat_ai.provider' => 'groq',
            'ember.chat_ai.groq_model' => 'openai/gpt-oss-20b',
            'services.groq.key' => 'test-groq-key',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->seed(MenuSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_needs_a_key_and_a_model(): void
    {
        config(['services.groq.key' => null]);
        $this->postJson('/chat/ask', ['messages' => [['role' => 'user', 'content' => 'Hi']]])->assertNotFound();
    }

    public function test_it_runs_the_tools_groq_asks_for_and_returns_the_answer(): void
    {
        $burger = Dish::query()->where('slug', 'ember-smash-burger')->firstOrFail();

        Http::fake([
            'api.groq.com/*' => Http::sequence()
                // Round 1: Groq asks to show the burger.
                ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
                    'id' => 'call_1', 'type' => 'function',
                    'function' => ['name' => 'show_dishes', 'arguments' => json_encode(['dish_ids' => [$burger->id]])],
                ]]]]], 'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 20]])
                // Round 2: the answer.
                ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Our smash burger is a favourite.']]], 'usage' => ['prompt_tokens' => 950, 'completion_tokens' => 15]]),
        ]);

        $this->postJson('/chat/ask', ['messages' => [['role' => 'user', 'content' => 'Best burger?']]])
            ->assertOk()
            ->assertJsonPath('reply', 'Our smash burger is a favourite.')
            ->assertJsonPath('dishIds', [$burger->id]);

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.groq.com/openai/v1/chat/completions'
            && $r->hasHeader('Authorization', 'Bearer test-groq-key')
            && $r['model'] === 'openai/gpt-oss-20b'
            && $r['tools'][0]['type'] === 'function');

        // The tool result goes back with the call's id, and without "name" (Groq rejects it).
        Http::assertSent(function (Request $r) {
            $last = collect($r['messages'])->last();

            return $last['role'] === 'tool' && $last['tool_call_id'] === 'call_1' && ! array_key_exists('name', $last);
        });

        // Free tier: nothing counts towards the paid budget.
        $this->assertNull(Cache::get('chat-ai-spend:2026-12-07'));
    }

    public function test_a_rate_limit_gives_a_polite_answer(): void
    {
        Http::fake(['api.groq.com/*' => Http::response(['error' => ['message' => 'Rate limit reached']], 429)]);

        $this->postJson('/chat/ask', ['messages' => [['role' => 'user', 'content' => 'Hi']]])
            ->assertOk()
            ->assertJsonPath('limited', true);
    }
}
