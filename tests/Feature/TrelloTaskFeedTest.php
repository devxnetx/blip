<?php

namespace Tests\Feature;

use App\Models\TrelloTaskEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrelloTaskFeedTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = 'https://kostaa.space/trello/webhook';

    private int $discordStatus = 200;

    /** @var array<string, mixed> */
    private array $discordBody = ['id' => 'msg-1'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'blip.discord_bot_token' => 'bot-token',
            'blip.discord_task_channel_id' => '1577219643234328617',
            'blip.trello_key' => 'test-key',
            'blip.trello_token' => 'test-token',
            'blip.trello_secret' => 'test-secret',
            'blip.trello_board' => 'f7V0aAwm',
            'blip.trello_callback' => self::CALLBACK,
        ]);

        Http::fake(function ($request) {
            if (str_contains($request->url(), '/channels/1577219643234328617/messages')) {
                return Http::response($this->discordBody, $this->discordStatus);
            }

            return null;
        });
    }

    public function test_trello_can_reach_the_callback(): void
    {
        $this->head('/trello/webhook')->assertOk();
        $this->get('/trello/webhook')->assertOk();
    }

    public function test_a_bad_signature_is_refused(): void
    {
        $this->call('POST', '/trello/webhook', server: [
            'HTTP_X_TRELLO_WEBHOOK' => 'nope',
            'CONTENT_TYPE' => 'application/json',
        ], content: '{"action":{}}')->assertStatus(401);

        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function columns(): array
    {
        return [
            'to do' => ['To Do', 0x3B82F6],
            'idea' => ['Idea', 0xF97316],
            'review' => ['Review', 0xEAB308],
            'done' => ['Done', 0x22C55E],
            'rejected' => ['Rejected', 0xEF4444],
        ];
    }

    #[DataProvider('columns')]
    public function test_a_new_task_uses_the_column_color(string $list, int $color): void
    {
        $this->postAction([
            'id' => 'act-'.$list,
            'type' => 'createCard',
            'data' => [
                'card' => ['name' => 'Map search', 'shortLink' => 'abc123'],
                'list' => ['name' => $list],
                'board' => ['shortLink' => 'f7V0aAwm'],
            ],
        ])->assertOk();

        Http::assertSent(function ($request) use ($color): bool {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/channels/1577219643234328617/messages')
                && ($request['embeds'][0]['description'] ?? null) === '[Map search](https://trello.com/c/abc123) created'
                && ($request['embeds'][0]['color'] ?? null) === $color
                && ($request['allowed_mentions']['parse'] ?? null) === [];
        });
    }

    public function test_a_move_colors_both_columns(): void
    {
        $this->postAction([
            'id' => 'act-move',
            'type' => 'updateCard',
            'data' => [
                'old' => ['idList' => 'list-idea'],
                'card' => ['name' => 'Map search', 'shortLink' => 'abc123'],
                'listBefore' => ['name' => 'Idea'],
                'listAfter' => ['name' => 'Review'],
                'board' => ['shortLink' => 'f7V0aAwm'],
            ],
        ])->assertOk();

        Http::assertSent(function ($request): bool {
            return ($request['content'] ?? null) === '[Map search](https://trello.com/c/abc123) moved 🟠 Idea -> 🟡 Review';
        });
    }

    public function test_every_move_keeps_the_two_column_colors(): void
    {
        $this->postAction([
            'id' => 'act-reject',
            'type' => 'updateCard',
            'data' => [
                'card' => ['name' => 'Map search', 'id' => 'aabbccddeeff001122334455'],
                'listBefore' => ['name' => 'To Do'],
                'listAfter' => ['name' => 'Rejected'],
                'board' => ['shortLink' => 'f7V0aAwm'],
            ],
        ])->assertOk();

        Http::assertSent(function ($request): bool {
            return ($request['content'] ?? null) === '[Map search](https://trello.com/c/aabbccddeeff001122334455) moved 🔵 To Do -> 🔴 Rejected';
        });
    }

    public function test_a_comment_uses_the_column_color(): void
    {
        $this->postAction([
            'id' => 'act-comment',
            'type' => 'commentCard',
            'memberCreator' => ['fullName' => 'Maria', 'username' => 'maria'],
            'data' => [
                'text' => 'Looks good',
                'card' => ['name' => 'Map search', 'shortLink' => 'abc123'],
                'list' => ['name' => 'Done'],
                'board' => ['shortLink' => 'f7V0aAwm'],
            ],
        ])->assertOk();

        Http::assertSent(function ($request): bool {
            return ($request['embeds'][0]['description'] ?? null) === '[Map search](https://trello.com/c/abc123) Maria wrote comment: Looks good'
                && ($request['embeds'][0]['color'] ?? null) === 0x22C55E;
        });
    }

    public function test_renames_and_other_boards_stay_quiet(): void
    {
        $this->postAction([
            'id' => 'act-rename',
            'type' => 'updateCard',
            'data' => [
                'old' => ['name' => 'Old'],
                'card' => ['name' => 'New'],
                'board' => ['shortLink' => 'f7V0aAwm'],
            ],
        ])->assertOk();

        $this->postAction([
            'id' => 'act-other',
            'type' => 'createCard',
            'data' => [
                'card' => ['name' => 'Elsewhere'],
                'list' => ['name' => 'To Do'],
                'board' => ['shortLink' => 'other'],
            ],
        ])->assertOk();

        Http::assertNothingSent();
        $this->assertSame(0, TrelloTaskEvent::query()->count());
    }

    public function test_a_repeated_action_is_posted_once(): void
    {
        $action = [
            'id' => 'act-once',
            'type' => 'createCard',
            'data' => [
                'card' => ['name' => 'Map search'],
                'list' => ['name' => 'Idea'],
                'board' => ['shortLink' => 'f7V0aAwm'],
            ],
        ];

        $this->postAction($action)->assertOk();
        $this->postAction($action)->assertOk();

        $posts = collect(Http::recorded())->filter(
            fn ($pair) => $pair[0]->method() === 'POST' && str_contains($pair[0]->url(), '/messages')
        );
        $this->assertCount(1, $posts);
        $this->assertSame(1, TrelloTaskEvent::query()->count());
    }

    public function test_a_refused_discord_post_can_be_tried_again(): void
    {
        $this->discordStatus = 403;
        $this->discordBody = ['message' => 'no'];

        $action = [
            'id' => 'act-retry',
            'type' => 'createCard',
            'data' => [
                'card' => ['name' => 'Map search'],
                'list' => ['name' => 'Review'],
                'board' => ['shortLink' => 'f7V0aAwm'],
            ],
        ];

        $this->postAction($action)->assertStatus(500);
        $this->assertSame(0, TrelloTaskEvent::query()->count());

        $this->discordStatus = 200;
        $this->discordBody = ['id' => 'msg-2'];

        $this->postAction($action)->assertOk();
        $this->assertSame(1, TrelloTaskEvent::query()->count());
    }

    public function test_the_webhook_is_registered_once(): void
    {
        Http::fake(function ($request) {
            if ($request->method() === 'GET' && str_contains($request->url(), '/boards/')) {
                return Http::response(['id' => 'board-1']);
            }

            if ($request->method() === 'GET' && str_contains($request->url(), '/webhooks')) {
                return Http::response([]);
            }

            if ($request->method() === 'POST' && str_contains($request->url(), '/webhooks')) {
                return Http::response(['id' => 'hook-1', 'active' => true]);
            }

            return Http::response('missing', 404);
        });

        $this->artisan('trello:watch')
            ->expectsOutput('Trello task webhook is ready.')
            ->assertSuccessful();

        Http::assertSent(function ($request): bool {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/webhooks')
                && $request['callbackURL'] === self::CALLBACK
                && $request['idModel'] === 'board-1'
                && $request['description'] === 'Kostaa task changes';
        });
    }

    public function test_an_active_webhook_is_left_alone(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/boards/')) {
                return Http::response(['id' => 'board-1']);
            }

            if ($request->method() === 'GET' && str_contains($request->url(), '/webhooks')) {
                return Http::response([[
                    'id' => 'hook-1',
                    'callbackURL' => self::CALLBACK,
                    'active' => true,
                ]]);
            }

            return null;
        });

        $this->artisan('trello:watch')->assertSuccessful();

        Http::assertNotSent(fn ($request): bool => $request->method() === 'POST');
    }

    public function test_an_inactive_webhook_is_replaced(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/boards/')) {
                return Http::response(['id' => 'board-1']);
            }

            if ($request->method() === 'GET') {
                return Http::response([[
                    'id' => 'hook-old',
                    'callbackURL' => self::CALLBACK,
                    'active' => false,
                ]]);
            }

            if ($request->method() === 'DELETE') {
                return Http::response('', 200);
            }

            if ($request->method() === 'POST') {
                return Http::response(['id' => 'hook-new']);
            }

            return Http::response('missing', 404);
        });

        $this->artisan('trello:watch')->assertSuccessful();

        Http::assertSent(fn ($request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/webhooks/hook-old'));
        Http::assertSent(fn ($request): bool => $request->method() === 'POST' && $request['callbackURL'] === self::CALLBACK);
    }

    /**
     * @param  array<string, mixed>  $action
     */
    private function postAction(array $action): \Illuminate\Testing\TestResponse
    {
        $body = json_encode(['action' => $action], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = base64_encode(hash_hmac('sha1', $body.self::CALLBACK, 'test-secret', true));

        return $this->call('POST', '/trello/webhook', server: [
            'HTTP_X_TRELLO_WEBHOOK' => $signature,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], content: $body);
    }
}
