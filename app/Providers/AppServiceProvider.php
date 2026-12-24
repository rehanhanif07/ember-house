<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Chat\Ai\ChatModel;
use App\Chat\Ai\ClaudeModel;
use App\Chat\Ai\OllamaModel;
use App\Chat\Ai\OpenAiCompatibleModel;
use App\Site\RestaurantDetails;
use App\Operations\Operations;
use App\Reservations\BookingRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The chat assistant's AI model, as set by CHATBOT_AI.
        $this->app->bind(ChatModel::class, fn () => match (config('ember.chat_ai.provider')) {
            'claude' => new ClaudeModel(new AnthropicClient(apiKey: config('services.anthropic.key')), config('ember.chat_ai.claude_model')),
            'ollama' => new OllamaModel(config('ember.chat_ai.ollama_url'), config('ember.chat_ai.ollama_model')),
            'groq' => new OpenAiCompatibleModel('https://api.groq.com/openai/v1', (string) config('services.groq.key'), config('ember.chat_ai.groq_model')),
            'openrouter' => new OpenAiCompatibleModel('https://openrouter.ai/api/v1', (string) config('services.openrouter.key'), (string) config('ember.chat_ai.openrouter_model'), ['X-Title' => (string) config('app.name')]),
            default => throw new \RuntimeException('The chat AI is off (CHATBOT_AI).'),
        });

        // One per request, so their settings are read once.
        $this->app->scoped(Operations::class);
        $this->app->scoped(BookingRules::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Admin → Restaurant details replaces the .env address, phone and email everywhere.
        // Quiet before the database is set up (fresh installs, migrations).
        rescue(fn () => RestaurantDetails::apply(), report: false);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
