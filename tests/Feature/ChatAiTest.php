<?php

namespace Tests\Feature;

use App\Chat\Ai\ChatModel;
use App\Chat\Ai\ModelReply;
use App\Models\Dish;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** The chat's AI (phase 2), with a stand-in model: no real AI is called. */
class ChatAiTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{name: string, input: array<string, mixed>, result: string}> */
    private array $toolCalls = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'ember.timezone' => 'UTC',
            'ember.chatbot' => true,
            'ember.chat_ai.provider' => 'ollama',
            'ember.chat_ai.messages_per_hour' => 20,
            'ember.chat_ai.daily_budget' => 2,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 13:00', 'UTC'));
        $this->seed(MenuSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * A stand-in model that calls the given tools, then answers.
     *
     * @param  list<array{0: string, 1: array<string, mixed>}>  $calls
     */
    private function model(array $calls, string $answer, int $tokens = 0, bool $refused = false): void
    {
        $test = $this;
        $this->app->instance(ChatModel::class, new class($calls, $answer, $tokens, $refused, $test) implements ChatModel
        {
            public function __construct(private array $calls, private string $answer, private int $tokens, private bool $refused, private ChatAiTest $test) {}

            public function reply(array $system, array $messages, array $tools, callable $runTool): ModelReply
            {
                foreach ($this->calls as [$name, $input]) {
                    $this->test->recordToolCall($name, $input, $runTool($name, $input));
                }

                return new ModelReply($this->answer, $this->tokens, $this->tokens, refused: $this->refused);
            }
        });
    }

    /** @param  array<string, mixed>  $input */
    public function recordToolCall(string $name, array $input, string $result): void
    {
        $this->toolCalls[] = ['name' => $name, 'input' => $input, 'result' => $result];
    }

    private function ask(string $question)
    {
        return $this->postJson('/chat/ask', ['messages' => [['role' => 'user', 'content' => $question]]]);
    }

    public function test_it_is_off_unless_switched_on(): void
    {
        config(['ember.chat_ai.provider' => 'off']);
        $this->ask('Anything spicy?')->assertNotFound();

        config(['ember.chat_ai.provider' => 'claude', 'services.anthropic.key' => null]);
        $this->ask('Anything spicy?')->assertNotFound();
    }

    public function test_the_model_searches_the_menu_and_shows_dishes(): void
    {
        $burger = Dish::query()->where('slug', 'ember-smash-burger')->firstOrFail();
        $this->model([['search_menu', ['query' => 'burger']], ['show_dishes', ['dish_ids' => [$burger->id, 999999]]]], 'Try our smash burger.');

        $this->ask('I fancy a burger')
            ->assertOk()
            ->assertJsonPath('reply', 'Try our smash burger.')
            ->assertJsonPath('dishIds', [$burger->id])
            ->assertJsonPath('limited', false);

        $this->assertStringContainsString('Ember smash burger', $this->toolCalls[0]['result']);
    }

    public function test_tools_leave_out_dishes_with_an_allergen(): void
    {
        $this->model([['search_menu', ['without_allergens' => ['Gluten']]]], 'Here you go.');
        $this->ask('Anything gluten-free?')->assertOk();

        foreach (json_decode($this->toolCalls[0]['result'], true)['dishes'] as $dish) {
            $this->assertNotContains('Gluten', $dish['allergens']);
        }
    }

    public function test_guests_get_no_orders_from_the_tools(): void
    {
        $this->model([['my_orders', []]], 'Please sign in.');
        $this->ask('Where is my order?')->assertOk();

        $this->assertStringContainsString('not signed in', $this->toolCalls[0]['result']);
    }

    public function test_it_limits_questions_per_hour(): void
    {
        config(['ember.chat_ai.messages_per_hour' => 1]);
        $this->model([], 'Hello!');

        $this->actingAs(User::factory()->create());
        $this->ask('Hi')->assertJsonPath('limited', false);
        $this->ask('Hi again')->assertJsonPath('limited', true);
    }

    public function test_it_stops_at_the_daily_budget(): void
    {
        // Only Claude is paid, so only Claude counts towards the budget.
        config(['ember.chat_ai.provider' => 'claude', 'services.anthropic.key' => 'test-key', 'ember.chat_ai.daily_budget' => 0.01]);
        // 1,000 input + 1,000 output tokens at $4 / $20 per million = $0.024.
        $this->model([], 'Hello!', tokens: 1000);

        $this->ask('Hi')->assertJsonPath('limited', false);
        $this->ask('Hi again')->assertJsonPath('limited', true);
        $this->assertSame(24000, (int) Cache::get('chat-ai-spend:2026-12-07'));
    }

    public function test_a_refusal_or_an_error_gives_a_polite_answer(): void
    {
        $this->model([], '', refused: true);
        $this->ask('Something odd')->assertOk()->assertJsonPath('limited', true);

        $this->app->instance(ChatModel::class, new class implements ChatModel
        {
            public function reply(array $system, array $messages, array $tools, callable $runTool): ModelReply
            {
                throw new RuntimeException('Model is down');
            }
        });
        $this->ask('Hello?')->assertOk()->assertJsonPath('limited', true);
    }

    public function test_the_conversation_must_end_with_the_customer(): void
    {
        $this->model([], 'Hi');

        $this->postJson('/chat/ask', ['messages' => [['role' => 'assistant', 'content' => 'Hi']]])->assertStatus(422);
        $this->postJson('/chat/ask', ['messages' => [['role' => 'user', 'content' => str_repeat('a', 1001)]]])->assertStatus(422);
    }
}
