<?php

namespace App\Http\Controllers;

use App\Models\TrelloTaskEvent;
use App\Services\Trello\TaskFeed;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TrelloWebhookController extends Controller
{
    public function __invoke(Request $request, TaskFeed $feed): Response
    {
        if (in_array($request->method(), ['HEAD', 'GET'], true)) {
            return response('', 200);
        }

        if (! $feed->signatureOk($request)) {
            return response('', 401);
        }

        $action = $request->json('action');
        if (! is_array($action)) {
            return response('', 200);
        }

        $message = $feed->message($action);
        if ($message === null) {
            return response('', 200);
        }

        $actionId = trim((string) ($action['id'] ?? ''));
        $row = null;
        if ($actionId !== '') {
            try {
                $row = TrelloTaskEvent::query()->create(['action_id' => $actionId]);
            } catch (UniqueConstraintViolationException) {
                return response('', 200);
            }
        }

        if (! $feed->send($message)) {
            $row?->delete();

            return response('', 500);
        }

        return response('', 200);
    }
}
