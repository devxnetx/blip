<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\ContactMessage;
use App\Models\Device;
use App\Models\Pin;
use App\Models\Reply;
use App\Models\Report;
use App\Models\User;
use App\Support\MapCache;
use App\Support\PinPage;
use App\Support\SqliteLike;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Puts a style file from public/ into the page itself. Nothing then waits for a second request,
        // which on a phone is the longest part of opening a page.
        Blade::directive('css', fn (string $file): string => "<?php echo '<style>'.preg_replace(['#/\\*.*?\\*/#s', '#\\s+#'], ['', ' '], file_get_contents(public_path({$file}))).'</style>'; ?>");

        $record = function ($model): void {
            if (is_string($model->device_hash) && $model->device_hash !== '') {
                Device::record($model->device_hash);
            }
        };

        Pin::created($record);
        Reply::created($record);
        Report::created($record);

        $forgetMap = function (): void {
            MapCache::forget();
        };
        Pin::saved($forgetMap);
        Pin::deleted($forgetMap);
        User::saved(fn () => Pin::forgetStaff());
        User::deleted(fn () => Pin::forgetStaff());
        $this->readCyrillicOnSqlite();
        ContactMessage::saved(fn () => Cache::forget('admin.unread-contacts'));
        ContactMessage::deleted(fn () => Cache::forget('admin.unread-contacts'));

        $unreadContacts = function (): int {
            return Cache::remember('admin.unread-contacts', 30, function (): int {
                try {
                    return ContactMessage::query()->whereNull('read_at')->count();
                } catch (\Throwable) {
                    return 0;
                }
            });
        };

        View::composer(['admin.layout', 'layouts.site'], function ($view) use ($unreadContacts): void {
            $view->with('unreadContacts', auth()->check() ? $unreadContacts() : 0);
        });

        View::composer(['map', 'landing'], function ($view) use ($unreadContacts): void {
            $categories = Category::options();
            $listed = Category::listedOptions();
            $view->with([
                'categories' => $categories,
                'listedCategories' => $listed,
                'defaultCategory' => array_key_exists('other', $listed)
                    ? 'other'
                    : (array_key_first($listed) ?: 'other'),
                'citySlugs' => collect(PinPage::directory())->mapWithKeys(
                    fn (array $city): array => [$city['name'] => $city['slug']]
                )->all(),
                'unreadContacts' => auth()->check() ? $unreadContacts() : 0,
            ]);
        });
    }

    /**
     * SQLite only ignores case for a-z, so "концерт" missed "Концерт". The live database already ignores it.
     */
    private function readCyrillicOnSqlite(): void
    {
        Event::listen(function (ConnectionEstablished $event): void {
            if ($event->connection->getDriverName() !== 'sqlite') {
                return;
            }

            $pdo = $event->connection->getPdo();
            $lower = fn (mixed $value): ?string => $value === null ? null : mb_strtolower((string) $value);
            $pdo->sqliteCreateFunction('lower', $lower, 1);

            // SQLite runs its LIKE operator through this function: like(pattern, value, escape).
            $pdo->sqliteCreateFunction('like', function (mixed $pattern, mixed $value, string $escape = '') use ($lower): ?int {
                if ($pattern === null || $value === null) {
                    return null;
                }

                return SqliteLike::matches($lower($pattern), $lower($value), $escape) ? 1 : 0;
            }, -1);
        });
    }
}
