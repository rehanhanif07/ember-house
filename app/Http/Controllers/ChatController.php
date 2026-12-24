<?php

namespace App\Http\Controllers;

use App\Chat\Ai\ChatAssistant;
use App\Chat\ChatAnswers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The chat assistant's answers (phase 1: buttons and keywords, no AI). Read-only: ordering goes
 * through the normal basket and checkout.
 */
class ChatController extends Controller
{
    public function __construct(private ChatAnswers $answers) {}

    public function start(Request $request): JsonResponse
    {
        return response()->json($this->answers->start($request->user()));
    }

    public function hours(): JsonResponse
    {
        return response()->json($this->answers->hours());
    }

    public function delivery(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['postcode' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9][A-Za-z0-9 -]{1,9}$/']],
            ['postcode.*' => 'Please type a postcode, like SE1 7PB.'],
        );

        return response()->json($this->answers->delivery($data['postcode']));
    }

    public function menu(Request $request): JsonResponse
    {
        return response()->json($this->answers->menu($request->user()));
    }

    public function orders(Request $request): JsonResponse
    {
        return response()->json($this->answers->orders($request->user()));
    }

    /** A free-text question for the AI (phase 2). The chat sends the recent conversation each time. */
    public function ask(Request $request, ChatAssistant $assistant): JsonResponse
    {
        abort_unless(ChatAssistant::enabled(), 404);

        $data = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:20'],
            'messages.*.role' => ['required', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:1000'],
        ]);
        abort_unless(end($data['messages'])['role'] === 'user', 422);

        $visitor = $request->user() ? 'user:'.$request->user()->id : 'guest:'.$request->ip();

        return response()->json($assistant->ask($request->user(), $visitor, array_values($data['messages'])));
    }

    public function booking(Request $request): JsonResponse
    {
        $data = $request->validate([
            'party' => ['nullable', 'integer', 'min:1', 'max:50'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json($this->answers->booking(
            isset($data['party']) ? (int) $data['party'] : null,
            $data['date'] ?? null,
        ));
    }
}
